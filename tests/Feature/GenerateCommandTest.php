<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Filesystem\Filesystem;
use LaravelFumadocs\Contracts\CreatesFumadocsApp;
use LaravelFumadocs\Tests\Fakes\FakeAppCreator;

it('self-installs and generates from one artisan command', function (): void {
    $files = new Filesystem;
    $directory = sys_get_temp_dir().'/laravel-fumadocs-command-'.bin2hex(random_bytes(6));
    $fixture = dirname(__DIR__).'/Fixtures/source';

    config()->set([
        'fumadocs.title' => 'Acme Docs',
        'fumadocs.output' => $directory,
        'fumadocs.source.paths' => [$fixture],
        'fumadocs.source.exclude' => [],
        'fumadocs.node.install' => false,
    ]);
    app()->instance(CreatesFumadocsApp::class, new FakeAppCreator($files));

    try {
        $kernel = resolve(Kernel::class);
        $status = $kernel->call('fumadocs:generate', [
            '--framework' => 'next',
            '--no-dependencies' => true,
            '--no-openapi' => true,
        ]);

        expect($status)->toBe(0)
            ->and($kernel->output())->toContain('First run: installing Fumadocs app.')
            ->toContain('Generated 6 API symbols.');

        expect($files->exists($directory.'/package.json'))->toBeTrue()
            ->and($files->exists($directory.'/content/docs/guide/index.mdx'))->toBeTrue()
            ->and($files->exists($directory.'/content/docs/api/acme/demo/widget.mdx'))->toBeTrue()
            ->and($files->exists($directory.'/public/api-symbols.json'))->toBeTrue();

        $files->put($directory.'/content/docs/guide/custom.mdx', '# Manual');

        $status = $kernel->call('fumadocs:generate', [
            '--no-dependencies' => true,
            '--no-openapi' => true,
        ]);

        expect($status)->toBe(0)
            ->and($files->get($directory.'/content/docs/guide/custom.mdx'))->toBe('# Manual');
    } finally {
        $files->deleteDirectory($directory);
    }
});
