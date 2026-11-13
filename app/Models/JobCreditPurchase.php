<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A bundle of job credits bought by bank transfer. The price is fixed when it is created. */
class JobCreditPurchase extends Model
{
    public const STATUSES = ['menunggu' => 'Menunggu verifikasi', 'disetujui' => 'Disetujui', 'ditolak' => 'Ditolak'];

    protected $fillable = ['company_id', 'quantity', 'price', 'discount_percent', 'status', 'proof_path', 'proof_hash'];

    protected function casts(): array
    {
        return ['quantity' => 'integer', 'price' => 'integer', 'discount_percent' => 'integer', 'approved_at' => 'datetime'];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }
}
