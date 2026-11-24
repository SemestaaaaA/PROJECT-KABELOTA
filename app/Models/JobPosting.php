<?php

namespace App\Models;

use App\Support\JobCredits;
use App\Support\JobPrices;
use App\Support\Package;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A job posting, or one position of a War Tender (tender_id set).
 *
 * Invariant for tender positions: they are never normal postings. The STANDALONE global scope keeps every row
 * with a tender_id out of all JobPosting queries (public lists, home, company pages, company counts, sitemap,
 * Filament resource and widgets, revenue, the expiry command). Reach them only through Tender::positions() or
 * an explicit withoutGlobalScope(JobPosting::STANDALONE). On top of that, until the tender is approved a position
 * has status TENDER_DRAFT (not aktif, not menunggu_verifikasi), price 0 (the tender carries the price) and an
 * audience derived from its kelompok on the server.
 */
class JobPosting extends Model
{
    /** Global scope name: hides tender positions from every normal posting query. */
    public const STANDALONE = 'standalone';

    /** Status of a tender position before its tender is approved: never live, never in the payment queue. */
    public const TENDER_DRAFT = 'tender_draf';

    /** Who may apply, as shown on the badge. */
    public const AUDIENCES = ['mahasiswa' => 'Untuk mahasiswa', 'alumni' => 'Untuk alumni', 'semua' => 'Alumni dan mahasiswa'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['closes_at' => 'date', 'approved_at' => 'datetime', 'price' => 'integer', 'days' => 'integer', 'is_featured' => 'boolean', 'free_trial' => 'boolean', 'featured_until' => 'date', 'paid_with_credit' => 'boolean', 'credit_refunded_at' => 'datetime',
            'skk_level' => 'integer', 'experience_years' => 'integer', 'quota' => 'integer', 'filled_count' => 'integer', 'sort_order' => 'integer'];
    }

