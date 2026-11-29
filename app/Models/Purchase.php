<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Purchase extends Model
{
    public const PROVIDER_MANUAL = 'manual';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['paid_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function paymentStatusLabel(): ?string
    {
        return match ($this->status) {
            'PENDING' => 'Menunggu pembayaran',
            'PAID' => 'Lunas',
            default => null,
        };
    }
}
