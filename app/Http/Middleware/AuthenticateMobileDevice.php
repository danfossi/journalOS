<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\MobileDevice;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

final class AuthenticateMobileDevice
{
    /**
     * Verify that the incoming request carries a valid, non-revoked, device-scoped Sanctum token.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user('sanctum');
        if ($user === null) {
            return $this->errorResponse('UNAUTHENTICATED', 'Valid Bearer device token is required.', 401);
        }

        $accessToken = $user->currentAccessToken();
        if (!$accessToken instanceof PersonalAccessToken || !$accessToken->can('mobile-agent')) {
            return $this->errorResponse('INVALID_TOKEN_SCOPE', 'Token does not carry mobile-agent device authorization.', 403);
        }

        $device = MobileDevice::query()
            ->where('user_id', $user->id)
            ->where('personal_access_token_id', $accessToken->id)
            ->with('journal')
            ->first();

        if ($device === null) {
            return $this->errorResponse('DEVICE_NOT_FOUND', 'No registered mobile device is bound to this credential.', 401);
        }

        if ($device->isRevoked()) {
            return $this->errorResponse('DEVICE_REVOKED', 'This mobile device has been revoked by the journal owner.', 403);
        }

        if ($device->journal === null || $device->journal->user_id !== $user->id) {
            return $this->errorResponse('JOURNAL_ACCESS_DENIED', 'Target journal is unavailable or unauthorized.', 403);
        }

        MobileDevice::query()
            ->whereKey($device->id)
            ->update(['last_activity_at' => now()]);
        $device->last_activity_at = now();

        $request->setUserResolver(static fn() => $user);
        $request->attributes->set('mobile_device', $device);
        $request->attributes->set('journal', $device->journal);

        return $next($request);
    }

    private function errorResponse(string $code, string $message, int $status): JsonResponse
    {
        return response()->json([
            'error' => [
                'code' => $code,
                'message' => $message,
            ],
        ], $status);
    }
}
