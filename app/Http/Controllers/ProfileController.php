<?php

namespace App\Http\Controllers;

use App\Enums\Availability;
use App\Filament\Resources\Talent\TalentResource;
use App\Models\Certification;
use App\Models\Talent;
use App\Models\TalentEducation;
use App\Support\AdminAlerts;
use App\Support\ImageStore;
use App\Support\Package;
use App\Support\ProfileChoices;
use App\Support\ProfilePdf;
use App\Support\SkkBarcode;
use App\Support\SkkReview;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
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

        // The barcode/QR image is only collected for the admin LPJK check (skk_verification); Basic has no check,
        // so there the SKK stays optional-barcode (none is asked for or stored).
        $skkCheck = Package::has('skk_verification');
        // Up to Certification::MAX SKK rows, each with its own barcode: skk_barcode[i] (one file posted as
        // skk_barcode counts as row 0). A saved barcode stays with its row (skk[i][cert_id]) unless "hapus" is ticked.
        $barcodeFiles = $this->barcodeFiles($request);
        $existing = Certification::where('talent_id', Talent::where('user_id', $request->user()->id)->value('id'))
            ->orderByDesc('jenjang')->get(['id', 'barcode_path', 'barcode_mime']);
        $keptBarcodes = $alumni && $skkCheck ? $this->keptBarcodes($request, $existing) : [];
        // "Lainnya (isi sendiri)" among the placements: the typed text comes in preferred_location_other.
        $prefOther = in_array($other, (array) $request->input('preferred_locations'), true);
        $linkedinHost = function (string $attribute, mixed $value, \Closure $fail) {
            $host = mb_strtolower((string) parse_url((string) $value, PHP_URL_HOST));
            if ($host !== 'linkedin.com' && ! str_ends_with($host, '.linkedin.com')) {
                $fail('Isi tautan profil LinkedIn, misalnya https://www.linkedin.com/in/nama-anda.');
            }
        };

        $barcodeRule = ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'mimetypes:'.implode(',', SkkBarcode::MIMES), 'max:'.SkkBarcode::MAX_KB];
        $validator = Validator::make($request->all(), [
            'type' => ['required', Rule::in(['alumni', 'mahasiswa'])],
            'name' => ['required', 'string', 'max:80'],
            'phone' => ['required', 'string', 'max:20'],
            'email' => ['required', 'email', 'max:120'],
            'city' => ['required', 'string', ProfileChoices::rule('city')],
            'city_other' => ["exclude_unless:city,{$other}", 'required', 'string', 'max:'.ProfileChoices::LIMITS['city']],
            'linkedin_url' => ['nullable', 'string', 'max:200', 'url:https', $linkedinHost],
            'website_url' => ['nullable', 'string', 'max:200', 'url:https'],
            'show_ring' => ['boolean'],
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
            // Optional: fresh alumni may not have worked yet.
            'experience_since' => ['nullable', 'integer', 'between:1990,'.$year],
            'semester' => [Rule::requiredIf(! $alumni), 'nullable', 'integer', 'between:1,14'],
            'thesis_topic' => ['nullable', 'string', 'max:160'],
            // Up to five SKK. No scan of the certificate (UU PDP) and no number: the barcode/QR image of each row
            // is the proof, required with an SKK when the admin checks it on LPJK.
            'skk' => ['array', 'max:'.Certification::MAX],
            'skk.*.cert_id' => ['nullable', 'integer'],
            'skk.*.barcode_remove' => ['nullable', 'boolean'],
            'skk.*.jabatan_kerja' => ['nullable', 'string', ProfileChoices::rule('jabatan_kerja')],
            'skk.*.jabatan_kerja_other' => ["exclude_unless:skk.*.jabatan_kerja,{$other}", 'required', 'string', 'max:'.ProfileChoices::LIMITS['jabatan_kerja']],
            'skk.*.jenjang' => ['nullable', 'required_with:skk.*.jabatan_kerja', Rule::in(array_keys(config('kabelota.jenjang')))],
            'skk.*.expires_at' => ['nullable', 'required_with:skk.*.jabatan_kerja', 'date'],
            // Barcode/QR image of the SKK: required with an SKK (when checked by admin) unless one is already saved.
            // Encrypted on the private disk, see SkkBarcode.
            ...(is_array($request->file('skk_barcode'))
                ? ['skk_barcode' => ['array', 'max:'.Certification::MAX], 'skk_barcode.*' => $barcodeRule]
                : ['skk_barcode' => $barcodeRule]),
            'skk_barcode_remove' => ['boolean'],
            'projects' => ['array'],
            'projects.*.name' => ['nullable', 'string', 'max:160'],
            'projects.*.position' => ['nullable', 'required_with:projects.*.name', 'string', 'max:80'],
            'projects.*.location' => ['nullable', 'string', 'max:80'],
            'projects.*.year_start' => ['nullable', 'required_with:projects.*.name', 'integer', 'between:1990,'.$year],
            'projects.*.description' => ['nullable', 'string', 'max:400'],
            'availability' => ['required', Rule::enum(Availability::class)],
            'preferred_locations' => ['array', 'min:1'],
            'preferred_locations.*' => [ProfileChoices::rule('location')],
            'preferred_location_other' => $prefOther ? ['required', 'string', 'max:'.ProfileChoices::LIMITS['location']] : ['exclude'],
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
            'hmts_share_consent' => ['nullable', 'boolean'],
        ], [
            'consent.accepted' => 'Centang persetujuan data untuk melanjutkan.',
            'preferred_locations.min' => 'Pilih minimal satu lokasi kerja.',
            'skk.max' => 'SKK paling banyak '.Certification::MAX.'.',
            'concentration.in' => 'Pilih konsentrasi dari daftar, atau pilih Lainnya lalu tulis sendiri.',
            'concentration_other.required' => 'Tulis konsentrasi Anda.',
            'skk.*.jabatan_kerja.in' => 'Pilih jabatan kerja dari daftar, atau pilih Lainnya lalu tulis sendiri.',
            'skk.*.jabatan_kerja_other.required' => 'Tulis jabatan kerja SKK Anda.',
            'skk_barcode.required' => 'Unggah gambar barcode atau QR SKK Anda',
            'skills_custom.max' => 'Keahlian lain paling banyak '.ProfileChoices::MAX_CUSTOM_SKILLS.' item.',
            'skills_custom.*.max' => 'Setiap keahlian lain paling panjang '.ProfileChoices::LIMITS['skill'].' karakter.',
            'graduation_year.required' => 'Isi tahun lulus pada riwayat pendidikan.',
            'educations.max' => 'Riwayat pendidikan paling banyak '.TalentEducation::MAX.' baris.',
            'educations.*.array' => 'Isian pendidikan tidak valid.',
            'educations.*.level.in' => 'Pilih jenjang Vokasi, D3, D4, S1, S2, atau S3.',
            'city.in' => 'Pilih domisili dari daftar, atau pilih Lainnya lalu tulis sendiri.',
            'city_other.required' => 'Tulis kabupaten atau kota domisili Anda.',
            'preferred_locations.*.in' => 'Pilih lokasi dari daftar, atau pilih Lainnya lalu tulis sendiri.',
            'preferred_location_other.required' => 'Tulis lokasi lain tempat Anda bersedia ditempatkan.',
            'linkedin_url.url' => 'Tautan LinkedIn harus diawali https://.',
            'website_url.url' => 'Tautan portofolio harus alamat lengkap yang diawali https://.',
            'skk_barcode.image' => 'Barcode SKK harus berupa gambar JPG, PNG, atau WebP.',
            'skk_barcode.*.image' => 'Barcode SKK harus berupa gambar JPG, PNG, atau WebP.',
            'skk_barcode.mimes' => 'Barcode SKK harus berupa gambar JPG, PNG, atau WebP.',
            'skk_barcode.*.mimes' => 'Barcode SKK harus berupa gambar JPG, PNG, atau WebP.',
            'skk_barcode.mimetypes' => 'Barcode SKK harus berupa gambar JPG, PNG, atau WebP.',
            'skk_barcode.*.mimetypes' => 'Barcode SKK harus berupa gambar JPG, PNG, atau WebP.',
            'skk_barcode.max' => 'Gambar barcode SKK paling besar 2 MB.',
            'skk_barcode.*.max' => 'Gambar barcode SKK paling besar 2 MB.',
            'educations.*.major.in' => 'Pilih jurusan dari daftar, atau pilih Lainnya lalu tulis sendiri.',
            'educations.*.major_other.required' => 'Tulis nama jurusan.',
            'educations.*.graduation_year.required_with' => 'Isi tahun lulus. Kosongkan hanya kalau masih kuliah (status Mahasiswa).',
        ], [
            'name' => 'nama lengkap', 'phone' => 'nomor HP', 'city' => 'domisili', 'concentration' => 'konsentrasi',
            'gpa' => 'IPK', 'graduation_year' => 'tahun lulus', 'experience_since' => 'mulai bekerja', 'semester' => 'semester',
            'skk.*.jenjang' => 'jenjang', 'skk.*.expires_at' => 'masa berlaku', 'concentration_other' => 'konsentrasi',
            'skk.*.jabatan_kerja_other' => 'jabatan kerja', 'skills_other' => 'keahlian lain',
            'educations.*.level' => 'jenjang', 'educations.*.major' => 'jurusan', 'educations.*.major_other' => 'jurusan',
            'educations.*.institution' => 'universitas', 'educations.*.graduation_year' => 'tahun lulus',
            'projects.*.position' => 'posisi/jabatan', 'projects.*.year_start' => 'tahun',
            'city_other' => 'domisili', 'preferred_location_other' => 'lokasi lain', 'linkedin_url' => 'tautan LinkedIn',
            'website_url' => 'tautan portofolio', 'skk_barcode' => 'barcode SKK',
            'hmts_status' => 'status keanggotaan', 'hmts_position' => 'jabatan',
            'photo' => 'foto', 'cv' => 'CV', 'transcript' => 'transkrip',
        ]);
        // Each SKK row needs its barcode (admin check): a new file or the one already saved with that row.
        $validator->after(function ($v) use ($request, $alumni, $skkCheck, $barcodeFiles, $keptBarcodes) {
            foreach ($alumni && $skkCheck ? (array) $request->input('skk') : [] as $i => $row) {
                if (is_array($row) && filled($row['jabatan_kerja'] ?? null) && ! isset($barcodeFiles[$i]) && ! isset($keptBarcodes[$i])) {
                    $v->errors()->add("skk_barcode.$i", 'Unggah gambar barcode atau QR SKK Anda');
                }
            }
        });
        $data = $validator->validate();

        $skkChanged = false;
        $obsolete = [];
        // Stored before the transaction (file I/O); dropped again if the save fails or a row is left empty.
        $newBarcodes = [];
        foreach ($alumni && $skkCheck ? $barcodeFiles : [] as $i => $file) {
            if (filled($data['skk'][$i]['jabatan_kerja'] ?? null)) {
                $newBarcodes[$i] = SkkBarcode::store($file);
            }
        }
        try {
            $talent = DB::transaction(function () use ($data, $alumni, $request, $newBarcodes, $keptBarcodes, &$skkChanged, &$obsolete) {
                $talent = Talent::where('user_id', $request->user()->id)->first() ?? new Talent([
                    'user_id' => $request->user()->id,
                    'slug' => Str::slug(Str::before($data['name'], ',')).'-'.Str::lower(Str::random(4)),
                ]);
                $none = ['barcode_path' => null, 'barcode_mime' => null];
                // Students carry no SKK (rows are dropped below), so they never feed the headline either.
                $skk = collect($alumni ? ($data['skk'] ?? []) : [])->filter(fn ($c) => ! empty($c['jabatan_kerja']))
                    ->map(fn ($c, $i) => [
                        'jabatan_kerja' => ProfileChoices::resolve($c['jabatan_kerja'], $c['jabatan_kerja_other'] ?? null), 'jenjang' => $c['jenjang'], 'expires_at' => $c['expires_at'],
                    ] + ($newBarcodes[$i] ?? $keptBarcodes[$i] ?? $none))
                    ->unique(fn ($c) => mb_strtolower($c['jabatan_kerja']).'|'.$c['jenjang']);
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
                    'city' => ProfileChoices::resolve($data['city'], $data['city_other'] ?? null),
                    'bio' => $data['bio'] ?? null,
                    'concentration' => $concentration,
                    'gpa' => $data['gpa'] ?? null,
                    // The latest graduation in riwayat pendidikan (the search list shows it as "Lulus").
                    'graduation_year' => $alumni ? ($educations->max('graduation_year') ?? $data['graduation_year']) : null,
                    'experience_since' => $alumni ? ($data['experience_since'] ?? null) : null,
                    'semester' => $alumni ? null : $data['semester'],
                    'thesis_topic' => $alumni ? null : ($data['thesis_topic'] ?? null),
                    'availability' => $data['availability'],
                    'preferred_locations' => collect($data['preferred_locations'])->map(fn ($l) => ProfileChoices::resolve($l, $data['preferred_location_other'] ?? null))->unique()->values()->all(),
                    'preferred_location_other' => $data['preferred_location_other'] ?? null,
                    'linkedin_url' => filled($data['linkedin_url'] ?? null) ? $data['linkedin_url'] : null,
                    'website_url' => filled($data['website_url'] ?? null) ? $data['website_url'] : null,
                    'show_ring' => (bool) ($data['show_ring'] ?? false),
                    'skills' => $skills,
                    'hmts_status' => ($data['hmts_member'] ?? false) ? $data['hmts_status'] : 'pasif',
                    'hmts_position' => ($data['hmts_member'] ?? false) ? ($data['hmts_position'] ?? null) : null,
                    // Optional and separate from the main consent: only alumni, and unchecked never blocks saving.
                    'hmts_share_consent' => $alumni && (bool) ($data['hmts_share_consent'] ?? false),
                    'headline' => $skk->sortByDesc('jenjang')->first()['jabatan_kerja'] ?? ($alumni ? 'Tenaga ahli '.Str::lower($concentration) : 'Mahasiswa, konsentrasi '.Str::lower($concentration)),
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
                // Each barcode belongs to its row: a new upload replaces it, "hapus" or a removed row drops it.
                $wanted = $skk->values();
                if (SkkReview::signature($talent) !== SkkReview::signatureOf($wanted)) {
                    $kept = $wanted->pluck('barcode_path')->filter()->all();
                    $obsolete = $talent->certifications()->whereNotNull('barcode_path')->pluck('barcode_path')->reject(fn ($p) => in_array($p, $kept, true))->all();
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
        } catch (\Throwable $e) {
            SkkBarcode::delete(...array_column($newBarcodes, 'barcode_path'));
            throw $e;
        }
        // Old images replaced or removed, and a new one that has no SKK to belong to.
        $used = $talent->certifications()->whereNotNull('barcode_path')->pluck('barcode_path')->all();
        SkkBarcode::delete(...array_diff([...$obsolete, ...array_column($newBarcodes, 'barcode_path')], $used, [null]));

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
            'experience_since' => ['nullable', 'integer', 'between:1990,'.$year],
            'semester' => ['required_if:type,mahasiswa', 'nullable', 'integer', 'between:1,14'],
        ], [], ['graduation_year' => 'tahun lulus', 'experience_since' => 'mulai bekerja', 'semester' => 'semester']);

        $alumni = $data['type'] === 'alumni';
        $talent->update([
            'type' => $data['type'],
            'graduation_year' => $alumni ? $data['graduation_year'] : null,
            'experience_since' => $alumni ? ($data['experience_since'] ?? null) : null,
            'semester' => $alumni ? null : $data['semester'],
            'headline' => $alumni
                ? ($talent->certifications()->value('jabatan_kerja') ?? 'Tenaga ahli '.Str::lower($talent->concentration))
                : 'Mahasiswa, konsentrasi '.Str::lower($talent->concentration),
        ]);
        // Just graduated: the study still "sedang menempuh" gets the graduation year.
        if ($alumni) {
            $talent->educations()->whereNull('graduation_year')->orderBy('sort_order')->first()?->update(['graduation_year' => $data['graduation_year']]);
        }

        return redirect()->route('talents.show', $talent)->with('status', $alumni
            ? 'Selamat atas kelulusannya. Profil Anda sekarang tampil sebagai alumni. Tambahkan SKK kalau sudah punya.'
            : 'Status diubah ke Mahasiswa. Profil Anda tampil dengan tanda Intern for Hire.');
    }

    /**
     * Quick availability switch (profile header and talent dashboard). The Availability rules stay where they are:
     * a talent who is not "Tersedia" gets no new offers, and the ring needs "Tersedia".
     */
    public function updateAvailability(Request $request): RedirectResponse
    {
        $talent = Talent::where('user_id', $request->user()->id)->firstOrFail();
        $data = $request->validate(['availability' => ['required', Rule::enum(Availability::class)]]);
        $talent->update(['availability' => $data['availability']]);

        return back()->with('toast', 'Ketersediaan diubah ke '.$talent->availability->label().'.');
    }

    /** "Unduh profil PDF": the owner's own profile, without documents, contact data, registration number or barcode. */
    public function pdf(Request $request): Response
    {
        $talent = Talent::with(['certifications', 'projects', 'educations'])->where('user_id', $request->user()->id)->firstOrFail();

        return ProfilePdf::download($talent);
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
            'city_other' => ProfileChoices::clean($request->input('city_other')),
            'preferred_location_other' => ProfileChoices::clean($request->input('preferred_location_other')),
            'linkedin_url' => ProfileChoices::clean($request->input('linkedin_url')),
            'website_url' => ProfileChoices::clean($request->input('website_url')),
            'skk' => $rows('skk', ['jabatan_kerja_other']),
            'educations' => $rows('educations', ['major_other', 'institution']),
        ], fn ($v) => $v !== null) + ['skills_custom' => ProfileChoices::parseSkills($request->input('skills_other'))]);
    }

    /** Up to 5 MB in, ~600px WebP out, so cards stay light. Never stores the raw upload. */
    private function storePhoto(UploadedFile $file): string
    {
        return ImageStore::square($file, 'photos')
            ?? throw ValidationException::withMessages(['photo' => 'Foto tidak bisa diproses. Coba foto JPG atau PNG lain.']);
    }

    /** @return array<int|string, UploadedFile> skk_barcode[i], or a single skk_barcode file as row 0. */
    private function barcodeFiles(Request $request): array
    {
        $files = $request->file('skk_barcode');
        $files = is_array($files) ? $files : [0 => $files];

        return array_filter($files, fn ($f) => $f instanceof UploadedFile);
    }

    /**
     * Saved barcodes that stay with their row: matched by skk[i][cert_id] (only this talent's rows), or by position
     * when a post has no cert_id at all. "Hapus gambar ini" (skk[i][barcode_remove], or skk_barcode_remove for the
     * first row) drops it.
     *
     * @param  Collection<int, Certification>  $existing
     * @return array<int|string, array{barcode_path: string, barcode_mime: ?string}>
     */
    private function keptBarcodes(Request $request, Collection $existing): array
    {
        $kept = [];
        $pos = 0;
        foreach ((array) $request->input('skk') as $i => $row) {
            if (! is_array($row)) {
                continue;
            }
            $cert = array_key_exists('cert_id', $row)
                ? $existing->firstWhere('id', (int) $row['cert_id'])
                : $existing->values()->get($pos);
            $remove = ! empty($row['barcode_remove']) || ($pos === 0 && $request->boolean('skk_barcode_remove'));
            if ($cert?->hasBarcode() && ! $remove) {
                $kept[$i] = ['barcode_path' => $cert->barcode_path, 'barcode_mime' => $cert->barcode_mime];
            }
            $pos++;
        }

        return $kept;
    }
}
