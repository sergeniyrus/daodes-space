<?php

namespace App\Http\Controllers\Api\Messenger\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\DevicePairingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DevicePairingController extends Controller
{
    public function __construct(private readonly DevicePairingService $service)
    {
    }

    public function create(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'device_id' => ['required', 'uuid'],
            'device_public_key' => ['required', 'string', 'regex:/^[A-Za-z0-9+\/=]+$/', 'max:128'],
        ]);

        /** @var User $user */
        $user = $request->user();

        return response()->json($this->service->create($user, $validated));
    }

    public function join(Request $request, string $challenge): JsonResponse
    {
        $validated = $request->validate([
            'join_capability' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{43}$/'],
            'device_id' => ['required', 'uuid'],
            'device_name' => ['required', 'string', 'max:120', 'regex:/^[^\r\n\x00-\x1F]+$/u'],
            'device_public_key' => ['required', 'string', 'regex:/^[A-Za-z0-9+\/=]+$/', 'max:128'],
            'client_nonce' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{22}$/'],
        ]);

        return response()->json($this->service->join($challenge, $validated));
    }

    public function status(Request $request, string $challenge): JsonResponse
    {
        $capability = (string) $request->header('X-Device-Pairing-Capability', '');

        return response()->json($this->service->status($challenge, $capability));
    }

    public function details(Request $request, string $challenge): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json($this->service->details($user, $challenge));
    }

    public function approve(Request $request, string $challenge): JsonResponse
    {
        $validated = $request->validate([
            'transcript_hash' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/'],
        ]);

        /** @var User $user */
        $user = $request->user();

        return response()->json($this->service->approve($user, $challenge, $validated['transcript_hash']));
    }

    public function seedChallenge(Request $request, string $challenge): JsonResponse
    {
        $capability = (string) $request->header('X-Device-Pairing-Capability', '');

        return response()->json($this->service->seedChallenge($challenge, $capability));
    }

    public function complete(Request $request, string $challenge): JsonResponse
    {
        $validated = $request->validate([
            'join_capability' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{43}$/'],
            'challenge_response' => ['required', 'string', 'regex:/^[A-Za-z0-9+\/=]+$/', 'max:128'],
            'device_challenge_response' => ['required', 'string', 'regex:/^[A-Za-z0-9+\/=]+$/', 'max:128'],
            'account_public_key' => ['required', 'string', 'regex:/^[A-Za-z0-9+\/=]+$/', 'max:128'],
            'device_public_key' => ['required', 'string', 'regex:/^[A-Za-z0-9+\/=]+$/', 'max:128'],
            'encrypted_private_key' => ['required', 'string', 'regex:/^[A-Za-z0-9+\/=]+$/', 'max:512'],
            'nonce' => ['required', 'string', 'regex:/^[A-Za-z0-9+\/=]+$/', 'max:128'],
        ]);

        return response()->json($this->service->complete($challenge, $validated), 201);
    }
}
