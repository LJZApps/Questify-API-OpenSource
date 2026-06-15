<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\FeatureRolloutConfig;
use App\Support\FeatureScopeResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Pennant\Feature;
use OpenApi\Attributes as OA;

class FeatureSettingsController extends Controller
{
    #[OA\Get(
        path: '/api/v1/feature-settings',
        summary: 'Get public feature settings',
        description: 'Returns public feature toggles and whether they are active for the current user or guest scope.',
        tags: ['Feature Settings'],
        parameters: [
            new OA\Parameter(
                name: 'X-Device-ID',
                in: 'header',
                required: false,
                description: 'Optional stable device identifier for guest bucketing.',
                schema: new OA\Schema(type: 'string', maxLength: 128, pattern: '^[A-Za-z0-9._:-]+$')
            ),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Feature settings',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(
                            property: 'features',
                            type: 'object',
                            properties: [
                                new OA\Property(property: 'hub_ui', type: 'boolean', example: true),
                                new OA\Property(property: 'biometric_unlock', type: 'boolean', example: false),
                                new OA\Property(property: 'habit_feature', type: 'boolean', example: false),
                                new OA\Property(property: 'reorder_navigation_tabs', type: 'boolean', example: false),
                            ]
                        ),
                    ]
                )
            ),
            new OA\Response(response: 422, description: 'Invalid X-Device-ID header'),
        ]
    )]
    public function index(
        Request $request,
        FeatureScopeResolver $scopeResolver,
        FeatureRolloutConfig $featureRolloutConfig
    ): JsonResponse
    {
        $scope = $scopeResolver->resolve($request);
        $features = [];
        $featureDefinitions = $featureRolloutConfig->all();

        foreach ($featureRolloutConfig->publicFeatureNames() as $featureName) {
            $features[$featureName] = $this->resolveFeatureState($featureName, $scope, $featureDefinitions);
        }

        return response()->json([
            'features' => $features,
        ]);
    }

    private function resolveFeatureState(string $featureName, User|string $scope, array $featureDefinitions): bool
    {
        $settings = $featureDefinitions[$featureName] ?? null;

        // Whitelist always wins — checked before global_enabled short-circuit
        if (class_exists(Feature::class)) {
            return Feature::for($scope)->active($featureName);
        }

        $rolloutPercentage = is_array($settings) ? ($settings['rollout_percentage'] ?? 0) : 0;

        if (!is_int($rolloutPercentage) || $rolloutPercentage <= 0) {
            return false;
        }

        if ($rolloutPercentage >= 100) {
            return true;
        }

        $scopeKey = is_string($scope) ? $scope : 'user:'.$scope->getKey();
        $bucket = hexdec(substr(hash('sha256', $featureName.'|'.$scopeKey), 0, 8)) % 100;

        return $bucket < $rolloutPercentage;
    }
}
