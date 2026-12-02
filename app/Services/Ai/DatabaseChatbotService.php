<?php

namespace App\Services\Ai;

use App\Models\User;
use App\Services\Nlq\AnswerComposer;
use App\Services\Nlq\NlqAuthorizer;
use App\Services\Nlq\WhitelistedQueryRegistry;
use App\Services\NlqIntentService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/**
 * DatabaseChatbotService
 *
 * Full multi-turn AI Database Chatbot powered by Gemini v1 Interactions API:
 *  1. Understands ANY natural-language database question (summaries, comparisons, specific lookups, follow-ups)
 *  2. Generates read-only MySQL SELECT SQL against IntelliShop's curated business schema
 *  3. Validates & runs SQL through SafeReadOnlySqlExecutor (with 1 automatic self-heal retry on SQL errors)
 *  4. Synthesizes a grounded conversational answer in BDT (৳) + returns supporting tabular evidence
 *  5. Falls back to the deterministic whitelisted NLQ pipeline when Gemini is unavailable
 */
class DatabaseChatbotService
{
    public function __construct(
        protected GeminiClient $gemini,
        protected SafeReadOnlySqlExecutor $sqlExecutor,
        protected NlqIntentService $nlqIntentService,
        protected NlqAuthorizer $nlqAuthorizer,
        protected WhitelistedQueryRegistry $queryRegistry,
        protected AnswerComposer $answerComposer
    ) {}

