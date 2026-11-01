<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A package of listing credits bought by a talent by bank transfer (paid_listing). The price is fixed on creation. */
class ProfileListingPurchase extends Model
{
    public const STATUSES = ['menunggu' => 'Menunggu verifikasi', 'disetujui' => 'Disetujui', 'ditolak' => 'Ditolak'];

    protected $fillable = ['talent_id', 'quantity', 'price', 'status', 'proof_path', 'proof_hash'];

    protected function casts(): array
    {
        return ['quantity' => 'integer', 'price' => 'integer', 'approved_at' => 'datetime'];
    }

    public function talent(): BelongsTo
    {
        return $this->belongsTo(Talent::class);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }
}
