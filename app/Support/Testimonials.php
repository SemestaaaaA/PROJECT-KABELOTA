<?php

namespace App\Support;

use App\Models\AdminActivity;
use App\Models\Testimonial;
use App\Models\User;
use App\Notifications\TestimonialReviewed;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Testimoni: self-submission by alumni, mahasiswa and companies (one row per account), and the admin decision.
 * Text is cleaned here (no HTML, no links) because the public page prints it as plain text.
 */
class Testimonials
{
    public const SAMPLE_PREFIX = 'Contoh: ';

    /** Plain text: tags and links removed, whitespace collapsed. */
    public static function clean(?string $text): string
    {
        $text = strip_tags(html_entity_decode((string) $text, ENT_QUOTES | ENT_HTML5));
        $text = preg_replace('~(?:https?://|www\.)\S+~iu', '', $text);
        $text = preg_replace('/[\x00-\x08\x0B-\x1F\x7F]/u', '', $text);

        return trim(preg_replace('/\s+/u', ' ', $text));
    }

    /** What the form starts with: the account's name, role line and kind. @return array{name: string, role: string, kind: string} */
    public static function defaultsFor(User $user): array
    {
        if ($user->isCompany()) {
            $company = $user->company;

            return ['name' => $company?->name ?? $user->name, 'role' => 'Perusahaan mitra', 'kind' => 'perusahaan'];
        }

        $talent = $user->talent;
        $alumni = $talent?->isAlumni() ?? true;

        return [
            'name' => Str::before($talent?->name ?? $user->name, ','),
            'role' => $alumni
                ? trim('Alumni Teknik Sipil '.($talent?->graduation_year ?? ''))
                : 'Mahasiswa Teknik Sipil',
            'kind' => $alumni ? 'alumni' : 'mahasiswa',
        ];
    }

    /** Whether this account may write: talent or company (admins moderate instead). */
    public static function canSubmit(?User $user): bool
    {
        return $user && ($user->isTalent() || $user->isCompany());
    }

    /** The account's own testimonial, if it wrote one. */
    public static function mine(User $user): ?Testimonial
    {
        return Testimonial::where('submitted_by_user_id', $user->id)->first();
    }

    /**
     * Create or edit the account's single testimonial. Editable while menunggu or ditolak; an approved one is
     * locked. A new or edited submission always waits for the admin.
     *
     * @param  array{name: string, role: string, rating: string|float, quote: string}  $data
     */
    public static function submit(User $user, array $data, ?UploadedFile $photo = null): Testimonial
    {
        $kind = self::defaultsFor($user)['kind'];

        $row = DB::transaction(function () use ($user, $data, $kind) {
            $row = Testimonial::where('submitted_by_user_id', $user->id)->lockForUpdate()->first();
            if ($row && $row->status === 'disetujui') {
                throw ValidationException::withMessages(['quote' => 'Testimoni Anda sudah tayang dan tidak bisa diubah. Hubungi admin lewat halaman Kontak bila perlu perubahan.']);
            }

            $values = [
                'name' => Str::limit(self::clean($data['name']), 120, ''),
                'role' => Str::limit(self::clean($data['role']), 160, ''),
                'rating' => number_format((float) $data['rating'], 1, '.', ''),
                'quote' => Str::limit(self::clean($data['quote']), 280, ''),
                'kind' => $kind,
                'status' => 'menunggu',
                'reject_reason' => null,
                'is_visible' => true,
                'is_sample' => false,
            ];

            if ($row) {
                $row->forceFill($values)->save();

                return $row;
            }

            return Testimonial::forceCreate($values + ['submitted_by_user_id' => $user->id, 'sort_order' => 1000]);
        });

        $path = $photo ? ImageStore::square($photo, 'testimonials') : ($row->photo_path ?: self::profilePhoto($user));
        if ($path && $path !== $row->photo_path) {
            $old = $row->photo_path;
            $row->forceFill(['photo_path' => $path])->save();
            $old && Storage::disk('public')->delete($old);
        }

        return $row;
    }