    /**
     * Handle a single conversational turn for the authenticated user.
     *
     * @param  list<array{role: string, content: string}>  $history
     * @return array<string, mixed>
     */
    public function chat(string $message, User $user, array $history = []): array
    {
        $cleaned = trim($message);
        $start = microtime(true);

        // Quick security pre-check for obvious destructive SQL prompt injections
        if (preg_match('/\b(drop|truncate|alter|grant|revoke)\s+(table|database|schema|user)\b|\bdelete\s+from\b|\bupdate\s+[a-z0-9_]+\s+set\b/i', $cleaned)) {
            return [
                'reply' => 'I can only run read-only analytical queries on IntelliShop business data. Write or destructive database operations are strictly blocked.',
                'mode' => 'blocked',
                'sql' => null,
                'tables_used' => [],
                'table' => ['columns' => [], 'rows' => [], 'count' => 0],
                'metadata' => [
                    'engine' => 'security_guard',
                    'execution_time_ms' => round((microtime(true) - $start) * 1000, 2),
                    'branch_scoped' => !$this->hasGlobalScope($user),
                ],
            ];
        }

        if (!$this->gemini->isConfigured()) {
            return $this->fallbackToWhitelistedNlq($cleaned, $user, $start);
        }

        $branchContext = $this->buildBranchContext($user);
        $dateContext = $this->buildDateContext();
        $historyText = $this->formatHistory($history);

        // Step 1: Ask Gemini to decide between a general-purpose reply OR a read-only SQL query
        $plan = $this->planQueryWithGemini($cleaned, $branchContext, $dateContext, $historyText);

        if ($plan === null) {
            $fallback = $this->fallbackToWhitelistedNlq($cleaned, $user, $start);
            if (($fallback['mode'] ?? '') !== 'fallback') {
                return $fallback;
            }

            $generalReply = $this->answerGeneralWithGemini($cleaned, $historyText);
            if ($generalReply !== null) {
                return [
                    'reply' => $generalReply,
                    'mode' => 'direct_chat',
                    'sql' => null,
                    'tables_used' => [],
                    'table' => ['columns' => [], 'rows' => [], 'count' => 0],
                    'metadata' => [
                        'engine' => 'gemini',
                        'execution_time_ms' => round((microtime(true) - $start) * 1000, 2),
                        'branch_scoped' => !$this->hasGlobalScope($user),
                    ],
                ];
            }

            return $fallback;
        }

        $mode = (string) ($plan['mode'] ?? 'direct_chat');

        if ($mode === 'direct_chat' || empty($plan['sql'])) {
            $directReply = trim((string) ($plan['direct_reply'] ?? ''));
            if ($directReply === '') {
                $directReply = $this->answerGeneralWithGemini($cleaned, $historyText)
                    ?? 'How can I help you today? You can ask me general questions or anything about your IntelliShop store data.';
            }

            return [
                'reply' => $directReply,
                'mode' => 'direct_chat',
                'sql' => null,
                'tables_used' => [],
                'table' => ['columns' => [], 'rows' => [], 'count' => 0],
                'metadata' => [
                    'engine' => 'gemini',
                    'execution_time_ms' => round((microtime(true) - $start) * 1000, 2),
                    'branch_scoped' => !$this->hasGlobalScope($user),
                ],
            ];
        }

        // Step 2: Execute SQL through the 5-layer security sandbox (with 1 self-heal retry on DB syntax error)
        $candidateSql = (string) $plan['sql'];
        $queryResult = null;
        $lastError = null;

        for ($attempt = 0; $attempt < 2; $attempt++) {
            try {
                $queryResult = $this->sqlExecutor->execute($candidateSql, $user);
                $lastError = null;
                break;
            } catch (InvalidArgumentException $securityErr) {
                return [
                    'reply' => 'I could not execute that query safely: ' . $securityErr->getMessage(),
                    'mode' => 'blocked',
                    'sql' => null,
                    'tables_used' => [],
                    'table' => ['columns' => [], 'rows' => [], 'count' => 0],
                    'metadata' => [
                        'engine' => 'security_guard',
                        'execution_time_ms' => round((microtime(true) - $start) * 1000, 2),
                        'branch_scoped' => !$this->hasGlobalScope($user),
                    ],
                ];
            } catch (\Throwable $dbErr) {
                $lastError = $dbErr->getMessage();
                Log::warning('Chatbot SQL execution error (attempt ' . ($attempt + 1) . '): ' . $lastError);
                if ($attempt === 0) {
                    $repaired = $this->repairSqlWithGemini($cleaned, $candidateSql, $lastError, $branchContext);
                    if ($repaired) {
                        $candidateSql = $repaired;
                        continue;
                    }
                }
                break;
            }
        }

        if ($queryResult === null) {
            return [
                'reply' => 'I ran into an issue querying the database for that question. Could you rephrase it slightly or specify the product, branch, or date range?',
                'mode' => 'error',
                'sql' => null,
                'tables_used' => [],
                'table' => ['columns' => [], 'rows' => [], 'count' => 0],
                'metadata' => [
                    'engine' => 'gemini',
                    'execution_time_ms' => round((microtime(true) - $start) * 1000, 2),
                    'branch_scoped' => !$this->hasGlobalScope($user),
                ],
            ];
        }

        // Step 3: Synthesize a grounded conversational answer from the exact returned rows
        $reply = $this->composeGroundedReply($cleaned, $queryResult, $historyText);

        return [
            'reply' => $reply,
            'mode' => 'sql_query',
            'sql' => $queryResult['sql'],
            'tables_used' => $queryResult['tables_used'],
            'table' => [
                'columns' => $queryResult['columns'],
                'rows' => $queryResult['rows'],
                'count' => $queryResult['count'],
            ],
            'metadata' => [
                'engine' => 'gemini',
                'execution_time_ms' => round((microtime(true) - $start) * 1000, 2),
                'sql_time_ms' => $queryResult['execution_time_ms'],
                'branch_scoped' => !$this->hasGlobalScope($user),
            ],
        ];
    }

