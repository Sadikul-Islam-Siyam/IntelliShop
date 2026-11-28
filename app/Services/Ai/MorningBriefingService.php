<?php

namespace App\Services\Ai;

use App\Models\AiRecommendation;
use App\Models\CycleCount;
use App\Models\MarkdownRecommendation;
use App\Models\SalesAnomaly;
use App\Models\StockPrediction;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

/**
 * MorningBriefingService
 *
 * Synthesizes verified database signals (stock-out risks, open AI recommendations,
 * sales anomalies, phantom inventory cycle counts, and expiring batch markdowns)
 * into a concise 3-bullet "Today's Action Plan" using Gemini (with deterministic fallback).
 */
class MorningBriefingService
{
    public function __construct(
        protected GeminiClient $gemini
    ) {}

    /**
     * Build a cached role & branch-scoped morning briefing.
     *
     * @return array{headline: string, bullets: list<string>, signals: array<string, int>, engine: string, generated_at: string}
     */
    public function getBriefing(User $user, string $roleSlug, bool $forceRefresh = false): array
    {
        $branchId = $user->isSuperAdmin() ? null : $user->branch_id;
        $cacheKey = 'ai:morning_briefing:' . $roleSlug . ':b:' . ($branchId ?? 'all');

        if ($forceRefresh || app()->runningUnitTests()) {
            Cache::forget($cacheKey);
        }

        if (app()->runningUnitTests()) {
            return $this->buildBriefing($branchId, $roleSlug);
        }

        return Cache::remember($cacheKey, now()->addMinutes(5), fn () => $this->buildBriefing($branchId, $roleSlug));
    }

    /**
     * @return array{headline: string, bullets: list<string>, signals: array<string, int>, engine: string, generated_at: string}
     */
    protected function buildBriefing(?int $branchId, string $roleSlug): array
    {
        $highRiskCount = StockPrediction::query()
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->where('risk_level', 'HIGH')
            ->count();

        $topRiskProduct = StockPrediction::query()
            ->with('product:id,name,sku')
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->where('risk_level', 'HIGH')
            ->orderBy('predicted_stockout_date')
            ->first();

        $openRecsCount = AiRecommendation::query()
            ->where('status', 'open')
            ->count();

        $newAnomaliesCount = SalesAnomaly::query()
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->where('status', 'new')
            ->count();

        $openPhantomCount = CycleCount::query()
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->where('status', 'open')
            ->where('trigger_source', 'phantom_inventory')
            ->count();

        $expiringMarkdownCount = MarkdownRecommendation::query()
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->where('status', 'open')
            ->count();

        $signals = [
            'high_stockout_risk' => $highRiskCount,
            'open_recommendations' => $openRecsCount,
            'unreviewed_anomalies' => $newAnomaliesCount,
            'open_phantom_cycle_counts' => $openPhantomCount,
            'expiring_batch_markdowns' => $expiringMarkdownCount,
        ];

        $contextPayload = [
            'role' => $roleSlug,
            'signals' => $signals,
            'most_urgent_stockout_product' => $topRiskProduct?->product?->name,
            'most_urgent_stockout_qty' => $topRiskProduct ? (int) $topRiskProduct->current_stock : null,
            'currency' => 'BDT (৳)',
        ];

        if ($this->gemini->isConfigured()) {
            $schema = [
                'type' => 'object',
                'properties' => [
                    'headline' => ['type' => 'string'],
                    'bullets' => [
                        'type' => 'array',
                        'items' => ['type' => 'string'],
                        'minItems' => 2,
                        'maxItems' => 3,
                    ],
                ],
                'required' => ['headline', 'bullets'],
            ];

            $systemPrompt = 'You are IntelliShop\'s retail operations copilot. Summarize ONLY the exact JSON operational metrics provided into a crisp 1-sentence headline and 2 to 3 short, actionable bullet points for a supermarket manager. Never invent numbers, products, or facts not present in the input JSON.';

            $ai = $this->gemini->generateJson(
                systemInstruction: $systemPrompt,
                input: json_encode($contextPayload, JSON_UNESCAPED_UNICODE) ?: '{}',
                schema: $schema,
                temperature: 0.2,
                maxOutputTokens: 320
            );

            if (is_array($ai) && !empty($ai['headline']) && !empty($ai['bullets']) && is_array($ai['bullets'])) {
                return [
                    'headline' => trim((string) $ai['headline']),
                    'bullets' => array_values(array_slice(array_map('strval', $ai['bullets']), 0, 3)),
                    'signals' => $signals,
                    'engine' => 'gemini',
                    'generated_at' => now()->toIso8601String(),
                ];
            }
        }

        return $this->deterministicBriefing($signals, $topRiskProduct?->product?->name);
    }

    /**
     * Deterministic fallback briefing when Gemini API key is not configured or unavailable.
     *
     * @param  array<string, int>  $signals
     * @return array{headline: string, bullets: list<string>, signals: array<string, int>, engine: string, generated_at: string}
     */
    protected function deterministicBriefing(array $signals, ?string $topRiskProduct): array
    {
        $bullets = [];

        if ($signals['high_stockout_risk'] > 0) {
            $focus = $topRiskProduct ? " (most urgent: {$topRiskProduct})" : '';
            $bullets[] = "{$signals['high_stockout_risk']} SKU(s) are flagged HIGH stock-out risk{$focus} — review Dynamic Replenishment to draft POs.";
        } else {
            $bullets[] = 'No SKUs are currently at HIGH stock-out risk across monitored inventory.';
        }

        if ($signals['open_phantom_cycle_counts'] > 0 || $signals['unreviewed_anomalies'] > 0) {
            $bullets[] = "{$signals['unreviewed_anomalies']} unreviewed sales anomalies and {$signals['open_phantom_cycle_counts']} open phantom-inventory cycle count(s) await manager review.";
        } else {
            $bullets[] = 'All sales anomalies and phantom-inventory cycle counts are up to date.';
        }

        if ($signals['expiring_batch_markdowns'] > 0 || $signals['open_recommendations'] > 0) {
            $bullets[] = "{$signals['open_recommendations']} prioritized AI recommendation(s) and {$signals['expiring_batch_markdowns']} zero-waste batch markdown alert(s) are queued.";
        } else {
            $bullets[] = 'Recommendation queue is clear — run Expert Rules anytime to re-evaluate branch signals.';
        }

        $totalAlerts = array_sum($signals);
        $headline = $totalAlerts > 0
            ? "You have {$totalAlerts} active operational signal(s) prioritized for review today."
            : 'All store operations are healthy with zero urgent alerts right now.';

        return [
            'headline' => $headline,
            'bullets' => array_slice($bullets, 0, 3),
            'signals' => $signals,
            'engine' => 'deterministic',
            'generated_at' => now()->toIso8601String(),
        ];
    }
}
