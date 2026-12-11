<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Str;

/** Audit trail of important admin decisions. Written only through record(). */
class AdminActivity extends Model
{
    public const UPDATED_AT = null;

    public const ACTIONS = [
        'company_verified' => 'Perusahaan diverifikasi',
        'company_rejected' => 'Perusahaan ditolak',
        'job_approved' => 'Lowongan disetujui',
        'job_rejected' => 'Lowongan ditolak',
        'job_revision' => 'Lowongan diminta revisi',
        'skk_verified' => 'SKK diverifikasi',
        'skk_rejected' => 'SKK ditolak',
        'text_edited' => 'Teks situs diubah',
        'text_restored' => 'Teks situs dikembalikan',
        'price_changed' => 'Harga lowongan diubah',
        'payment_info_changed' => 'Rekening pembayaran diubah',
        'free_mode_changed' => 'Mode gratis diubah',
        'talent_endorsed' => 'Talenta direkomendasikan',
        'talent_endorsement_removed' => 'Rekomendasi talenta dicabut',
        'bundle_approved' => 'Bundel kredit disetujui',
        'bundle_rejected' => 'Bundel kredit ditolak',
        'listing_approved' => 'Pembelian tayang disetujui',
        'listing_rejected' => 'Pembelian tayang ditolak',
        'tender_approved' => 'Tender disetujui',
        'tender_revision' => 'Tender diminta revisi',
        'tender_rejected' => 'Tender ditolak',
        'testimonial_approved' => 'Testimoni disetujui',
        'testimonial_rejected' => 'Testimoni ditolak',
        'hmts_exported' => 'Ekspor alumni HMTS',
        'account_deleted' => 'Akun dihapus',
    ];

    protected $fillable = ['user_id', 'action', 'subject_type', 'subject_id', 'description'];

    /** $userId defaults to the logged-in admin; pass it when acting outside a login session (console, jobs). */
    public static function record(string $action, Model $subject, string $description, ?int $userId = null): void
    {
        static::create([
            'user_id' => $userId ?? auth()->id(),
            'action' => $action,
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'description' => Str::limit($description, 297),
        ]);
    }

    /** "Subject. Alasan: ..." for rejections; the reason is cut at 200 characters so the line fits the column. */
    public static function withReason(string $subject, ?string $reason): string
    {
        return filled($reason) ? rtrim($subject, '.').'. Alasan: '.Str::limit(trim($reason), 200) : $subject;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    public function actionLabel(): string
    {
        return self::ACTIONS[$this->action] ?? $this->action;
    }
}
