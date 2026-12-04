<?php

namespace App\Services\Nlq;

use App\Models\User;
use App\Services\Ai\DatabaseChatbotService;
use App\Services\AuditLogger;
use App\Services\NlqIntentService;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * Shared orchestration service for Natural-Language Business Queries (#60, #61, #62, #63).
 * Used identically by both Web\NlqController and Api\V1\NlqController.
 */
class NlqQueryService
{
    public function __construct(
        protected NlqIntentService $nlqIntentService,
        protected NlqAuthorizer $nlqAuthorizer,
        protected WhitelistedQueryRegistry $queryRegistry,
        protected AnswerComposer $answerComposer,
        protected ?DatabaseChatbotService $chatbotService = null
    ) {
        $this->chatbotService = $chatbotService ?? app(DatabaseChatbotService::class);
    }

    /**
     * Multi-turn AI Database Chatbot powered by Gemini + 5-layer read-only SQL sandbox.
     *
     * @param  array<int, array{role: string, content: string}>  $history
     * @return array<string, mixed>
     */
    public function chat(string $message, ?User $user, array $history = [], ?string $ip = null): array
    {
        $result = $this->chatbotService->chat(
            message: $message,
            user: $user,
            history: $history
        );

        AuditLogger::log(
            $user?->id,
            'nlq.chat',
            'nlq_queries',
            null,
            [
                'message' => mb_substr($message, 0, 250),
                'mode' => $result['mode'] ?? 'unknown',
                'engine' => $result['metadata']['engine'] ?? 'unknown',
                'tables_used' => $result['tables_used'] ?? [],
                'row_count' => $result['table']['count'] ?? 0,
            ],
            $ip
        );

        return $result;
    }

    /**
     * End-to-end NLQ pipeline: resolve -> authorize & scope -> execute query -> compose answer + audit log.
     *
     * @return array{status: int, payload: array<string, mixed>}
     */
    public function ask(string $rawQuery, ?User $user, ?string $referenceDate = null, ?string $ip = null): array
    {
        $resolved = $this->nlqIntentService->resolve($rawQuery, $referenceDate);
        $intent = $resolved['intent'] ?? 'unknown';
        $slots = $resolved['slots'] ?? [];
        $confidence = (float) ($resolved['confidence'] ?? 0.0);

        if ($intent === 'unknown' || empty($resolved['is_safe'])) {
            AuditLogger::log(
                $user?->id,
                'nlq.unknown',
                'nlq_queries',
                null,
                [
                    'query' => $rawQuery,
                    'intent' => 'unknown',
                    'message' => $resolved['fallback_message'] ?? NlqIntentService::SAFE_FALLBACK_MESSAGE,
                ],
                $ip
            );

            return [
                'status' => 200,
                'payload' => [
                    'query' => $rawQuery,
                    'intent' => 'unknown',
                    'confidence' => 0.0,
                    'narrative_answer' => $resolved['fallback_message'] ?? NlqIntentService::SAFE_FALLBACK_MESSAGE,
                    'table' => [
                        'columns' => [],
                        'rows' => [],
                        'count' => 0,
                    ],
                    'sources' => [
                        'primary_source_tables' => 'none',
                        'filter_constraints' => 'none',
                        'query_intent' => 'unknown',
                        'rows_matched' => 0,
                        'query_latency_ms' => 0.0,
                        'audit_verified' => true,
                    ],
                    'metadata' => [
                        'execution_time_ms' => 0.0,
                        'generated_at' => now()->toIso8601String(),
                    ],
                ],
            ];
        }

        try {
            $scopedSlots = $this->nlqAuthorizer->authorizeAndScope($user, $intent, $slots);
        } catch (AuthorizationException $e) {
            AuditLogger::log(
                $user?->id,
                'nlq.forbidden',
                'nlq_queries',
                null,
                [
                    'query' => $rawQuery,
                    'intent' => $intent,
                    'error' => $e->getMessage(),
                ],
                $ip
            );

            return [
                'status' => 403,
                'payload' => [
                    'message' => $e->getMessage(),
                ],
            ];
        }

        $queryResult = $this->queryRegistry->execute($intent, $scopedSlots);
        $resolver = (string) ($resolved['resolver'] ?? 'deterministic');
        $composed = $this->answerComposer->compose($intent, $scopedSlots, $queryResult, $rawQuery, $confidence, $resolver);

        AuditLogger::log(
            $user?->id,
            'nlq.ask',
            'nlq_queries',
            null,
            [
                'query' => $rawQuery,
                'intent' => $intent,
                'resolver' => $resolver,
                'slots' => $scopedSlots,
                'row_count' => $queryResult['count'],
                'execution_time_ms' => $queryResult['execution_time_ms'],
            ],
            $ip
        );

        return [
            'status' => 200,
            'payload' => $composed,
        ];
    }

    /**
     * Resolve a natural-language question into intent & slots and log the audit entry.
     *
     * @return array<string, mixed>
     */
    public function resolve(string $rawQuery, ?User $user, ?string $referenceDate = null, ?string $ip = null): array
    {
        $resolved = $this->nlqIntentService->resolve($rawQuery, $referenceDate);

        AuditLogger::log(
            $user?->id,
            'nlq.resolve',
            'nlq',
            null,
            [
                'query' => $resolved['query'],
                'intent' => $resolved['intent'],
                'confidence' => $resolved['confidence'],
                'slots' => $resolved['slots'],
            ],
            $ip
        );

        return $resolved;
    }
}
