<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/** A testimonial on /testimoni. Public only when disetujui and is_visible; self-submitted ones start as menunggu. */
class Testimonial extends Model
{
    public const KINDS = ['alumni' => 'Alumni', 'mahasiswa' => 'Mahasiswa', 'perusahaan' => 'Perusahaan'];

    public const STATUSES = ['menunggu' => 'Menunggu persetujuan', 'disetujui' => 'Disetujui', 'ditolak' => 'Ditolak'];

    protected $fillable = ['name', 'role', 'kind', 'photo_path', 'rating', 'quote', 'sort_order', 'is_visible', 'is_sample', 'status', 'submitted_by_user_id'];

    protected function casts(): array
    {
        return ['rating' => 'decimal:1', 'sort_order' => 'integer', 'is_visible' => 'boolean', 'is_sample' => 'boolean'];
    }

    /** Rating steps shown in forms: 1, 1.5 ... 5. Keys are the stored strings. */
    public static function ratingOptions(): array
    {
        $options = [];
        for ($v = 1.0; $v <= 5.0; $v += 0.5) {
            $options[number_format($v, 1, '.', '')] = self::format($v);
        }

        return $options;
    }

    /** "4,5/5" (Indonesian decimal comma). */
    public static function format(float|string $rating): string
    {
        return rtrim(rtrim(number_format((float) $rating, 1, ',', ''), '0'), ',').'/5';
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', 'disetujui')->where('is_visible', true)->orderBy('sort_order')->orderBy('id');
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by_user_id');
    }

    public function ratingLabel(): string
    {
        return self::format($this->rating);
    }

    public function photoUrl(): ?string
    {
        return $this->photo_path ? Storage::disk('public')->url($this->photo_path) : null;
    }

    public function initials(): string
    {
        $words = preg_split('/\s+/', trim(preg_replace('/^[^\p{L}]+/u', '', $this->name))) ?: [];

        return mb_strtoupper(mb_substr($words[0] ?? '?', 0, 1).(isset($words[1]) ? mb_substr($words[1], 0, 1) : ''));
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }
}
