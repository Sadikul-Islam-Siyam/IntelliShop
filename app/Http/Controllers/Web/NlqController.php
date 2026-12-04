<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\Nlq\NlqQueryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class NlqController extends Controller
{
    public function __construct(
        protected NlqQueryService $nlqQueryService
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $query = trim((string) $request->input('query', $request->input('question', '')));
        $answer = null;
        $error = null;

        if ($query !== '') {
            try {
                $referenceDate = $request->input('reference_date');
                $result = $this->nlqQueryService->ask(
                    $query,
                    $user,
                    is_string($referenceDate) ? $referenceDate : null,
                    $request->ip()
                );

                if ($result['status'] >= 400) {
                    $error = $result['payload']['message'] ?? 'Unable to process natural-language question.';
                } else {
                    $answer = $result['payload'];
                }
            } catch (\Throwable $e) {
                $error = $e->getMessage();
            }
        }

        return view('nlq.index', [
            'user' => $user,
            'query' => $query,
            'answer' => $answer,
            'error' => $error,
        ]);
    }

    public function ask(Request $request): View
    {
        return $this->index($request);
    }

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
}
