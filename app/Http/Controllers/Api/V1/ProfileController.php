<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Services\ProfileService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ProfileController extends Controller
{
    public function __construct(
        protected ProfileService $profileService
    ) {}
    public function show(Request $request): JsonResponse
    {
        $profile = $this->profileService->getProfile($request->user());

        return response()->json([
            'data' => [
                'user' => new UserResource($profile['user']),
                'branch' => $profile['branch'] ? [
                    'id' => $profile['branch']->id,
                    'name' => $profile['branch']->name,
                    'address' => $profile['branch']->address,
                ] : null,
                'permissions' => $profile['permissions'],
            ],
        ], Response::HTTP_OK);
    }
    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:20'],
        ]);

        $updated = $this->profileService->updateProfile(
            $request->user(),
            $validated,
            $request->ip()
        );

        return response()->json([
            'message' => 'Profile updated successfully.',
            'data' => new UserResource($updated),
        ], Response::HTTP_OK);
    }
    public function updatePassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $this->profileService->updatePassword(
            $request->user(),
            (string) $validated['current_password'],
            (string) $validated['password'],
            $request->ip()
        );

        return response()->json([
            'data' => [
                'message' => 'Password changed successfully.',
            ],
        ], Response::HTTP_OK);
    }
}
