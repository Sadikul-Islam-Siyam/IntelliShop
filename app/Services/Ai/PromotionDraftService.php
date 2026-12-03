<?php

namespace App\Services\Ai;

use App\Models\MarkdownRecommendation;
use App\Models\MarketBasketRule;

/**
 * PromotionDraftService
 *
 * Uses Gemini (with deterministic fallback) to draft ready-to-send promotional
 * email copy combining target customer segment, top Market Basket cross-sell pair,
 * and expiring batch markdown opportunities.
 */
class PromotionDraftService
{
    public function __construct(
        protected GeminiClient $gemini
    ) {}

    /**
     * Draft a targeted promotional campaign for a customer segment.
     *
     * @return array{segment: string, subject: string, headline: string, body: string, call_to_action: string, suggested_discount_pct: int, context_summary: string, engine: string}
     */
    public function draftCampaign(string $segment = 'VIP', ?string $goal = null): array
    {
        $segment = trim($segment) !== '' ? trim($segment) : 'VIP';

        $topRule = MarketBasketRule::query()
            ->with(['antecedent:id,name,sku', 'consequent:id,name,sku'])
            ->orderByDesc('lift')
            ->orderByDesc('confidence')
            ->first();

        $topMarkdown = MarkdownRecommendation::query()
            ->with(['product:id,name,sku,selling_price'])
            ->where('status', 'open')
            ->orderByDesc('surplus_qty')
            ->first();

        $crossSellPairName = $topRule && $topRule->antecedent && $topRule->consequent
            ? "{$topRule->antecedent->name} and {$topRule->consequent->name}"
            : 'everyday essentials bundle';

        $crossSellInternalContext = $topRule && $topRule->antecedent && $topRule->consequent
            ? "{$topRule->antecedent->name} + {$topRule->consequent->name}"
            : 'everyday essentials bundle';

        $markdownProduct = $topMarkdown?->product?->name;
        $suggestedDiscount = $topMarkdown ? max(5, min(50, (int) round((float) $topMarkdown->suggested_markdown_pct))) : 15;

        $contextSummary = $markdownProduct
            ? "Focus product: {$markdownProduct} ({$suggestedDiscount}% markdown) • Bundle: {$crossSellInternalContext}"
            : "Featured bundle: {$crossSellInternalContext}";

        if ($this->gemini->isConfigured()) {
            $schema = [
                'type' => 'object',
                'properties' => [
                    'subject' => ['type' => 'string'],
                    'headline' => ['type' => 'string'],
                    'body' => ['type' => 'string'],
                    'call_to_action' => ['type' => 'string'],
                    'suggested_discount_pct' => ['type' => 'integer'],
                ],
                'required' => ['subject', 'headline', 'body', 'call_to_action', 'suggested_discount_pct'],
            ];

            $promptData = [
                'store_name' => 'IntelliShop',
                'currency' => 'BDT (৳)',
                'customer_segment' => $segment,
                'campaign_goal' => $goal ?: 'Increase repeat visits and clear surplus stock',
                'featured_bundle' => $crossSellPairName,
                'clearance_product' => $markdownProduct,
                'recommended_discount_pct' => $suggestedDiscount,
            ];

            $ai = $this->gemini->generateJson(
                systemInstruction: 'You are a concise supermarket marketing copywriter for IntelliShop (Bangladesh, currency BDT ৳). Write a warm, trustworthy, short promotional email draft grounded strictly in the provided JSON context. Never include internal analytics statistics like lift, confidence, or support scores. Keep body under 70 words.',
                input: json_encode($promptData, JSON_UNESCAPED_UNICODE) ?: '{}',
                schema: $schema,
                temperature: 0.5,
                maxOutputTokens: 350
            );

            if (is_array($ai) && !empty($ai['subject']) && !empty($ai['body'])) {
                return [
                    'segment' => $segment,
                    'subject' => trim((string) $ai['subject']),
                    'headline' => trim((string) ($ai['headline'] ?? $ai['subject'])),
                    'body' => trim((string) $ai['body']),
                    'call_to_action' => trim((string) ($ai['call_to_action'] ?? 'Shop the Offer Today')),
                    'suggested_discount_pct' => max(5, min(60, (int) ($ai['suggested_discount_pct'] ?? $suggestedDiscount))),
                    'context_summary' => $contextSummary,
                    'engine' => 'gemini',
                ];
            }
        }

        $productHighlight = $markdownProduct ?: 'our freshest weekly favorites';

        return [
            'segment' => $segment,
            'subject' => "Exclusive {$suggestedDiscount}% Off for Our {$segment} Shoppers at IntelliShop",
            'headline' => "Fresh Savings Tailored for {$segment} Members",
            'body' => "Hi there! As a valued {$segment} customer at IntelliShop, enjoy {$suggestedDiscount}% off {$productHighlight} this week. Don't miss our popular {$crossSellPairName} combo — visit your nearest branch before this limited-time offer ends!",
            'call_to_action' => "Claim {$suggestedDiscount}% Off In-Store",
            'suggested_discount_pct' => $suggestedDiscount,
            'context_summary' => $contextSummary,
            'engine' => 'deterministic',
        ];
    }
}
