<?php

namespace App\Http\Resources;

use App\Services\CustomerMembershipService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CustomerResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $isActivePremium = $this->isActivePremium();
        $discountPct = $isActivePremium
            ? app(CustomerMembershipService::class)->discountPercent()
            : 0.0;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'address' => $this->address,
            'segment' => $this->segment,
            'loyalty_points' => $this->loyalty_points,
            'is_premium' => (bool) $this->is_premium,
            'is_active_premium' => $isActivePremium,
            'premium_started_at' => $this->premium_started_at?->toIso8601String(),
            'premium_expires_at' => $this->premium_expires_at?->toIso8601String(),
            'premium_days_remaining' => $this->premiumDaysRemaining(),
            'premium_discount_pct' => $discountPct,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