    /**
     * Ask Gemini to generate either a direct reply or a single read-only MySQL SELECT query.
     *
     * @return array<string, mixed>|null
     */
    protected function planQueryWithGemini(
        string $message,
        string $branchContext,
        string $dateContext,
        string $historyText
    ): ?array {
        $schema = [
            'type' => 'object',
            'properties' => [
                'mode' => ['type' => 'string', 'enum' => ['sql_query', 'direct_chat']],
                'sql' => ['type' => 'string'],
                'direct_reply' => ['type' => 'string'],
            ],
            'required' => ['mode'],
        ];

        $systemInstruction = implode("\n", [
            'You are IntelliShop\'s AI Assistant powered by Gemini — a full general-purpose AI assistant that ALSO has live read-only access to the IntelliShop supermarket database (currency: BDT ৳).',
            'Your job in this step is to decide whether the user\'s message needs live IntelliShop database records OR should be answered directly as a general-purpose AI question.',
            'Rules:',
            '- Output mode="sql_query" with ONE valid read-only MySQL SELECT (or WITH ... SELECT) query whenever the user asks about IntelliShop\'s own store data (sales, revenue, products, stock, inventory, customers, suppliers, purchase orders, forecasts, anomalies, promotions, branches, etc.).',
            '- Output mode="direct_chat" for ANY other question: general knowledge, science, history, math, programming, writing, translation, retail/business strategy, brainstorming, greetings, or explanations that do not require querying the IntelliShop database.',
            '- When outputting mode="direct_chat", leave direct_reply empty (unless refusing a request for passwords/credentials/private auth data, in which case provide a brief polite refusal in direct_reply) so the full conversational responder can write a complete answer.',
            '- NEVER use INSERT, UPDATE, DELETE, DROP, ALTER, comments (-- or /*), or semicolons.',
            '- ONLY use tables and columns from the schema below. Always include LIMIT <= 50 (or <= 100 max).',
            '- For completed sales revenue, filter sales.status = \'completed\'.',
            $branchContext,
            $dateContext,
            '',
            'CURATED MYSQL SCHEMA:',
            $this->schemaDescription(),
        ]);

        $input = $historyText !== ''
            ? "Recent conversation:\n{$historyText}\n\nCurrent user question: {$message}"
            : "Current user question: {$message}";

        return $this->gemini->generateJson(
            systemInstruction: $systemInstruction,
            input: $input,
            schema: $schema,
            temperature: 0.0,
            maxOutputTokens: 512
        );
    }

    /**
     * Answer any general-purpose (non-database) question naturally using Gemini.
     */
    protected function answerGeneralWithGemini(string $message, string $historyText): ?string
    {
        $systemInstruction = implode("\n", [
            'You are IntelliShop AI Assistant, powered by Google Gemini.',
            'You are a helpful, knowledgeable, general-purpose AI assistant capable of answering any kind of question — including general knowledge, explanations, math, coding, writing, translation, brainstorming, and retail/business advice.',
            '- Give clear, accurate, well-structured answers using clean Markdown (short paragraphs, bold highlights, bullet/numbered lists where helpful).',
            '- When discussing Bangladesh or IntelliShop monetary examples, use Bangladeshi Taka (৳) unless the user specifies another currency.',
            '- If the user asks for private credentials, passwords, or destructive database operations, politely refuse.',
            '- Do not pretend to have queried live store numbers when you did not run a database query; if they need exact live store figures, let them know they can ask specifically for their store data.',
        ]);

        $input = $historyText !== ''
            ? "Recent conversation:\n{$historyText}\n\nUser: {$message}"
            : $message;

        $text = $this->gemini->generateText(
            systemInstruction: $systemInstruction,
            input: $input,
            temperature: 0.6,
            maxOutputTokens: 1536
        );

        return $text !== null && trim($text) !== '' ? trim($text) : null;
    }

    protected function repairSqlWithGemini(string $question, string $failedSql, string $error, string $branchContext): ?string
    {
        $schema = [
            'type' => 'object',
            'properties' => [
                'sql' => ['type' => 'string'],
            ],
            'required' => ['sql'],
        ];

        $res = $this->gemini->generateJson(
            systemInstruction: "Fix this read-only MySQL SELECT query for IntelliShop using ONLY the provided schema. {$branchContext}\n\nSCHEMA:\n" . $this->schemaDescription(),
            input: "User question: {$question}\nFailed SQL: {$failedSql}\nMySQL error: {$error}",
            schema: $schema,
            temperature: 0.0,
            maxOutputTokens: 400
        );

        return is_array($res) && !empty($res['sql']) ? trim((string) $res['sql']) : null;
    }