    /** A copy of the profile photo or company logo, so deleting it later does not break the testimonial. */
    private static function profilePhoto(User $user): ?string
    {
        $source = $user->isCompany() ? $user->company?->logo_path : $user->talent?->photo_path;
        $disk = Storage::disk('public');
        if (! $source || ! $disk->exists($source)) {
            return null;
        }
        $copy = 'testimonials/'.Str::random(32).'.'.(pathinfo($source, PATHINFO_EXTENSION) ?: 'webp');

        return $disk->copy($source, $copy) ? $copy : null;
    }

    public static function approve(Testimonial $testimonial, User $admin): Testimonial
    {
        return self::decide($testimonial, $admin, 'disetujui', null);
    }

    public static function reject(Testimonial $testimonial, User $admin, string $reason): Testimonial
    {
        if (blank(trim($reason))) {
            throw ValidationException::withMessages(['reason' => 'Alasan penolakan wajib diisi.']);
        }

        return self::decide($testimonial, $admin, 'ditolak', trim($reason));
    }

    private static function decide(Testimonial $testimonial, User $admin, string $status, ?string $reason): Testimonial
    {
        $row = DB::transaction(function () use ($testimonial, $admin, $status, $reason) {
            $row = Testimonial::whereKey($testimonial->getKey())->lockForUpdate()->firstOrFail();
            if ($row->status !== 'menunggu') {
                throw ValidationException::withMessages(['status' => 'Testimoni ini sudah diproses.']);
            }
            $row->forceFill(['status' => $status, 'reject_reason' => $reason ? mb_substr($reason, 0, 300) : null, 'reviewed_by' => $admin->id])->save();
            $subject = "Testimoni dari {$row->name}";
            AdminActivity::record(
                $status === 'disetujui' ? 'testimonial_approved' : 'testimonial_rejected',
                $row,
                $status === 'disetujui' ? $subject : AdminActivity::withReason($subject, $reason),
                $admin->id,
            );

            return $row;
        });
        $row->loadMissing('submitter')->submitter?->notify(new TestimonialReviewed($row));

        return $testimonial->setRawAttributes($row->getAttributes(), true);
    }

    /** Six clearly-labelled examples for an empty page. Safe to rerun: existing ones are left alone. */
    public static function seedSamples(): int
    {
        $samples = [
            ['Rina Maharani', 'Alumni Teknik Sipil 2022', 'alumni', '4.5', 'Profil dan SKK saya dilihat perusahaan tanpa harus menitip CV ke banyak orang. Dalam dua minggu ada tawaran masuk.'],
            ['Fajar Pratama', 'Mahasiswa Teknik Sipil', 'mahasiswa', '4.0', 'Sebagai mahasiswa tingkat akhir, saya bisa melihat kebutuhan proyek yang sebenarnya dan menyiapkan diri lebih terarah.'],
            ['Dewi Lestari', 'HRD, CV Contoh Konstruksi', 'perusahaan', '5.0', 'Mencari tenaga ahli dengan SKK sesuai jadi lebih cepat karena jenjang dan status verifikasi sudah terlihat di kartu talenta.'],
            ['Andi Saputra', 'Alumni Teknik Sipil 2019', 'alumni', '4.5', 'Tidak ada biaya untuk talenta, dan kontak pribadi baru terbuka kalau saya setuju. Itu yang membuat saya tenang.'],
            ['Sari Wulandari', 'Mahasiswa Teknik Sipil', 'mahasiswa', '4.0', 'Halaman Untuk Talenta menjelaskan langkahnya dengan jelas, jadi saya tahu bagian profil mana yang perlu dilengkapi.'],
            ['Budi Hartono', 'Direktur, PT Contoh Konsultan', 'perusahaan', '4.5', 'Tender proyek kami terisi dari lulusan daerah sendiri. Prosesnya rapi dan semua tercatat.'],
        ];

        $made = 0;
        foreach ($samples as $i => [$name, $role, $kind, $rating, $quote]) {
            $row = Testimonial::firstOrCreate(
                ['name' => self::SAMPLE_PREFIX.$name, 'is_sample' => true],
                ['role' => $role.' (contoh)', 'kind' => $kind, 'rating' => $rating, 'quote' => $quote, 'sort_order' => $i + 1, 'is_visible' => true, 'status' => 'disetujui'],
            );
            $made += (int) $row->wasRecentlyCreated;
        }

        return $made;
    }
}
