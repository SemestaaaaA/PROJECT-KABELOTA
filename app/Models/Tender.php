<?php

namespace App\Models;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Support\Carbon;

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

    /** Marker of each kelompok on the pages: Phosphor icon and short name (the colour comes from CSS .grp-{key}). */
    public const GROUP_META = [
        'ahli' => ['icon' => 'ph-certificate', 'short' => 'Tenaga Ahli'],
        'sub_ahli' => ['icon' => 'ph-ruler', 'short' => 'Sub Professional'],
        'pendukung' => ['icon' => 'ph-users-three', 'short' => 'Tenaga Pendukung'],
    ];

    /** Icon of each status, so a badge never relies on colour alone. */
    public const STATUS_ICONS = [
        'draf' => 'ph-pencil-simple-line',
        'menunggu' => 'ph-hourglass-medium',
        'perlu_revisi' => 'ph-note-pencil',
        'aktif' => 'ph-broadcast',
        'ditutup' => 'ph-lock-simple',
        'kedaluwarsa' => 'ph-clock-countdown',
        'dibatalkan' => 'ph-prohibit',
        'ditolak' => 'ph-x-circle',
    ];

    /** Steps of the status page indicator, in order. */
    public const STEPS = ['draf' => 'Draf', 'kirim' => 'Kirim', 'antrean' => 'Antrean', 'verifikasi' => 'Verifikasi', 'tayang' => 'Tayang', 'selesai' => 'Selesai'];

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
            'submitted_at' => 'datetime', 'approved_at' => 'datetime', 'closes_at' => 'date', 'closed_at' => 'datetime', 'last_applicant_digest_at' => 'datetime', 'last_digest_application_id' => 'integer',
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

    /** Shown to talents: approved, still open today, and the company is verified. */
    public function scopeLive(Builder $query): Builder
    {
        return $query->where('status', 'aktif')->whereDate('closes_at', '>=', today())
            ->whereHas('company', fn (Builder $c) => $c->where('status', 'terverifikasi'));
    }

    public function isLive(): bool
    {
        return $this->status === 'aktif' && $this->closes_at?->gte(today()) && $this->company?->isVerified();
    }

    /** Days left to apply (0 on the closing day). */
    public function daysLeft(): int
    {
        return $this->closes_at ? max(0, (int) today()->diffInDays($this->closes_at, false)) : 0;
    }

    /** A talent may apply to at most this many positions of one tender. */
    public const MAX_APPLICATIONS = 2;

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
            'menunggu' => 'b-info',
            'perlu_revisi' => 'b-contract',
            'ditolak' => 'b-bad',
            'draf' => 'b-plain',
            default => 'b-off',
        };
    }

    public function statusIcon(): string
    {
        return self::STATUS_ICONS[$this->status] ?? 'ph-circle';
    }

    /**
     * The step indicator: each step with its state. done, current (where the tender is now), todo, or a stop:
     * warn (perlu revisi), bad (ditolak), off (dibatalkan) at the step where it stopped.
     *
     * @return list<array{key: string, label: string, state: string, note: string}>
     */
    public function steps(): array
    {
        $at = match ($this->status) {
            'draf' => ['draf', 'current'],
            'menunggu' => ['antrean', 'current'],
            'perlu_revisi' => ['verifikasi', 'warn'],
            'ditolak' => ['verifikasi', 'bad'],
            'aktif' => ['tayang', 'current'],
            'ditutup', 'kedaluwarsa' => ['selesai', 'done'],
            'dibatalkan' => [$this->isPaid() ? 'antrean' : 'draf', 'off'],
            default => ['draf', 'current'],
        };
        $keys = array_keys(self::STEPS);
        $index = array_search($at[0], $keys, true);
        $date = fn (?DateTimeInterface $d) => $d ? Carbon::instance($d)->translatedFormat('j M Y') : null;

        $notes = [
            'draf' => $this->status === 'draf' ? 'Bebas diubah, belum ada biaya' : $date($this->created_at),
            'kirim' => $date($this->submitted_at) ?? 'Bukti bayar dan dokumen',
            'antrean' => $this->status === 'menunggu' ? 'Nomor '.$this->queue_number : 'Urutan pemeriksaan',
            'verifikasi' => match ($this->status) {
                'perlu_revisi' => 'Perlu revisi',
                'ditolak' => 'Ditolak',
                default => $date($this->approved_at) ?? 'Diperiksa admin',
            },
            'tayang' => $this->closes_at && in_array($this->status, ['aktif', 'ditutup', 'kedaluwarsa'], true) ? 'Sampai '.$date($this->closes_at) : 'Talenta melamar',
            'selesai' => in_array($this->status, ['ditutup', 'kedaluwarsa'], true) ? $this->statusLabel().' '.$date($this->closed_at ?? $this->updated_at) : 'Riwayat dan ringkasan',
        ];
        if ($this->status === 'dibatalkan') {
            $notes[$at[0]] = 'Dibatalkan';
        }

        return array_map(fn (string $key, int $i) => [
            'key' => $key,
            'label' => self::STEPS[$key],
            'state' => $i < $index ? 'done' : ($i === $index ? $at[1] : 'todo'),
            'note' => (string) $notes[$key],
        ], $keys, array_keys($keys));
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

    /** People hired so far (sum of filled_count), from the loaded positions or a withSum('positions as filled') column. */
    public function filledCount(): int
    {
        if (array_key_exists('filled', $this->attributes)) {
            return (int) $this->attributes['filled'];
        }

        return (int) $this->positions->sum('filled_count');
    }

    /** Applications to all positions (read-only counts for the admin table). */
    public function applications(): HasManyThrough
    {
        return $this->hasManyThrough(JobApplication::class, JobPosting::class);
    }

    /**
     * Next number in the verification queue: after the highest one still waiting. Call it inside the transaction
     * that sets the status: the waiting rows are read with a lock (on MySQL also the gap of the status index),
     * so two tenders sent at once wait for each other, or one deadlocks and is retried, and never share a number.
     */
    public static function nextQueueNumber(): int
    {
        return (int) self::where('status', 'menunggu')->lockForUpdate()->pluck('queue_number')->max() + 1;
    }
}
