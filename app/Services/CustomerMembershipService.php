<?php

namespace App\Services;

use App\Contracts\SettingsService;
use App\Models\Customer;
use App\Models\CustomerMembership;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CustomerMembershipService
{
    public const DEFAULT_DISCOUNT_PCT = 10.0;

    public function __construct(
        protected ?SettingsService $settingsService = null
    ) {
        $this->settingsService = $settingsService ?? app(SettingsService::class);
    }

    /**
     * Special discount percentage granted to active Premium members (default 10%).
     */
    public function discountPercent(): float
    {
        $pct = (float) ($this->settingsService->get('premium_discount_pct', self::DEFAULT_DISCOUNT_PCT) ?? self::DEFAULT_DISCOUNT_PCT);

        return max(0.0, min(50.0, $pct));
    }

    /**
     * Standard cashier-selectable Premium membership plans (duration + fee in BDT).
     *
     * @return array<int, array{code: string, label: string, duration_days: int, fee: float}>
     */
    public function plans(): array
    {
        return [
            ['code' => 'monthly', 'label' => '1 Month (30 days)', 'duration_days' => 30, 'fee' => 500.00],
            ['code' => 'quarterly', 'label' => '3 Months (90 days)', 'duration_days' => 90, 'fee' => 1200.00],
            ['code' => 'half_yearly', 'label' => '6 Months (180 days)', 'duration_days' => 180, 'fee' => 2000.00],
            ['code' => 'yearly', 'label' => '1 Year (365 days)', 'duration_days' => 365, 'fee' => 3500.00],
        ];
    }

    /**
     * Enroll or renew a customer as a Premium member for a specific duration upon payment at the cashier.
     *
     * @param  array<string, mixed>  $data
     * @return array{customer: Customer, membership: CustomerMembership, discount_pct: float}
     */
    public function enrollOrRenew(
        Customer $customer,
        array $data,
        ?User $cashier = null,
        ?string $ip = null
    ): array {
        $planCode = trim((string) ($data['plan_code'] ?? 'custom'));
        $matchedPlan = collect($this->plans())->firstWhere('code', $planCode);

        $durationDays = isset($data['duration_days']) && (int) $data['duration_days'] > 0
            ? (int) $data['duration_days']
            : (int) ($matchedPlan['duration_days'] ?? 30);

        $feePaid = isset($data['fee_paid']) && is_numeric($data['fee_paid'])
            ? round((float) $data['fee_paid'], 2)
            : (float) ($matchedPlan['fee'] ?? 0.0);

        if ($durationDays < 1 || $durationDays > 3650) {
            throw ValidationException::withMessages([
                'duration_days' => ['Membership duration must be between 1 and 3650 days.'],
            ]);
        }

        if ($feePaid <= 0) {
            throw ValidationException::withMessages([
                'fee_paid' => ['A positive membership fee payment is required to register a Premium customer.'],
            ]);
        }

        $paymentMethod = strtolower(trim((string) ($data['payment_method'] ?? 'cash')));
        if (!in_array($paymentMethod, ['cash', 'card', 'mobile_banking', 'other'], true)) {
            $paymentMethod = 'cash';
        }

        $branchId = !empty($data['branch_id']) ? (int) $data['branch_id'] : ($cashier?->branch_id ?: null);
        $notes = isset($data['notes']) ? trim((string) $data['notes']) : null;

        [$updatedCustomer, $membership] = DB::transaction(function () use (
            $customer,
            $planCode,
            $durationDays,
            $feePaid,
            $paymentMethod,
            $branchId,
            $cashier,
            $notes,
            $ip
        ): array {
            $now = now();
            $alreadyActive = $customer->isActivePremium();

            $startsAt = $alreadyActive ? $customer->premium_expires_at->copy() : $now->copy();
            $expiresAt = $startsAt->copy()->addDays($durationDays);

            $membership = CustomerMembership::create([
                'customer_id' => $customer->id,
                'branch_id' => $branchId,
                'cashier_id' => $cashier?->id,
                'plan_code' => $planCode !== '' ? $planCode : 'custom',
                'duration_days' => $durationDays,
                'fee_paid' => $feePaid,
                'payment_method' => $paymentMethod,
                'starts_at' => $startsAt,
                'expires_at' => $expiresAt,
                'notes' => $notes ?: null,
            ]);

            $customer->update([
                'is_premium' => true,
                'premium_started_at' => $alreadyActive ? ($customer->premium_started_at ?? $now) : $now,
                'premium_expires_at' => $expiresAt,
                'segment' => 'Premium',
            ]);

            AuditLogger::log(
                $cashier?->id,
                $alreadyActive ? 'customers.premium.renew' : 'customers.premium.enroll',
                'customers',
                $customer->id,
                [
                    'membership_id' => $membership->id,
                    'plan_code' => $membership->plan_code,
                    'duration_days' => $durationDays,
                    'fee_paid' => $feePaid,
                    'payment_method' => $paymentMethod,
                    'expires_at' => $expiresAt->toIso8601String(),
                ],
                $ip
            );

            return [$customer->fresh(), $membership];
        });

        return [
            'customer' => $updatedCustomer,
            'membership' => $membership,
            'discount_pct' => $this->discountPercent(),
        ];
    }
}
