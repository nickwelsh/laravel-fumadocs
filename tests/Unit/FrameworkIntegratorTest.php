<?php

declare(strict_types=1);

use Illuminate\Filesystem\Filesystem;
use LaravelFumadocs\Configuration\FumadocsOptions;
use LaravelFumadocs\Configuration\SourceOptions;
use LaravelFumadocs\Installation\DocumentationFramework;
use LaravelFumadocs\Installation\FrameworkIntegrator;
use LaravelFumadocs\Tests\Fakes\FakeAppCreator;

it('integrates every supported official framework template', function (): void {
    $files = new Filesystem;
    $root = sys_get_temp_dir().'/laravel-fumadocs-frameworks-'.bin2hex(random_bytes(6));
    $integrator = new FrameworkIntegrator($files, dirname(__DIR__, 2).'/resources/integration');
    $creator = new FakeAppCreator($files);

    try {
        foreach (DocumentationFramework::cases() as $framework) {
            $output = $root.'/'.$framework->value;
            $creator->create($output, $framework, 'npm');
            $options = new FumadocsOptions(
                root: $root,
                title: 'Acme Docs',
                description: 'Acme reference.',
                output: $output,
                baseUrl: '/reference',
                source: new SourceOptions($root, [$root.'/src'], [], ['public'], false),
                apiDirectory: 'content/docs/api',
                sourceUrl: null,
                sourceBranch: 'main',
                manualDirectory: 'content/docs/guide',
                openApiEnabled: false,
                openApiSpecs: [],
                openApiDirectory: 'content/docs/openapi',
                framework: $framework->value,
                packageManager: 'npm',
                installDependencies: false,
            );

            $integrator->integrate($options, $framework, false, true);

            $registry = $framework === DocumentationFramework::Astro
                ? $output.'/src/pages/reference/[...slug].astro'
                : $output.'/'.$framework->mdxRegistry();
            expect($files->get($registry))->toContain('ApiLink', 'OpenAPIPage')
                ->and($files->exists($output.'/'.$framework->componentDirectory().'/api-link.tsx'))->toBeTrue()
                ->and($files->get($output.'/'.$framework->stylesheet()))->toContain('fumadocs-openapi/css/preset.css')
                ->and($files->get($output.'/package.json'))->toContain('fumadocs-openapi', 'generate:openapi')
                ->and($files->exists($output.'/content/docs/guide/index.mdx'))->toBeTrue()
                ->and($files->get($output.'/content/docs/index.mdx'))->toContain('Acme Docs')
                ->and($integrator->detected($output))->toBe($framework);
        }
    } finally {
        $files->deleteDirectory($root);
    }
});