    /**
     * @param  array{sql: string, tables_used: list<string>, columns: list<string>, rows: list<array<string, mixed>>, count: int}  $queryResult
     */
    protected function composeGroundedReply(string $question, array $queryResult, string $historyText): string
    {
        $previewRows = array_slice($queryResult['rows'], 0, 25);

        $payload = json_encode([
            'question' => $question,
            'row_count' => $queryResult['count'],
            'tables_used' => $queryResult['tables_used'],
            'rows' => $previewRows,
            'currency' => 'BDT (৳)',
        ], JSON_UNESCAPED_UNICODE);

        $systemInstruction = implode("\n", [
            'You are IntelliShop\'s helpful retail AI assistant.',
            'Answer the user\'s question clearly and concisely using ONLY the verified database rows in the JSON input.',
            '- Format money in Bangladeshi Taka (৳) with commas and 2 decimals where appropriate.',
            '- If the user asks for a summary, provide crisp highlights / short bullet points.',
            '- If the user asks for a specific value or lookup, give the direct answer immediately.',
            '- If row_count is 0, clearly state that no matching records were found in the database.',
            '- Never invent numbers or facts not present in the rows. Do not dump raw SQL in your reply.',
        ]);

        $input = $historyText !== ''
            ? "Recent conversation:\n{$historyText}\n\nVerified database result:\n{$payload}"
            : "Verified database result:\n{$payload}";

        $text = $this->gemini->generateText(
            systemInstruction: $systemInstruction,
            input: $input,
            temperature: 0.2,
            maxOutputTokens: 1024
        );

        if ($text !== null && trim($text) !== '') {
            return trim($text);
        }

        return $queryResult['count'] > 0
            ? "Found {$queryResult['count']} matching record(s) from " . implode(', ', $queryResult['tables_used']) . '. See the table below for full details.'
            : 'No matching records were found in the database for your question.';
    }

    /**
     * Graceful fallback to the existing whitelisted NLQ pipeline when Gemini is unconfigured.
     *
     * @return array<string, mixed>
     */
    protected function fallbackToWhitelistedNlq(string $message, User $user, float $start): array
    {
        $resolved = $this->nlqIntentService->resolve($message);
        $intent = (string) ($resolved['intent'] ?? 'unknown');
        $slots = is_array($resolved['slots'] ?? null) ? $resolved['slots'] : [];

        if ($intent === 'unknown' || empty($resolved['is_safe'])) {
            return [
                'reply' => (string) ($resolved['fallback_message'] ?? NlqIntentService::SAFE_FALLBACK_MESSAGE),
                'mode' => 'fallback',
                'sql' => null,
                'tables_used' => [],
                'table' => ['columns' => [], 'rows' => [], 'count' => 0],
                'metadata' => [
                    'engine' => 'deterministic',
                    'execution_time_ms' => round((microtime(true) - $start) * 1000, 2),
                    'branch_scoped' => !$this->hasGlobalScope($user),
                ],
            ];
        }

        try {
            $scopedSlots = $this->nlqAuthorizer->authorizeAndScope($user, $intent, $slots);
            $queryResult = $this->queryRegistry->execute($intent, $scopedSlots);
            $composed = $this->answerComposer->compose($intent, $scopedSlots, $queryResult, $message, (float) ($resolved['confidence'] ?? 0.8), 'deterministic');

            return [
                'reply' => (string) $composed['narrative_answer'],
                'mode' => 'whitelisted_fallback',
                'sql' => null,
                'tables_used' => array_map('trim', explode(',', (string) ($composed['sources']['primary_source_tables'] ?? ''))),
                'table' => $composed['table'],
                'metadata' => [
                    'engine' => 'deterministic',
                    'execution_time_ms' => round((microtime(true) - $start) * 1000, 2),
                    'branch_scoped' => !$this->hasGlobalScope($user),
                ],
            ];
        } catch (\Throwable $e) {
            return [
                'reply' => $e->getMessage(),
                'mode' => 'blocked',
                'sql' => null,
                'tables_used' => [],
                'table' => ['columns' => [], 'rows' => [], 'count' => 0],
                'metadata' => [
                    'engine' => 'deterministic',
                    'execution_time_ms' => round((microtime(true) - $start) * 1000, 2),
                    'branch_scoped' => !$this->hasGlobalScope($user),
                ],
            ];
        }
    }

    protected function hasGlobalScope(User $user): bool
    {
        return $user->isSuperAdmin() || $user->hasRole(['system-analyst', 'purchase-manager']);
    }

    protected function buildBranchContext(User $user): string
    {
        if ($this->hasGlobalScope($user)) {
            return 'Access scope: Global across all branches.';
        }
        $bid = (int) ($user->branch_id ?? 0);
        return "Access scope: STRICTLY scoped to branch_id = {$bid}. Every query touching branch-scoped tables MUST include `branch_id = {$bid}` in the WHERE clause.";
    }

