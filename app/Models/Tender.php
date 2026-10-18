<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * War Tender (war_tender): one tender, paid once, with many positions grouped in three kelompok.
 *
 * Each position is a job_postings row with tender_id. Those rows are hidden from every normal posting list by
 * JobPosting's STANDALONE global scope; positions() below is the way to reach them.
 *
 * Flow: draf (free to edit) -> menunggu (payment proof and tender document sent, queue number, locked) ->
 * aktif, perlu_revisi (edit again, no new payment) or ditolak. Before approval the company may cancel
 * (dibatalkan). A live tender ends as ditutup or kedaluwarsa.
 */
class Tender extends Model
{
    public const STATUSES = [
        'draf' => 'Draf',
        'menunggu' => 'Menunggu verifikasi',
        'perlu_revisi' => 'Perlu revisi',
        'aktif' => 'Tayang',
        'ditutup' => 'Ditutup',
        'kedaluwarsa' => 'Kedaluwarsa',
        'dibatalkan' => 'Dibatalkan',
        'ditolak' => 'Ditolak',
    ];

    /** The company may change the tender (form, positions, document). */
    public const EDITABLE = ['draf', 'perlu_revisi'];

    /** The company may cancel: only before the admin approved it. */
    public const CANCELLABLE = ['draf', 'perlu_revisi', 'menunggu'];

    /** Tender Saya tabs => statuses in each. */
    public const TABS = [
        'aktif' => ['menunggu', 'perlu_revisi', 'aktif'],
        'draf' => ['draf'],
        'riwayat' => ['ditutup', 'kedaluwarsa', 'dibatalkan', 'ditolak'],
    ];

    public const TAB_LABELS = ['aktif' => 'Aktif', 'draf' => 'Draf', 'riwayat' => 'Riwayat'];

    /** Kelompok, in the order they are shown and stored. */
    public const GROUPS = [
        'ahli' => 'Kelompok Tenaga Ahli (Professional Staff)',
        'sub_ahli' => 'Kelompok Sub Professional Staff',
        'pendukung' => 'Kelompok Tenaga Pendukung',
    ];

    /** Who may apply, decided on the server from the kelompok (never from the form). */
    public const GROUP_AUDIENCE = ['ahli' => 'alumni', 'sub_ahli' => 'alumni', 'pendukung' => 'semua'];

    /**
     * Posting package of a position row, chosen so JobPosting::audienceFor(package) agrees with GROUP_AUDIENCE
     * (tenaga_ahli = alumni, reguler = alumni and mahasiswa). The price of a position is always 0: the tender pays.
     */
    public const GROUP_PACKAGE = ['ahli' => 'tenaga_ahli', 'sub_ahli' => 'tenaga_ahli', 'pendukung' => 'reguler'];

    /** Jenjang SKK a position may ask for (KKNI 7-9, as on the talent profile). Null means Non SKK. */
    public const SKK_LEVELS = [7 => 'Muda', 8 => 'Madya', 9 => 'Utama'];

    /** Most people one tender can ask for (sum of quota over its positions). */
    public const MAX_POSITIONS = 60;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'price' => 'integer', 'days' => 'integer', 'paid_positions' => 'integer', 'queue_number' => 'integer',
            'submitted_at' => 'datetime', 'approved_at' => 'datetime', 'closes_at' => 'date', 'closed_at' => 'datetime',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * Position rows in display order (sort_order is stored kelompok first, see TenderPositions::sync). Bypasses
     * the scope that hides them from posting lists.
     */
    public function positions(): HasMany
    {
        return $this->hasMany(JobPosting::class)->withoutGlobalScope(JobPosting::STANDALONE)
            ->orderBy('sort_order')->orderBy('id');
    }

    public function scopeInTab(Builder $query, string $tab): Builder
    {
        return $query->whereIn('status', self::TABS[$tab] ?? []);
    }

    public function isEditable(): bool
    {
        return in_array($this->status, self::EDITABLE, true);
    }

    public function isCancellable(): bool
    {
        return in_array($this->status, self::CANCELLABLE, true);
    }

    /** Sent for verification at least once (payment proof on file). */
    public function isPaid(): bool
    {
        return filled($this->payment_proof_path);
    }

    /** A revision is resubmitted on the original payment. */
    public function isRevision(): bool
    {
        return $this->status === 'perlu_revisi';
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    /** Badge class for the status. */
    public function statusBadge(): string
    {
        return match ($this->status) {
            'aktif' => 'b-ok',
            'menunggu' => 'b-contract',
            'perlu_revisi' => 'b-new',
            'ditolak' => 'b-bad',
            'draf' => 'b-plain',
            default => 'b-off',
        };
    }

    public static function audienceFor(string $group): string
    {
        return self::GROUP_AUDIENCE[$group] ?? 'alumni';
    }

    /** People asked for (sum of quota), from the loaded positions or a withSum('positions as headcount') column. */
    public function headcount(): int
    {
        if (array_key_exists('headcount', $this->attributes)) {
            return (int) $this->attributes['headcount'];
        }

        return (int) $this->positions->sum('quota');
    }

    /** Next number in the verification queue: after the highest one still waiting. */
    public static function nextQueueNumber(): int
    {
        return (int) self::where('status', 'menunggu')->max('queue_number') + 1;
    }
}
