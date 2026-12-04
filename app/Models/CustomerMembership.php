<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerMembership extends Model
{
    protected $fillable = [
        'customer_id',
        'branch_id',
        'cashier_id',
        'plan_code',
        'duration_days',
        'fee_paid',
        'payment_method',
        'starts_at',
        'expires_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'duration_days' => 'integer',
            'fee_paid' => 'float',
            'starts_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function cashier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cashier_id');
    }
}