    protected function buildDateContext(): string
    {
        $today = now()->toDateString();
        try {
            $maxSale = DB::table('sales')->max('sale_date');
            $minSale = DB::table('sales')->min('sale_date');
            if ($maxSale) {
                return "Today's system date: {$today}. Database sales cover " . substr((string) $minSale, 0, 10) . ' to ' . substr((string) $maxSale, 0, 10) . ' (if the user asks about "recent" or "latest" sales without specifying dates, use dates relative to the latest available sale_date).';
            }
        } catch (\Throwable) {
            // Ignore if DB unavailable during unit tests
        }

        return "Today's system date: {$today}.";
    }

    /**
     * @param  list<array{role: string, content: string}>  $history
     */
    protected function formatHistory(array $history): string
    {
        $recent = array_slice($history, -6);
        $lines = [];
        foreach ($recent as $turn) {
            $role = ($turn['role'] ?? 'user') === 'assistant' ? 'Assistant' : 'User';
            $content = trim((string) ($turn['content'] ?? ''));
            if ($content !== '') {
                $lines[] = "{$role}: " . mb_substr($content, 0, 300);
            }
        }
        return implode("\n", $lines);
    }

    protected function schemaDescription(): string
    {
        return <<<'SCHEMA'
- branches(id, name, address, phone, manager_id, status)
- categories(id, name, parent_category_id, description)
- brands(id, name, description)
- units(id, name, abbreviation)
- products(id, name, sku, barcode, category_id, brand_id, unit_id, unit_size, shelf_life_days, cost_price, selling_price, min_stock_level, reorder_point, reorder_quantity, is_expiry_tracked, status)
- suppliers(id, name, contact_person, phone, email, address, rating, status)
- product_suppliers(id, product_id, supplier_id, supply_price, lead_time_days, min_order_qty, quality_score, is_preferred, order_multiple, fulfillment_rate)
- customers(id, name, email, phone, address, loyalty_points, segment)
- inventory(id, product_id, branch_id, quantity_available, quantity_reserved, max_capacity, last_updated)
- inventory_batches(id, product_id, branch_id, batch_no, expiry_date, quantity_received, quantity_remaining, unit_cost, received_at, status)
- inventory_transactions(id, product_id, branch_id, transaction_type, quantity, quantity_before, quantity_after, reason, notes, created_at)
- stock_transfers(id, product_id, from_branch_id, to_branch_id, quantity, status, created_at)
- sales(id, invoice_no, branch_id, customer_id, cashier_id, sale_date, subtotal, discount_amount, tax_amount, total_amount, payment_method, status)
- sale_items(id, sale_id, product_id, quantity, unit_price, discount, subtotal)
- purchase_orders(id, supplier_id, branch_id, order_date, expected_date, status, total_amount, is_auto_generated)
- purchase_order_items(id, purchase_order_id, product_id, quantity, unit_price, subtotal)
- discounts(id, name, type, value, product_id, category_id, starts_at, ends_at, status)
- product_promotions(id, product_id, customer_id, promotion_type, message, sent_at, status, opened)
- demand_forecasts(id, product_id, branch_id, forecast_date, predicted_demand, model_used, confidence_score, generated_at)
- model_runs(id, product_id, branch_id, model_used, trained_at, sse, rse, r_squared, beats_baseline, selected)
- stock_predictions(id, product_id, branch_id, predicted_stockout_date, current_stock, predicted_demand, recommended_reorder_qty, risk_level, safety_stock, reorder_point, lead_time_days)
- sales_anomalies(id, product_id, branch_id, detected_date, expected_value, actual_value, deviation_score, status, notes)
- market_basket_rules(id, antecedent_product_id, consequent_product_id, support, confidence, lift)
- ai_recommendations(id, type, related_entity_type, related_entity_id, recommendation_text, priority, priority_score, status, generated_at)
- cycle_counts(id, product_id, branch_id, trigger_source, baseline_mean, z_score, system_quantity, physical_quantity, variance, status, variance_reason)
- markdown_recommendations(id, batch_id, product_id, branch_id, days_remaining, available_qty, projected_sales, surplus_qty, suggested_markdown_pct, status)
SCHEMA;
    }
}
