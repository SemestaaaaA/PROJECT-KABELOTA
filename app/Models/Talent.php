<?php

namespace App\Models;

use App\Enums\Availability;
use App\Support\ListQuery;
use App\Support\Package;
use App\Support\ProfileChoices;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Talent extends Model
{
    use HasFactory;

    protected $table = 'talents';

    // listing_credits changes only through App\Support\PaidListing (approve adds, activate spends).
    protected $guarded = ['listing_credits'];

    /** Contact data never leaves the server until a talent accepts an offer. */
    protected $hidden = ['email', 'phone', 'cv_path', 'transcript_path'];

    protected function casts(): array
    {
        return [
            'availability' => Availability::class,
            'preferred_locations' => 'array',
            'skills' => 'array',
            'gpa' => 'decimal:2',
            'is_visible' => 'boolean',
            'endorsed_at' => 'datetime',
            'skk_verified_at' => 'datetime',
            'show_ring' => 'boolean',
            'hmts_share_consent' => 'boolean',
            'listing_credits' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        // Admin deletes (Filament) and account deletion: the encrypted SKK barcode files go with the talent.
        static::deleting(function (Talent $talent) {
            $paths = $talent->certifications()->whereNotNull('barcode_path')->pluck('barcode_path')->all();
            $paths && Storage::disk('local')->delete($paths);
            // Transfer proofs of listing purchases (paid_listing) are private files of this talent too.
            $proofs = $talent->listingPurchases()->whereNotNull('proof_path')->pluck('proof_path')->all();
            $proofs && Storage::disk('local')->delete($proofs);
        });
    }

    /** Has an SKK; uses a loaded relation when there is one (cards load primaryCertification). */
    public function hasSkk(): bool
    {
        return match (true) {
            $this->relationLoaded('certifications') => $this->certifications->isNotEmpty(),
            $this->relationLoaded('primaryCertification') => $this->primaryCertification !== null,
            default => $this->certifications()->exists(),
        };
    }

    /**
     * Rule 1b of the plan: the #OpenToWork ring, paid listing and the "SKK Terverifikasi" mark need a verified SKK
     * once an SKK is entered; a talent without SKK is not held to it. Without admin verification (basic) there is
     * no check to wait for, so it passes.
     */
    public function hasVerifiedOrNoSkk(): bool
    {
        return ! Package::has('skk_verification') || $this->isSkkVerified() || ! $this->hasSkk();
    }

    /** The optional ring around the photo: switched on, available for work, and (alumni only) SKK verified or none. */
    public function showsRing(): bool
    {
        return $this->show_ring && $this->availability === Availability::Tersedia && (! $this->isAlumni() || $this->hasVerifiedOrNoSkk());
    }

    /** intern (mahasiswa), hmts (alumni with an active HMTS membership) or open (other alumni). */
    public function ringVariant(): string
    {
        return match (true) {
            ! $this->isAlumni() => 'intern',
            $this->isHmtsActive() => 'hmts',
            default => 'open',
        };
    }

    /** An SKK row without its barcode/QR image: it cannot be checked, so the SKK shows as not verified. */
    public function skkLacksBarcode(): bool
    {
        $certs = $this->relationLoaded('certifications') ? $this->certifications : $this->certifications()->get();

        return $certs->contains(fn ($c) => ! $c->hasBarcode());
    }

    /** Admin compared the barcode/QR image with the LPJK site (skk_verification). */
    public function isSkkVerified(): bool
    {
        return $this->skk_verified_at !== null;
    }

    /**
     * Whether the SKK counts in jenjang filters, sorting and TenderFit. With admin verification only a verified
     * SKK counts; without it (basic) the self-declared SKK counts, as there is no check to wait for.
     */
    public function skkCounts(): bool
    {
        return $this->isSkkVerified() || ! Package::has('skk_verification');
    }

    /** Talents waiting for the admin LPJK check: every SKK row has its barcode/QR image, not verified and not rejected. */
    public function scopeSkkQueue(Builder $query): Builder
    {
        return $query->whereHas('certifications')->whereDoesntHave('certifications', fn ($c) => $c->whereNull('barcode_path'))
            ->whereNull('skk_verified_at')->whereNull('skk_review_note');
    }

    /** Talents whose SKK counts (see skkCounts()). */
    public function scopeSkkCounted(Builder $query): Builder
    {
        return $query->when(Package::has('skk_verification'), fn ($q) => $q->whereNotNull('skk_verified_at'));
    }

    /** "Direkomendasikan HMTS" (endorsement). False outside a package with the feature; the data stays. */
    public function isEndorsed(): bool
    {
        return $this->endorsed_at !== null && Package::has('endorsement');
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function certifications(): HasMany
    {
        return $this->hasMany(Certification::class)->orderByDesc('jenjang');
    }

    public function primaryCertification(): HasOne
    {
        return $this->hasOne(Certification::class)->ofMany('jenjang', 'max');
    }

    public function projects(): HasMany
    {
        return $this->hasMany(Project::class)->orderByDesc('year_start');
    }

    public function educations(): HasMany
    {
        return $this->hasMany(TalentEducation::class)->orderBy('sort_order')->orderBy('id');
    }

    /** Highest jenjang (then latest year); expects educations loaded. */
    public function highestEducation(): ?TalentEducation
    {
        return $this->educations->sortByDesc(fn (TalentEducation $e) => $e->rank() * 10000 + ($e->graduation_year ?? 9999))->first();
    }

    public function listingPurchases(): HasMany
    {
        return $this->hasMany(ProfileListingPurchase::class);
    }

    public function listings(): HasMany
    {
        return $this->hasMany(ProfileListing::class);
    }

    /**
     * Has an active paid listing (paid_listing). Lists load it as `listed_now` (withExists) so cards add no query.
     * Listings keep working until they end even after the admin switches sales off.
     */
    public function isListed(): bool
    {
        if (! Package::has('paid_listing')) {
            return false;
        }

        return array_key_exists('listed_now', $this->attributes)
            ? (bool) $this->attributes['listed_now']
            : $this->listings()->active()->exists();
    }

    /** Adds `listed_now` for isListed(); a no-op outside the package. */
    public function scopeWithListedNow(Builder $query): Builder
    {
        return $query->when(Package::has('paid_listing'), fn ($q) => $q->withExists(['listings as listed_now' => fn ($l) => $l->active()]));
    }

    /** Listed profiles first, then whatever order follows. Still inside the filters already applied. */
    public function scopeListedFirst(Builder $query): Builder
    {
        return $query->when(Package::has('paid_listing'), fn ($q) => $q->orderByDesc(
            ProfileListing::selectRaw('count(*)')->whereColumn('talent_id', 'talents.id')->active()
        ));
    }

    public function applications(): HasMany
    {
        return $this->hasMany(JobApplication::class);
    }

    public function offers(): HasMany
    {
        return $this->hasMany(RecruitmentOffer::class);
    }

    public function isAlumni(): bool
    {
        return $this->type === 'alumni';
    }

    public function experienceYears(): ?int
    {
        return $this->experience_since ? max(0, now()->year - $this->experience_since) : null;
    }

    /** "3 tahun" / "3 thn"; alumni who have not worked yet (no start year) read "Belum bekerja". */
    public function experienceLabel(bool $short = false): string
    {
        $years = $this->experienceYears();

        return $years === null ? 'Belum bekerja' : $years.($short ? ' thn' : ' tahun');
    }

    public function hmtsLabel(): string
    {
        return config('kabelota.hmts_statuses')[$this->hmts_status] ?? 'Pasif';
    }

    public function isHmtsActive(): bool
    {
        return $this->hmts_status !== 'pasif';
    }

    public function photoUrl(): ?string
    {
        return $this->photo_path ? Storage::disk('public')->url($this->photo_path) : null;
    }

    /** Checklist used by the profile builder and the "Ini profil Anda" card. */
    public function completeness(): array
    {
        $items = [
            'Foto profil' => (bool) $this->photo_path,
            'Ringkasan singkat' => filled($this->bio),
            // Every stored row has jenjang and jurusan (rows without jurusan are not saved).
            'Riwayat pendidikan' => $this->relationLoaded('educations') ? $this->educations->isNotEmpty() : $this->educations()->exists(),
            'CV (PDF)' => (bool) $this->cv_path,
            'Keahlian software' => count($this->skills ?? []) > 0,
            $this->isAlumni() ? 'SKK' : 'Transkrip nilai' => $this->isAlumni()
                ? $this->certifications()->exists()
                : (bool) $this->transcript_path,
            $this->isAlumni() ? 'Riwayat pekerjaan' : 'Riwayat organisasi dan kerja praktik' => $this->projects()->exists(),
        ];

        return ['items' => $items, 'percent' => (int) round(collect($items)->filter()->count() / count($items) * 100)];
    }

    /** Name shown to guests: first name plus the initial of the last name ("Rina L."), without degrees. */
    public function guestName(): string
    {
        $name = trim(Str::before((string) $this->name, ','));
        $words = preg_split('/\s+/', preg_replace('/^(Muh\.|Moh\.|Hj\.|Ir\.)\s*/', '', $name), -1, PREG_SPLIT_NO_EMPTY);
        if (count($words) < 2) {
            return $words[0] ?? 'Talenta';
        }

        return $words[0].' '.mb_strtoupper(mb_substr(end($words), 0, 1)).'.';
    }

    public function initials(): string
    {
        $words = preg_split('/\s+/', preg_replace('/^(Muh\.|Moh\.|Hj\.)\s*/', '', $this->name));

        return mb_strtoupper(collect($words)->take(2)->map(fn ($w) => mb_substr($w, 0, 1))->implode(''));
    }

    /** Apply the talent-search filters from a request query array. */
    public function scopeSearch(Builder $query, array $f): Builder
    {
        return $query
            ->where('is_visible', true)
            ->when($f['direkomendasikan'] ?? null, fn ($q) => $q->whereNotNull('endorsed_at'))
            ->when($f['terverifikasi'] ?? null, fn ($q) => $q->whereNotNull('skk_verified_at')->whereHas('certifications'))
            // Also finds typed-in values ("Lainnya"): concentration, software, jabatan kerja, jurusan.
            ->when($f['q'] ?? null, fn ($q, $term) => $q->where(function ($w) use ($term) {
                foreach (['name', 'headline', 'concentration', 'skills'] as $column) {
                    ListQuery::whereContains($w, $column, $term, 'or');
                }
                $w->orWhereHas('projects', fn ($p) => ListQuery::whereContains($p, 'name', $term))
                    ->orWhereHas('certifications', fn ($c) => ListQuery::whereContains($c, 'jabatan_kerja', $term))
                    ->orWhereHas('educations', fn ($e) => ListQuery::whereContains($e, 'major', $term));
            }))
            ->when($f['tipe'] ?? null, fn ($q, $t) => $q->where('type', $t))
            // "Lainnya": any value typed in by the talent, i.e. not in the config list.
            ->when($f['konsentrasi'] ?? null, fn ($q, $k) => $k === ProfileChoices::OTHER
                ? $q->whereNotIn('concentration', ProfileChoices::options('concentration'))
                : $q->where('concentration', $k))
            ->when($f['jabatan'] ?? null, fn ($q, $j) => $q->whereHas('certifications', fn ($c) => $j === ProfileChoices::OTHER
                ? $c->whereNotIn('jabatan_kerja', ProfileChoices::options('jabatan_kerja'))
                : $c->where('jabatan_kerja', $j)))
            // Pendidikan terakhir: has this jenjang and nothing higher.
            ->when($f['pendidikan'] ?? null, fn ($q, $level) => $q
                ->whereHas('educations', fn ($e) => $e->where('level', $level))
                ->whereDoesntHave('educations', fn ($e) => $e->whereIn('level', array_slice(array_keys(config('kabelota.education_levels')), TalentEducation::rankOf($level)))))
            // An unverified SKK is shown (labelled) but does not meet a jenjang requirement.
            ->when($f['jenjang'] ?? null, fn ($q, $levels) => $q->skkCounted()->whereHas('certifications', fn ($c) => $c->whereIn('jenjang', (array) $levels)))
            ->when($f['pengalaman'] ?? null, fn ($q, $min) => $q->where('experience_since', '<=', now()->year - (int) $min))
            // "Lainnya": a typed-in domisili or placement (not in the config list).
            ->when($f['lokasi'] ?? null, fn ($q, $loc) => $q->where(fn ($w) => $loc === ProfileChoices::OTHER
                ? $w->whereNotIn('city', ProfileChoices::options('city'))->orWhereNotNull('preferred_location_other')
                : $w->where('city', $loc)->orWhereJsonContains('preferred_locations', $loc)))
            ->when($f['status'] ?? null, fn ($q, $s) => $q->whereIn('availability', (array) $s));
    }
}
