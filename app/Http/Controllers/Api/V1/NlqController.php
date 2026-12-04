<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Nlq\NlqQueryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * NlqController (Sub-Features #60, #61, #62, #63)
 */
class NlqController extends Controller
{
    public function __construct(
        protected NlqQueryService $nlqQueryService
    ) {}
    public function chat(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'message' => ['required', 'string', 'max:1000'],
            'history' => ['nullable', 'array', 'max:12'],
            'history.*.role' => ['required_with:history', 'string', 'in:user,assistant'],
            'history.*.content' => ['required_with:history', 'string', 'max:1000'],
        ]);

        return response()->json($this->nlqQueryService->chat(
            (string) $validated['message'],
            $request->user(),
            $validated['history'] ?? [],
            $request->ip()
        ));
    }
    public function ask(Request $request): JsonResponse
    {
        $rawQuery = $request->input('query', $request->input('question'));

        if (!is_string($rawQuery) || trim($rawQuery) === '') {
            return response()->json([
                'message' => 'The query field is required.',
                'errors' => [
                    'query' => ['Please enter a natural-language business question.'],
                ],
            ], 422);
        }

        $referenceDate = $request->input('reference_date');
        $result = $this->nlqQueryService->ask(
            $rawQuery,
            $request->user(),
            is_string($referenceDate) ? $referenceDate : null,
            $request->ip()
        );

        return response()->json($result['payload'], $result['status']);
    }
    public function resolve(Request $request): JsonResponse
    {
        $rawQuery = $request->input('query', $request->input('question'));

        if (!is_string($rawQuery) || trim($rawQuery) === '') {
            return response()->json([
                'message' => 'The query field is required.',
                'errors' => [
                    'query' => ['Please enter a natural-language business question.'],
                ],
            ], 422);
        }

        $referenceDate = $request->input('reference_date');
        $resolved = $this->nlqQueryService->resolve(
            $rawQuery,
            $request->user(),
            is_string($referenceDate) ? $referenceDate : null,
            $request->ip()
        );

        return response()->json(array_merge([
            'data' => $resolved,
        ], $resolved));
    }
}
