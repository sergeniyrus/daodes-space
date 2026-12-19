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
        $scheme = (string) (env('VITE_REVERB_SCHEME') ?: 'https');
        $host = (string) (env('VITE_REVERB_HOST') ?: parse_url((string) config('app.url'), PHP_URL_HOST));
        $port = (int) (env('VITE_REVERB_PORT') ?: ($scheme === 'https' ? 443 : 80));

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
