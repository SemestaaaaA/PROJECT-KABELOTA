<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Certification extends Model
{
    protected $guarded = [];

    /** Only for the admin LPJK check: never in JSON, company views or search (the owner's export shows it). */
    protected $hidden = ['registration_number', 'barcode_path', 'barcode_mime'];

    protected function casts(): array
    {
        return ['issued_at' => 'date', 'expires_at' => 'date', 'registration_number' => 'encrypted'];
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
