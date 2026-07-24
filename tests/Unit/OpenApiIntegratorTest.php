<?php

declare(strict_types=1);

use Illuminate\Filesystem\Filesystem;
use LaravelFumadocs\Configuration\FumadocsOptions;
use LaravelFumadocs\Configuration\SourceOptions;
use LaravelFumadocs\OpenApi\OpenApiIntegrator;

it('discovers a conventional OpenAPI file when enabled', function (): void {
    $files = new Filesystem;
    $root = sys_get_temp_dir().'/laravel-fumadocs-openapi-'.bin2hex(random_bytes(6));
    $output = $root.'/docs';
    $files->ensureDirectoryExists($root);
    $files->put($root.'/openapi.json', '{"openapi":"3.1.0","info":{"title":"API","version":"1.0"}}');
    $options = new FumadocsOptions(
        root: $root,
        title: 'Docs',
        description: 'Docs',
        output: $output,
        baseUrl: '/docs',
        source: new SourceOptions($root, [$root.'/src'], [], ['public'], false),
        apiDirectory: 'content/docs/api',
        sourceUrl: null,
        sourceBranch: 'main',
        manualDirectory: 'content/docs/guide',
        openApiEnabled: true,
        openApiSpecs: [],
        openApiDirectory: 'content/docs/openapi',
        framework: null,
        packageManager: 'npm',
        installDependencies: false,
    );

    try {
        $specs = (new OpenApiIntegrator($files))->configure($options);

        expect($specs)->toBe([$root.'/openapi.json'])
            ->and($files->get($output.'/.fumadocs/openapi.json'))->toContain('"enabled": true');
    } finally {
        $files->deleteDirectory($root);
    }
});
