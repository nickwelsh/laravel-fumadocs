<?php

declare(strict_types=1);

namespace LaravelFumadocs\OpenApi;

use Illuminate\Filesystem\Filesystem;
use LaravelFumadocs\Configuration\FumadocsOptions;
use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

final readonly class OpenApiIntegrator
{
    public function __construct(private Filesystem $files) {}

    /**
     * @return list<string>
     */
    public function configure(FumadocsOptions $options): array
    {
        $specs = $options->openApiEnabled ? $this->specs($options) : [];
        $output = $this->relativeDirectory($options->openApiDirectory);
        $config = [
            'enabled' => $options->openApiEnabled && $specs !== [],
            'specs' => $specs,
            'output' => $output,
        ];
        $json = json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            throw new RuntimeException('Unable to encode OpenAPI configuration.');
        }

        $target = $options->output.DIRECTORY_SEPARATOR.'.fumadocs'.DIRECTORY_SEPARATOR.'openapi.json';
        $this->files->ensureDirectoryExists(dirname($target));
        $this->files->put($target, $json."\n");

        return $specs;
    }

    public function generate(FumadocsOptions $options): void
    {
        if (! $options->openApiEnabled) {
            return;
        }

        $specs = $this->specs($options);
        if ($specs === []) {
            throw new RuntimeException('OpenAPI enabled, but no configured or discoverable specification was found.');
        }

        $binary = (new ExecutableFinder)->find($options->packageManager);
        if ($binary === null) {
            throw new RuntimeException("Unable to find [{$options->packageManager}] in PATH.");
        }

        $arguments = match ($options->packageManager) {
            'npm', 'pnpm', 'yarn' => [$binary, 'run', 'generate:openapi'],
            'bun' => [$binary, 'run', 'generate:openapi'],
            default => throw new RuntimeException('Unsupported package manager.'),
        };
        $process = new Process($arguments, $options->output);
        $process->setTimeout(300);
        $process->run();

        if (! $process->isSuccessful()) {
            throw new RuntimeException(trim($process->getErrorOutput()."\n".$process->getOutput()));
        }
    }

    /**
     * @return list<string>
     */
    private function specs(FumadocsOptions $options): array
    {
        $specs = [];
        foreach ($options->openApiSpecs as $spec) {
            $specs[] = $this->absolute($spec, $options->root);
        }

        if ($specs !== []) {
            return array_values(array_unique($specs));
        }

        foreach (['openapi.json', 'openapi.yaml', 'openapi.yml', 'api/openapi.json', 'storage/api-docs/api-docs.json'] as $candidate) {
            $path = $options->root.DIRECTORY_SEPARATOR.$candidate;
            if ($this->files->isFile($path)) {
                $specs[] = $path;
            }
        }

        return $specs;
    }

    private function absolute(string $path, string $root): string
    {
        if (preg_match('#^https?://#i', $path) === 1) {
            return $path;
        }

        if (str_starts_with($path, DIRECTORY_SEPARATOR) || preg_match('/^[A-Za-z]:[\\\\\\/]/', $path) === 1) {
            return $path;
        }

        return $root.DIRECTORY_SEPARATOR.$path;
    }

    private function relativeDirectory(string $path): string
    {
        $path = str_replace('\\', '/', $path);
        if ($path === '' || str_starts_with($path, '/') || str_contains($path, '../')) {
            throw new RuntimeException("Invalid OpenAPI output path [{$path}].");
        }

        return $path;
    }
}
