<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FcmToken;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

class FcmTokenController extends Controller
{
    #[OA\Post(
        path: "/api/v1/fcm-token",
        summary: "Register or update FCM token",
        security: [["sanctum" => []]],
        tags: ["Notifications"],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ["token"],
                properties: [
                    new OA\Property(property: "token", type: "string", example: "fcm_token_string"),
                    new OA\Property(property: "device_name", type: "string", example: "Pixel 8", nullable: true),
                    new OA\Property(property: "app_version_code", type: "integer", example: 1400056, nullable: true),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: "Token registered successfully"),
            new OA\Response(response: 401, description: "Unauthenticated")
        ]
    )]
    public function store(Request $request)
    {
        $request->validate([
            'token' => 'required|string',
            'device_name' => 'nullable|string',
            'app_version_code' => 'nullable|integer|min:1',
        ]);

        $user = $request->user();

        // Remove stale tokens for the same device before inserting the new one
        if ($request->device_name) {
            FcmToken::where('user_id', $user->id)
                ->where('device_name', $request->device_name)
                ->where('token', '!=', $request->token)
                ->delete();
        }

        FcmToken::updateOrCreate(
            ['token' => $request->token],
            [
                'user_id' => $user->id,
                'device_name' => $request->device_name,
                'app_version_code' => $request->app_version_code,
                'last_used_at' => now(),
            ]
        );

        return response()->json(['message' => 'Token registered successfully']);
    }
}
