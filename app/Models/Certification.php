<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Certification extends Model
{
    /** Most SKK a talent may list (each with its own barcode and expiry). */
    public const MAX = 5;

    protected $guarded = [];

    /** The barcode image is read only through the authorised route: never in JSON, company views or search. */
    protected $hidden = ['barcode_path', 'barcode_mime'];

    protected function casts(): array
    {
        return ['issued_at' => 'date', 'expires_at' => 'date', 'barcode_reminded_at' => 'datetime'];
    }

    public function talent(): BelongsTo
    {
        return $this->belongsTo(Talent::class);
    }

    public function hasBarcode(): bool
    {
        return filled($this->barcode_path);
    }

    public function jenjangLabel(): string
    {
        return config('kabelota.jenjang')[$this->jenjang] ?? (string) $this->jenjang;
    }

    public function isValid(): bool
    {
        return $this->expires_at->isFuture();
    }
}
