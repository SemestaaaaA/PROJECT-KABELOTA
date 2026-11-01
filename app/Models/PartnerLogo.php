<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/** A partner logo in the "Dipercaya para ahli" strip on the landing page. Paths are on disk "public" or static (/images/...). */
class PartnerLogo extends Model
{
    protected $fillable = ['name', 'logo_path', 'logo_dark_path', 'url', 'sort_order', 'is_visible'];

    protected function casts(): array
    {
        return ['sort_order' => 'integer', 'is_visible' => 'boolean'];
    }

    public function scopeShown(Builder $query): Builder
    {
        return $query->where('is_visible', true)->orderBy('sort_order')->orderBy('id');
    }

    public function url(): string
    {
        return self::resolve($this->logo_path);
    }

    public function darkUrl(): ?string
    {
        return $this->logo_dark_path ? self::resolve($this->logo_dark_path) : null;
    }

    /** Width / height of the light logo, so the browser can reserve space before the image loads. */
    public function ratio(): float
    {
        $file = str_starts_with($this->logo_path, '/images/')
            ? public_path(ltrim($this->logo_path, '/'))
            : Storage::disk('public')->path($this->logo_path);
        $size = is_file($file) ? @getimagesize($file) : false;

        return $size && $size[1] > 0 ? $size[0] / $size[1] : 1.0;
    }

    /** Only http(s) links are ever rendered. */
    public function safeUrl(): ?string
    {
        return $this->url && preg_match('#^https?://#i', $this->url) ? $this->url : null;
    }

    public static function resolve(string $path): string
    {
        return str_starts_with($path, '/images/') ? asset(ltrim($path, '/')) : Storage::disk('public')->url($path);
    }

    /** Removes an uploaded file from the public disk. Static /images/ files are never touched. */
    public static function forget(?string $path): void
    {
        if ($path && ! str_starts_with($path, '/images/')) {
            Storage::disk('public')->delete($path);
        }
    }
}
