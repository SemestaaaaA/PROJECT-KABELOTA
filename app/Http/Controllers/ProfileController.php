<?php

namespace App\Http\Controllers;

use App\Enums\Availability;
use App\Filament\Resources\Talent\TalentResource;
use App\Models\Talent;
use App\Models\TalentEducation;
use App\Support\AdminAlerts;
use App\Support\ImageStore;
use App\Support\Package;
use App\Support\ProfileChoices;
use App\Support\SkkReview;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Profile builder for a signed-in talent. The status (alumni or mahasiswa) is
 * chosen here, not at sign-up, so one account can move from student to alumni.
 * Demo: the created profile id lives in the session instead of a user account.
 */
class ProfileController extends Controller
{
    public function edit(Request $request): View|RedirectResponse
    {
        return view('profile.edit', [
            'talent' => Talent::with(['certifications', 'projects', 'educations'])->where('user_id', $request->user()->id)->first(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $alumni = $request->input('type') === 'alumni';
        $year = now()->year;
        $other = ProfileChoices::OTHER;
        $this->cleanChoices($request);
        // Alumni give the graduation year in riwayat pendidikan; the old single field still counts when posted.
        $eduYear = collect((array) $request->input('educations'))->contains(fn ($e) => is_array($e) && filled($e['major'] ?? null) && filled($e['graduation_year'] ?? null));

        // The registration number is only collected for the admin LPJK check (skk_verification).
        $skkCheck = Package::has('skk_verification');

        $data = $request->validate([
            'type' => ['required', Rule::in(['alumni', 'mahasiswa'])],
            'name' => ['required', 'string', 'max:80'],
            'phone' => ['required', 'string', 'max:20'],
            'email' => ['required', 'email', 'max:120'],
            'city' => ['required', Rule::in(config('kabelota.locations'))],
            'bio' => ['nullable', 'string', 'max:500'],
            'concentration' => ['required', 'string', ProfileChoices::rule('concentration')],
            'concentration_other' => ["exclude_unless:concentration,{$other}", 'required', 'string', 'max:'.ProfileChoices::LIMITS['concentration']],
            'gpa' => ['nullable', 'numeric', 'between:0,4'],
            'graduation_year' => [Rule::requiredIf($alumni && ! $eduYear), 'nullable', 'integer', 'between:1990,'.$year],
            'educations' => ['array', 'max:'.TalentEducation::MAX],
            'educations.*' => ['array:level,major,major_other,institution,graduation_year'],
            'educations.*.level' => ['nullable', 'string', 'required_with:educations.*.major', Rule::in(array_keys(config('kabelota.education_levels')))],
            'educations.*.major' => ['nullable', 'string', ProfileChoices::rule('major')],
            'educations.*.major_other' => ["exclude_unless:educations.*.major,{$other}", 'required', 'string', 'max:'.ProfileChoices::LIMITS['major']],
            'educations.*.institution' => ['nullable', 'string', 'max:'.ProfileChoices::LIMITS['institution']],
            // "Sedang menempuh" (no year) is for students only.
            'educations.*.graduation_year' => [$alumni ? 'required_with:educations.*.major' : 'nullable', 'nullable', 'integer', 'between:1990,'.$year],
            'experience_since' => [Rule::requiredIf($alumni), 'nullable', 'integer', 'between:1990,'.$year],
            'semester' => [Rule::requiredIf(! $alumni), 'nullable', 'integer', 'between:1,14'],
            'thesis_topic' => ['nullable', 'string', 'max:160'],
            // One SKK per talent (the highest or most relevant). No scan (UU PDP); the registration number is
            // required with an SKK when the admin checks it on the LPJK site, and not collected otherwise.
            'skk' => ['array', 'max:1'],
            'skk.*.jabatan_kerja' => ['nullable', 'string', ProfileChoices::rule('jabatan_kerja')],
            'skk.*.jabatan_kerja_other' => ["exclude_unless:skk.*.jabatan_kerja,{$other}", 'required', 'string', 'max:'.ProfileChoices::LIMITS['jabatan_kerja']],
            'skk.*.jenjang' => ['nullable', 'required_with:skk.*.jabatan_kerja', Rule::in(array_keys(config('kabelota.jenjang')))],
            'skk.*.expires_at' => ['nullable', 'required_with:skk.*.jabatan_kerja', 'date'],
            'skk.*.registration_number' => $skkCheck
                ? ['nullable', 'required_with:skk.*.jabatan_kerja,skk.*.jenjang', 'string', 'max:60', 'regex:/^[\pL\pN][\pL\pN .\/-]*$/u']
                : ['exclude'],
            'projects' => ['array'],
            'projects.*.name' => ['nullable', 'string', 'max:160'],
            'projects.*.position' => ['nullable', 'required_with:projects.*.name', 'string', 'max:80'],
            'projects.*.location' => ['nullable', 'string', 'max:80'],
            'projects.*.year_start' => ['nullable', 'required_with:projects.*.name', 'integer', 'between:1990,'.$year],
            'projects.*.description' => ['nullable', 'string', 'max:400'],
            'availability' => ['required', Rule::enum(Availability::class)],
            'preferred_locations' => ['array', 'min:1'],
            'preferred_locations.*' => [Rule::in(config('kabelota.locations'))],
            'consent' => ['accepted'],
            'skills' => ['array'],
            'skills.*' => [Rule::in(ProfileChoices::options('skills'))],
            'skills_other' => ['nullable', 'string', 'max:300'],
            'skills_custom' => ['array', 'max:'.ProfileChoices::MAX_CUSTOM_SKILLS],
            'skills_custom.*' => ['string', 'max:'.ProfileChoices::LIMITS['skill']],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.config('kabelota.upload.photo_kb')],
            'cv' => ['nullable', 'file', 'mimes:pdf', 'max:'.config('kabelota.upload.document_kb')],
            'transcript' => ['nullable', 'file', 'mimes:pdf', 'max:'.config('kabelota.upload.document_kb')],
            'hmts_member' => ['boolean'],
            'hmts_status' => ['nullable', 'required_if:hmts_member,1', Rule::in(array_keys(config('kabelota.hmts_statuses')))],
            'hmts_position' => ['nullable', 'string', 'max:80'],
        ], [
            'consent.accepted' => 'Centang persetujuan data untuk melanjutkan.',
            'preferred_locations.min' => 'Pilih minimal satu lokasi kerja.',
            'skk.max' => 'Isi satu SKK saja, yang jenjangnya tertinggi atau paling relevan.',
            'concentration.in' => 'Pilih konsentrasi dari daftar, atau pilih Lainnya lalu tulis sendiri.',
            'concentration_other.required' => 'Tulis konsentrasi Anda.',
            'skk.*.jabatan_kerja.in' => 'Pilih jabatan kerja dari daftar, atau pilih Lainnya lalu tulis sendiri.',
            'skk.*.jabatan_kerja_other.required' => 'Tulis jabatan kerja SKK Anda.',
            'skk.*.registration_number.required_with' => 'Isi nomor registrasi SKK supaya admin bisa mengeceknya di situs LPJK.',
            'skk.*.registration_number.regex' => 'Nomor registrasi hanya boleh berisi huruf, angka, spasi, titik, tanda hubung (-), dan garis miring (/).',
            'skills_custom.max' => 'Keahlian lain paling banyak '.ProfileChoices::MAX_CUSTOM_SKILLS.' item.',
            'skills_custom.*.max' => 'Setiap keahlian lain paling panjang '.ProfileChoices::LIMITS['skill'].' karakter.',
            'graduation_year.required' => 'Isi tahun lulus pada riwayat pendidikan.',
            'educations.max' => 'Riwayat pendidikan paling banyak '.TalentEducation::MAX.' baris.',
            'educations.*.array' => 'Isian pendidikan tidak valid.',
            'educations.*.level.in' => 'Pilih jenjang D3, S1, S2, atau S3.',
            'educations.*.major.in' => 'Pilih jurusan dari daftar, atau pilih Lainnya lalu tulis sendiri.',
            'educations.*.major_other.required' => 'Tulis nama jurusan.',
            'educations.*.graduation_year.required_with' => 'Isi tahun lulus. Kosongkan hanya kalau masih kuliah (status Mahasiswa).',
        ], [
            'name' => 'nama lengkap', 'phone' => 'nomor HP', 'city' => 'domisili', 'concentration' => 'konsentrasi',
            'gpa' => 'IPK', 'graduation_year' => 'tahun lulus', 'experience_since' => 'mulai bekerja', 'semester' => 'semester',
            'skk.*.jenjang' => 'jenjang', 'skk.*.expires_at' => 'masa berlaku', 'skk.*.registration_number' => 'nomor registrasi SKK', 'concentration_other' => 'konsentrasi',
            'skk.*.jabatan_kerja_other' => 'jabatan kerja', 'skills_other' => 'keahlian lain',
            'educations.*.level' => 'jenjang', 'educations.*.major' => 'jurusan', 'educations.*.major_other' => 'jurusan',
            'educations.*.institution' => 'universitas', 'educations.*.graduation_year' => 'tahun lulus',
            'projects.*.position' => 'posisi', 'projects.*.year_start' => 'tahun',
            'hmts_status' => 'status keanggotaan', 'hmts_position' => 'jabatan',
            'photo' => 'foto', 'cv' => 'CV', 'transcript' => 'transkrip',
        ]);

        $skkChanged = false;
        $talent = DB::transaction(function () use ($data, $alumni, $request, $skkCheck, &$skkChanged) {
            $talent = Talent::where('user_id', $request->user()->id)->first() ?? new Talent([
                'user_id' => $request->user()->id,
                'slug' => Str::slug(Str::before($data['name'], ',')).'-'.Str::lower(Str::random(4)),
            ]);
            $skk = collect($data['skk'] ?? [])->filter(fn ($c) => ! empty($c['jabatan_kerja']))
                ->map(fn ($c) => [
                    'jabatan_kerja' => ProfileChoices::resolve($c['jabatan_kerja'], $c['jabatan_kerja_other'] ?? null), 'jenjang' => $c['jenjang'], 'expires_at' => $c['expires_at'],
                    'registration_number' => $skkCheck ? preg_replace('/\s+/u', ' ', trim($c['registration_number'])) : null,
                ]);
            $concentration = ProfileChoices::resolve($data['concentration'], $data['concentration_other'] ?? null);
            $educations = collect($data['educations'] ?? [])->filter(fn ($e) => filled($e['major'] ?? null))->values()
                ->map(fn ($e, $i) => [
                    'level' => $e['level'], 'major' => ProfileChoices::resolve($e['major'], $e['major_other'] ?? null),
                    'institution' => filled($e['institution'] ?? null) ? $e['institution'] : null,
                    'graduation_year' => filled($e['graduation_year'] ?? null) ? (int) $e['graduation_year'] : null, 'sort_order' => $i,
                ]);
            $skills = array_values(array_unique([...$data['skills'] ?? [], ...$data['skills_custom'] ?? []]));

            $talent->fill([
                'type' => $data['type'],
                'name' => $data['name'],
                'phone' => $data['phone'],
                'email' => $data['email'],
                'city' => $data['city'],
                'bio' => $data['bio'] ?? null,
                'concentration' => $concentration,
                'gpa' => $data['gpa'] ?? null,
                // The latest graduation in riwayat pendidikan (the search list shows it as "Lulus").
                'graduation_year' => $alumni ? ($educations->max('graduation_year') ?? $data['graduation_year']) : null,
                'experience_since' => $alumni ? $data['experience_since'] : null,
                'semester' => $alumni ? null : $data['semester'],
                'thesis_topic' => $alumni ? null : ($data['thesis_topic'] ?? null),
                'availability' => $data['availability'],
                'preferred_locations' => $data['preferred_locations'],
                'skills' => $skills,
                'hmts_status' => ($data['hmts_member'] ?? false) ? $data['hmts_status'] : 'pasif',
                'hmts_position' => ($data['hmts_member'] ?? false) ? ($data['hmts_position'] ?? null) : null,
                'headline' => $skk->first()['jabatan_kerja'] ?? ($alumni ? 'Tenaga ahli '.Str::lower($concentration) : 'Mahasiswa Teknik Sipil, konsentrasi '.Str::lower($concentration)),
            ])->save();

            // Photo is public (shown on cards); documents stay on the private disk.
            if ($request->hasFile('photo')) {
                $talent->photo_path && Storage::disk('public')->delete($talent->photo_path);
                $talent->photo_path = $this->storePhoto($request->file('photo'));
            }
            foreach (['cv' => 'cv_path', 'transcript' => 'transcript_path'] as $field => $column) {
                if ($request->hasFile($field)) {
                    $talent->{$column} && Storage::disk('local')->delete($talent->{$column});
                    $talent->{$column} = $request->file($field)->store("documents/{$field}", 'local');
                }
            }
            $talent->save();

            // Rows are only replaced when the SKK changed, so an unchanged SKK keeps its verification and its
            // place in the admin queue (oldest first). Any change needs a fresh LPJK check.
            $wanted = $alumni ? $skk->values() : collect();
            if (SkkReview::signature($talent) !== SkkReview::signatureOf($wanted)) {
                $talent->certifications()->delete();
                foreach ($wanted as $c) {
                    $talent->certifications()->create($c + ['issued_at' => now()->subYear()->toDateString()]);
                }
                $talent->update(['skk_verified_at' => null, 'skk_review_note' => null]);
                $skkChanged = $wanted->isNotEmpty();
            }

            // Only sent by the profile form; a post without the field keeps the rows (like the status switch).
            if ($request->has('educations')) {
                $talent->educations()->delete();
                $talent->educations()->createMany($educations->all());
            }

            $talent->projects()->delete();
            foreach (collect($data['projects'] ?? [])->filter(fn ($p) => ! empty($p['name'])) as $p) {
                $talent->projects()->create([
                    'name' => $p['name'], 'position' => $p['position'], 'location' => $p['location'] ?? '-',
                    'year_start' => $p['year_start'], 'year_end' => null, 'description' => $p['description'] ?? null,
                    'client' => '', 'contractor' => '-',
                ]);
            }

            return $talent;
        });

        if ($skkChanged) {
            AdminAlerts::send('skk_review', 'SKK perlu dicek', "{$talent->name} memperbarui data SKK.", TalentResource::getUrl('index'));
        }

        return redirect()->route('talents.show', $talent)->with('status', 'Profil tersimpan. Beginilah tampilan profil Anda di mata perusahaan.');
    }

    /** Quick status switch from the public profile (e.g. a student who just graduated). */
    public function updateStatus(Request $request): RedirectResponse
    {
        $talent = Talent::where('user_id', $request->user()->id)->firstOrFail();
        $year = now()->year;

        $data = $request->validateWithBag('status', [
            'type' => ['required', Rule::in(['alumni', 'mahasiswa'])],
            'graduation_year' => ['required_if:type,alumni', 'nullable', 'integer', 'between:1990,'.$year],
            'experience_since' => ['required_if:type,alumni', 'nullable', 'integer', 'between:1990,'.$year],
            'semester' => ['required_if:type,mahasiswa', 'nullable', 'integer', 'between:1,14'],
        ], [], ['graduation_year' => 'tahun lulus', 'experience_since' => 'mulai bekerja', 'semester' => 'semester']);

        $alumni = $data['type'] === 'alumni';
        $talent->update([
            'type' => $data['type'],
            'graduation_year' => $alumni ? $data['graduation_year'] : null,
            'experience_since' => $alumni ? $data['experience_since'] : null,
            'semester' => $alumni ? null : $data['semester'],
            'headline' => $alumni
                ? ($talent->certifications()->value('jabatan_kerja') ?? 'Tenaga ahli '.Str::lower($talent->concentration))
                : 'Mahasiswa Teknik Sipil, konsentrasi '.Str::lower($talent->concentration),
        ]);
        // Just graduated: the study still "sedang menempuh" gets the graduation year.
        if ($alumni) {
            $talent->educations()->whereNull('graduation_year')->orderBy('sort_order')->first()?->update(['graduation_year' => $data['graduation_year']]);
        }

        return redirect()->route('talents.show', $talent)->with('status', $alumni
            ? 'Selamat atas kelulusannya. Profil Anda sekarang tampil sebagai alumni. Tambahkan SKK kalau sudah punya.'
            : 'Status diubah ke Mahasiswa. Profil Anda tampil dengan tanda Intern for Hire.');
    }

    /** Strip control and invisible characters from the free texts before validation, like the Tender form. */
    private function cleanChoices(Request $request): void
    {
        $rows = fn (string $key, array $fields) => is_array($request->input($key))
            ? array_map(function ($row) use ($fields) {
                if (is_array($row)) {
                    foreach ($fields as $f) {
                        isset($row[$f]) && $row[$f] = ProfileChoices::clean($row[$f]);
                    }
                }

                return $row;
            }, $request->input($key))
            : $request->input($key);

        $request->merge(array_filter([
            'concentration_other' => ProfileChoices::clean($request->input('concentration_other')),
            'skk' => $rows('skk', ['jabatan_kerja_other', 'registration_number']),
            'educations' => $rows('educations', ['major_other', 'institution']),
        ], fn ($v) => $v !== null) + ['skills_custom' => ProfileChoices::parseSkills($request->input('skills_other'))]);
    }

    /** Up to 5 MB in, ~600px WebP out, so cards stay light. Falls back to the original file. */
    private function storePhoto(UploadedFile $file): string
    {
        // Undecodable images are rejected by validation first; the fallback keeps odd formats working.
        return ImageStore::square($file, 'photos') ?? $file->store('photos', 'public');
    }
}
