<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateSettingsRequest;
use App\Services\DatabaseSettingsService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class SettingsController extends Controller
{
    public function __construct(
        private readonly DatabaseSettingsService $settings
    ) {}

    public function index(): JsonResponse
    {
        return response()->json(['data' => $this->settings->presentAll()]);
    }

    public function update(UpdateSettingsRequest $request): JsonResponse
    {
        $data = $this->settings->updateBatch($request->validated('settings'));

        return response()->json(['data' => $data], Response::HTTP_OK);
    }
}
