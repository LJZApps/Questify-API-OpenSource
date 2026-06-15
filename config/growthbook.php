<?php

return [
    'enabled' => env('GROWTHBOOK_ENABLED', false),
    'api_host' => env('GROWTHBOOK_API_HOST', 'https://cdn.growthbook.io'),
    'client_key' => env('GROWTHBOOK_CLIENT_KEY', ''),
    'cache_ttl' => (int) env('GROWTHBOOK_CACHE_TTL', 60),
];
