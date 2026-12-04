<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Services\AuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthController extends Controller
{
    public function __construct(
        protected AuthService $authService
    ) {}

    /**
     * Authenticate user and issue a stateless Sanctum Bearer token.
     * Endpoint: POST /api/intellishop/auth/login
     */
    public function login(LoginRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $result = $this->authService->login(
            $validated['email'],
            $validated['password'],
            (bool) ($validated['remember'] ?? false),
            $request
        );

        $deviceName = (string) ($request->input('device_name') ?: $request->userAgent() ?: 'api-client');
        $token = $this->authService->issueApiToken($result['user'], $deviceName);

        return response()->json([
            'data' => [
                'token' => $token,
                'token_type' => 'Bearer',
                'user' => new UserResource($result['user']),
                'role' => $result['role'],
                'permissions' => $result['permissions'],
                'redirect' => $result['redirect'],
            ],
        ], Response::HTTP_OK);
    }

    /**
     * Terminate current authenticated session and/or revoke active Sanctum Bearer token.
     * Endpoint: POST /api/intellishop/auth/logout
     */
    public function logout(Request $request): JsonResponse
    {
        $this->authService->logout($request);

        return response()->json([
            'data' => [
                'message' => 'Successfully logged out.',
            ],
        ], Response::HTTP_OK);
    }

    /**
     * Get profile of currently authenticated user.
     * Endpoint: GET /api/intellishop/auth/me
     */
    public function me(Request $request): JsonResponse
    {
        $user = $request->user();

        if (!$user) {
            return response()->json([
                'error' => [
                    'code' => 'UNAUTHENTICATED',
                    'message' => 'Unauthenticated.',
                ],
            ], Response::HTTP_UNAUTHORIZED);
        }

        $user->loadMissing('role');

        return response()->json([
            'data' => [
                'user' => new UserResource($user),
                'role' => $user->role?->name,
                'permissions' => $user->getPermissions(),
                'branch_id' => $user->branch_id,
            ],
        ], Response::HTTP_OK);
    }

    /**
     * Register a new user account and issue a Sanctum Bearer token.
     * Endpoint: POST /api/intellishop/auth/register
     */
    public function register(RegisterRequest $request): JsonResponse
    {
        $actor = $request->user('sanctum');
        $data = $request->validated();

        // Prevent privilege escalation on public self-registration:
        // only an authenticated Administrator may assign role_id or branch_id.
        if (!$actor || !$actor->isAdmin()) {
            unset($data['role_id'], $data['branch_id'], $data['status']);
        }

        $user = $this->authService->register(
            $data,
            $actor?->id
        );

        $deviceName = (string) ($request->input('device_name') ?: 'api-client');
        $token = $this->authService->issueApiToken($user, $deviceName);

        return response()->json([
            'data' => [
                'token' => $token,
                'token_type' => 'Bearer',
                'user' => new UserResource($user),
                'role' => $user->role?->name,
                'permissions' => $user->getPermissions(),
            ],
        ], Response::HTTP_CREATED);
    }

    /**
     * List active Sanctum personal access tokens for the authenticated user.
     * Endpoint: GET /api/intellishop/auth/tokens
     */
    public function tokens(Request $request): JsonResponse
    {
        $tokens = $request->user()->tokens()
            ->latest('id')
            ->get(['id', 'name', 'abilities', 'last_used_at', 'expires_at', 'created_at']);

        return response()->json([
            'data' => $tokens,
        ], Response::HTTP_OK);
    }

    /**
     * Revoke a specific Sanctum personal access token belonging to the authenticated user.
     * Endpoint: DELETE /api/intellishop/auth/tokens/{tokenId}
     */
    public function revokeToken(Request $request, int $tokenId): JsonResponse
    {
        $deleted = $request->user()->tokens()->whereKey($tokenId)->delete();

        if ($deleted === 0) {
            return response()->json([
                'error' => [
                    'code' => 'NOT_FOUND',
                    'message' => 'Token not found.',
                ],
            ], Response::HTTP_NOT_FOUND);
        }

        return response()->json([
            'data' => [
                'message' => 'Token revoked successfully.',
                'id' => $tokenId,
            ],
        ], Response::HTTP_OK);
    }
}
