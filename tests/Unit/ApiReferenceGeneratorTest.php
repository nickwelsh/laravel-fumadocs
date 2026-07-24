<?php

declare(strict_types=1);

use Illuminate\Filesystem\Filesystem;
use LaravelFumadocs\Data\ApiIndex;
use LaravelFumadocs\Data\ApiSymbol;
use LaravelFumadocs\Data\DocBlock;
use LaravelFumadocs\Generation\ApiPageRenderer;
use LaravelFumadocs\Generation\ApiReferenceGenerator;
use LaravelFumadocs\Links\ApiLinkResolver;
use LaravelFumadocs\Support\Mdx;
use LaravelFumadocs\Support\SymbolPath;

it('generates pages, navigation, manifests, links, and removes stale owned files', function (): void {
    $files = new Filesystem;
    $directory = sys_get_temp_dir().'/laravel-fumadocs-'.bin2hex(random_bytes(6));
    $symbol = new ApiSymbol(
        kind: 'class',
        name: 'Acme\Demo\HTTPClient',
        shortName: 'HTTPClient',
        namespace: 'Acme\Demo',
        modifiers: ['final'],
        extends: [],
        implements: [],
        traits: [],
        attributes: [],
        members: [],
        parameters: [],
        returnType: null,
        docs: new DocBlock(summary: 'HTTP client.'),
        file: 'src/HTTPClient.php',
        line: 10,
    );
    $paths = new SymbolPath;
    $generator = new ApiReferenceGenerator(
        $files,
        $paths,
        new ApiPageRenderer(new Mdx),
    );

    try {
        $result = $generator->generate(
            new ApiIndex([$symbol]),
            $directory,
            'content/docs/api',
            '/docs',
            'https://github.com/acme/demo/blob/{branch}',
            'main',
        );

        $page = $directory.'/content/docs/api/acme/demo/http-client.mdx';
        expect($result->symbols)->toBe(1)
            ->and($files->exists($page))->toBeTrue()
            ->and($files->get($page))->toContain(
                '[src/HTTPClient.php:10](https://github.com/acme/demo/blob/main/src/HTTPClient.php#L10)',
            )
            ->and($files->get($directory.'/content/docs/api/meta.json'))->toContain('"root": true')
            ->and((new ApiLinkResolver($files, $directory.'/public/api-symbols.json'))->resolve('Acme\Demo\HTTPClient'))
            ->toBe('/docs/api/acme/demo/http-client');

        $generator->generate(
            new ApiIndex([]),
            $directory,
            'content/docs/api',
            '/docs',
            null,
            'main',
        );

        expect($files->exists($page))->toBeFalse();
    } finally {
        $files->deleteDirectory($directory);
    }
});
