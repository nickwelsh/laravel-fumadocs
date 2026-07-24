<?php

declare(strict_types=1);

return [
    'title' => env('APP_NAME', 'Documentation'),
    'description' => 'Documentation and API reference.',
    'output' => base_path('docs'),
    'base_url' => '/docs',
    'framework' => null,

    'source' => [
        'paths' => [base_path('src')],
        'exclude' => ['*/vendor/*', '*/node_modules/*', '*/tests/*'],
        'visibility' => ['public', 'protected'],
        'include_internal' => false,
    ],

    'api' => [
        'directory' => 'content/docs/api',
        'source_url' => null,
        'source_branch' => 'main',
    ],

    'manual' => [
        'directory' => 'content/docs/guide',
    ],

    'openapi' => [
        'enabled' => false,
        'specs' => [],
        'directory' => 'content/docs/openapi',
    ],

    'node' => [
        'package_manager' => 'npm',
        'install' => true,
    ],
];