    protected static function booted(): void
    {
        static::addGlobalScope(self::STANDALONE, fn (Builder $query) => $query->whereNull($query->qualifyColumn('tender_id')));

        // The price is fixed when the posting is created; later price changes do not touch it.
        static::creating(function (JobPosting $job) {
            $job->price ??= JobPrices::package((string) $job->package);
            $job->days ??= JobPrices::days((string) $job->package);
            $job->audience ??= self::audienceFor((string) $job->package);
        });

        // A waiting credit-paid posting that is rejected or deleted gives its credit back, through any path
        // (Tolak action, edit form, delete). JobCredits::refundPosting makes sure it happens at most once.
        static::updated(function (JobPosting $job) {
            if ($job->wasChanged('status') && $job->status === 'ditolak' && $job->getOriginal('status') === 'menunggu_verifikasi') {
                JobCredits::refundPosting($job);
            }
        });
        static::deleting(function (JobPosting $job) {
            if ($job->status === 'menunggu_verifikasi') {
                JobCredits::refundPosting($job);
            }
        });

        // A Disorot posting stays on top for its whole period on air: featured_until follows closes_at.
        static::saving(function (JobPosting $job) {
            // An admin who moves a posting to another package moves its audience with it.
            if ($job->exists && $job->isDirty('package') && ! $job->isDirty('audience')) {
                $job->audience = self::audienceFor((string) $job->package);
            }
            if ($job->isDirty(['is_featured', 'closes_at'])) {
                $job->featured_until = $job->is_featured ? $job->closes_at : null;
            }
        });
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function tender(): BelongsTo
    {
        return $this->belongsTo(Tender::class);
    }

    /** One position of a War Tender rather than a normal posting. */
    public function isTenderPosition(): bool
    {
        return $this->tender_id !== null;
    }

    /** Places of a tender position not yet filled. */
    public function remainingSlots(): int
    {
        return max(0, (int) $this->quota - (int) $this->filled_count);
    }

    public function isFull(): bool
    {
        return $this->remainingSlots() === 0;
    }

    public function applications(): HasMany
    {
        return $this->hasMany(JobApplication::class);
    }

    /** Waiting for the admin's check: a transfer proof, a prepaid credit, or a free posting (mode gratis). */
    public function scopeAwaitingPaymentCheck(Builder $query): Builder
    {
        return $query->where('status', 'menunggu_verifikasi')
            ->where(fn (Builder $q) => $q->whereNotNull('payment_proof_path')->orWhere('paid_with_credit', true)->orWhere('free_trial', true));
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', 'aktif')->whereDate('closes_at', '>=', today());
    }

    /** Disorot postings still in their period first (featured_listing), then Tenaga Ahli, then soonest closing. */
    public function scopeFeaturedOrder(Builder $query): Builder
    {
        if (Package::has('featured_listing')) {
            $query->orderByRaw('case when is_featured = ? and featured_until >= ? then 0 else 1 end', [true, today()->toDateString()]);
        }

        return $query->orderByRaw("case package when 'tenaga_ahli' then 0 when 'reguler' then 1 else 2 end")
            ->orderBy('closes_at');
    }

    /** Live, paid "Disorot" highlight. False outside a package with featured_listing (the data stays). */
    public function isFeatured(): bool
    {
        return $this->is_featured && $this->featured_until?->gte(today()) && $this->status === 'aktif' && Package::has('featured_listing');
    }

    /** What the company paid (stored when the posting was created). */
    public function paidPrice(): int
    {
        return (int) ($this->price ?? JobPrices::package((string) $this->package));
    }

    /** Days on air paid for; approval counts closes_at from here. */
    public function daysOnAir(): int
    {
        return (int) ($this->days ?? JobPrices::days((string) $this->package));
    }

    public function packageLabel(): string
    {
        return JobPrices::label((string) $this->package);
    }

    /**
     * Audience decided by the package: Magang for students, Tenaga Ahli for graduates. Only Reguler lets the
     * company choose, and then only whether students may apply too.
     */
    public static function audienceFor(string $package, bool $acceptStudents = true): string
    {
        return match ($package) {
            'magang' => 'mahasiswa',
            'tenaga_ahli' => 'alumni',
            default => $acceptStudents ? 'semua' : 'alumni',
        };
    }

    public function audienceLabel(): string
    {
        return self::AUDIENCES[$this->audience] ?? self::AUDIENCES['semua'];
    }

    public function audienceIcon(): string
    {
        return ['mahasiswa' => 'ph-student', 'alumni' => 'ph-graduation-cap'][$this->audience] ?? 'ph-users-three';
    }

    /** Postings a talent of this type ('alumni' or 'mahasiswa') may apply to. */
    public function scopeOpenTo(Builder $query, string $type): Builder
    {
        return $query->whereIn('audience', [$type, 'semua']);
    }

    public function acceptsTalent(Talent $talent): bool
    {
        return match ($this->audience) {
            'alumni' => $talent->isAlumni(),
            'mahasiswa' => ! $talent->isAlumni(),
            default => true,
        };
    }

    /** Short reason next to a disabled Lamar button; null when the talent may apply. */
    public function audienceBlockedReason(Talent $talent): ?string
    {
        if ($this->acceptsTalent($talent)) {
            return null;
        }

        return $this->audience === 'alumni' ? 'Khusus alumni' : 'Khusus mahasiswa';
    }

    /** Message for the 422 response when a talent of the wrong type applies. */
    public function audienceRefusedMessage(Talent $talent): ?string
    {
        if ($this->acceptsTalent($talent)) {
            return null;
        }

        return $this->audience === 'alumni'
            ? 'Lowongan ini khusus alumni. Profil Anda terdaftar sebagai mahasiswa, jadi belum bisa melamar.'
            : 'Lowongan ini khusus mahasiswa. Profil Anda terdaftar sebagai alumni, jadi belum bisa melamar.';
    }

    public function isHighlighted(): bool
    {
        return $this->package === 'tenaga_ahli';
    }
}
