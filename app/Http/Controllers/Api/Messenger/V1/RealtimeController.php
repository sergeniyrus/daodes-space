<?php

namespace App\Http\Controllers\Api\Messenger\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;

class RealtimeController extends Controller
{
    public function config(): JsonResponse
    {
        $public = (array) config('broadcasting.connections.reverb.public', []);
        $scheme = (string) (($public['scheme'] ?? null) ?: 'https');
        $host = (string) (($public['host'] ?? null) ?: parse_url((string) config('app.url'), PHP_URL_HOST));
        $port = (int) (($public['port'] ?? null) ?: ($scheme === 'https' ? 443 : 80));

        return response()->json([
            'key' => config('broadcasting.connections.reverb.key'),
            'host' => $host,
            'port' => $port,
            'scheme' => $scheme,
            'auth_endpoint' => url('/api/messenger/v1/broadcasting/auth'),
        ]);
    }

    public function auth(Request $request)
    {
        return Broadcast::auth($request);
    }
}
