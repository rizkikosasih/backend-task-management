<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Helpers\ApiResponse;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && !$user->is_active) {
            /** @var mixed $token */
            $token = $user->currentAccessToken();
            if ($token instanceof PersonalAccessToken) {
                $token->delete();
            }

            return ApiResponse::error(
                'Akun Anda telah dinonaktifkan. Hubungi administrator.',
                ['account' => ['Akun berstatus nonaktif.']],
                403,
            );
        }

        return $next($request);
    }
}
