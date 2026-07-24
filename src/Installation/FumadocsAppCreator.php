<?php

declare(strict_types=1);

namespace LaravelFumadocs\Installation;

use Illuminate\Filesystem\Filesystem;
use LaravelFumadocs\Contracts\CreatesFumadocsApp;
use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

final class FumadocsAppCreator implements CreatesFumadocsApp
{
    public function __construct(private readonly Filesystem $files) {}

    public function create(
        string $output,
        DocumentationFramework $framework,
        string $packageManager,
    ): void {
        $parent = dirname($output);
        $temporaryName = 'fumadocs-create-'.bin2hex(random_bytes(6));
        $temporary = $parent.DIRECTORY_SEPARATOR.$temporaryName;
        $this->files->ensureDirectoryExists($parent);
        $command = $this->command($temporaryName, $framework, $packageManager);
        $process = new Process($command, $parent, ['CI' => '1']);
        $process->setTimeout(300);
        $process->run();

        if (! $process->isSuccessful()) {
            $this->files->deleteDirectory($temporary);

            throw new RuntimeException(trim($process->getErrorOutput()."\n".$process->getOutput()));
        }

        if ($this->files->isDirectory($output)) {
            $this->files->deleteDirectory($output);
        }
        if (! $this->files->moveDirectory($temporary, $output)) {
            $this->files->deleteDirectory($temporary);

            throw new RuntimeException("Unable to move generated Fumadocs app to [{$output}].");
        }
    }

    /**
     * @return list<string>
     */
    private function command(
        string $output,
        DocumentationFramework $framework,
        string $packageManager,
    ): array {
        $finder = new ExecutableFinder;
        $arguments = [
            $output,
            '--template',
            $framework->template(),
            '--pm',
            $packageManager,
            '--no-git',
        ];

        return match ($packageManager) {
            'npm' => [
                $this->binary($finder, 'npm'),
                'exec',
                '--yes',
                'create-fumadocs-app@latest',
                '--',
                ...$arguments,
            ],
            'pnpm' => [$this->binary($finder, 'pnpm'), 'dlx', 'create-fumadocs-app@latest', ...$arguments],
            'yarn' => [$this->binary($finder, 'yarn'), 'dlx', 'create-fumadocs-app@latest', ...$arguments],
            'bun' => [$this->binary($finder, 'bunx'), 'create-fumadocs-app@latest', ...$arguments],
            default => throw new RuntimeException("Unsupported package manager [{$packageManager}]."),
        };
    }

    private function binary(ExecutableFinder $finder, string $name): string
    {
        $binary = $finder->find($name);
        if ($binary === null) {
            throw new RuntimeException("Unable to find [{$name}] in PATH.");
        }

        return $binary;
    }
}
