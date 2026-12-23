<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

class EnsureMessengerApiAbility
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401, 'Primary account access token required.');

        $accessToken = $user->currentAccessToken();
        abort_unless($accessToken instanceof PersonalAccessToken, 401, 'Messenger bearer token required.');
        abort_unless($accessToken->can('messenger:access'), 403, 'Messenger token ability required.');

        return $next($request);
    }
}
