<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ProfileUpdateRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;
use OpenApi\Attributes as OA;

class ProfileController extends Controller
{
    #[OA\Get(
        path: "/api/profile",
        summary: "Get own profile / Eigenes Profil abrufen",
        security: [["sanctum" => []]],
        tags: ["Profile"],
        responses: [
            new OA\Response(
                response: 200,
                description: "User profile data / Benutzerprofildaten",
                content: new OA\JsonContent(ref: "#/components/schemas/User")
            )
        ]
    )]
    public function show(Request $request)
    {
        return new UserResource($request->user());
    }

    #[OA\Post(
        path: "/api/v1/profile",
        description: "Note: Use POST with _method=PUT or just POST for multipart/form-data (image upload) because of PHP's PUT limitations. / Hinweis: Nutze POST mit _method=PUT oder einfach POST für multipart/form-data (Bildupload) aufgrund von PHP-Einschränkungen bei PUT.",
        summary: "Update profile (Supports image upload) / Profil aktualisieren (Unterstützt Bildupload)",
        security: [["sanctum" => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\MediaType(
                mediaType: "multipart/form-data",
                schema: new OA\Schema(
                    properties: [
                        new OA\Property(property: "_method", description: "Method spoofing for PUT", type: "string", example: "PUT"),
                        new OA\Property(property: "username", type: "string", example: "hero123"),
                        new OA\Property(property: "real_name", type: "string", example: "John Doe"),
                        new OA\Property(property: "bio", type: "string", example: "I love quests!"),
                        new OA\Property(property: "avatar", description: "Avatar image file / Profilbild Datei", type: "string", format: "binary")
                    ]
                )
            )
        ),
        tags: ["Profile"],
        responses: [
            new OA\Response(
                response: 200,
                description: "Updated profile / Aktualisiertes Profil",
                content: new OA\JsonContent(ref: "#/components/schemas/User")
            )
        ]
    )]
    #[OA\Put(
        path: "/api/v1/profile",
        description: "For simple updates without file uploads. For file uploads, use the POST endpoint. / Für einfache Updates ohne Datei-Uploads. Für Datei-Uploads bitte den POST-Endpunkt nutzen.",
        summary: "Update profile / Profil aktualisieren",
        security: [["sanctum" => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: "username", type: "string", example: "hero123"),
                    new OA\Property(property: "real_name", type: "string", example: "John Doe"),
                    new OA\Property(property: "bio", type: "string", example: "I love quests!")
                ]
            )
        ),
        tags: ["Profile"],
        responses: [
            new OA\Response(
                response: 200,
                description: "Updated profile / Aktualisiertes Profil",
                content: new OA\JsonContent(ref: "#/components/schemas/User")
            )
        ]
    )]
    public function update(ProfileUpdateRequest $request)
    {
        $user = $request->user();
        $data = $request->validated();

        if ($request->hasFile('avatar')) {
            // Altes Bild löschen, falls vorhanden
            if ($user->avatar_url) {
                $urlPath = parse_url($user->avatar_url, PHP_URL_PATH) ?? $user->avatar_url;
                $relativePath = ltrim(str_replace('/storage', '', $urlPath), '/');
                Storage::disk('public')->delete($relativePath);
            }

            $manager = new ImageManager(new Driver());
            $encoded = $manager
                ->read($request->file('avatar')->getPathname())
                ->cover(512, 512)
                ->toJpeg(80);

            $filename = 'avatars/' . Str::uuid() . '.jpg';
            Storage::disk('public')->put($filename, (string) $encoded);
            $data['avatar_url'] = Storage::disk('public')->url($filename);
        } elseif ($request->exists('avatar') && is_null($request->avatar)) {
            // Bild entfernen, wenn explizit null gesendet wurde
            if ($user->avatar_url) {
                $urlPath = parse_url($user->avatar_url, PHP_URL_PATH) ?? $user->avatar_url;
                $relativePath = ltrim(str_replace('/storage', '', $urlPath), '/');
                Storage::disk('public')->delete($relativePath);
                $data['avatar_url'] = null;
            }
        }

        $user->update($data);

        return new UserResource($user);
    }

    #[OA\Get(
        path: "/api/profile/check-username",
        summary: "Check username availability / Verfügbarkeit des Benutzernamens prüfen",
        security: [["sanctum" => []]],
        tags: ["Profile"],
        parameters: [
            new OA\Parameter(
                name: "username",
                in: "query",
                required: true,
                schema: new OA\Schema(type: "string")
            )
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: "Availability status / Verfügbarkeitsstatus",
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: "available", type: "boolean")
                    ]
                )
            )
        ]
    )]
    public function checkUsername(Request $request)
    {
        $request->validate(['username' => 'required|string']);

        $exists = User::where('username', $request->username)
            ->where('id', '!=', $request->user()?->id)
            ->exists();

        return response()->json([
            'available' => !$exists
        ]);
    }
}
