<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Customer extends Model
{
    protected $fillable = [
        'name',
        'email',
        'phone',
        'address',
        'segment',
        'loyalty_points',
        'is_premium',
        'premium_started_at',
        'premium_expires_at',
    ];

    protected function casts(): array
    {
        return [
            'loyalty_points' => 'integer',
            'is_premium' => 'boolean',
            'premium_started_at' => 'datetime',
            'premium_expires_at' => 'datetime',
        ];
    }

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }

    public function promotions(): HasMany
    {
        return $this->hasMany(ProductPromotion::class);
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(CustomerMembership::class);
    }

    public function isActivePremium(): bool
    {
        return (bool) $this->is_premium
            && $this->premium_expires_at !== null
            && $this->premium_expires_at->isFuture();
    }

    public function premiumDaysRemaining(): int
    {
        if (!$this->isActivePremium()) {
            return 0;
        }

        return max(1, (int) ceil(now()->diffInHours($this->premium_expires_at, false) / 24));
    }

    public function scopeInSegment($query, ?string $segment)
    {
        return $segment ? $query->where('segment', $segment) : $query;
    }
}
