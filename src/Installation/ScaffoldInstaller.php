<?php

declare(strict_types=1);

namespace LaravelFumadocs\Installation;

use Illuminate\Filesystem\Filesystem;
use LaravelFumadocs\Configuration\FumadocsOptions;
use LaravelFumadocs\Contracts\CreatesFumadocsApp;
use RuntimeException;

final readonly class ScaffoldInstaller
{
    public function __construct(
        private Filesystem $files,
        private CreatesFumadocsApp $creator,
        private FrameworkIntegrator $integrator,
        private NodeDependencyInstaller $dependencies,
    ) {}

    public function installed(FumadocsOptions $options): bool
    {
        return $this->files->exists($options->output.DIRECTORY_SEPARATOR.'package.json');
    }

    public function install(
        FumadocsOptions $options,
        ?DocumentationFramework $framework,
        bool $force = false,
        bool $installDependencies = true,
    ): InstallationResult {
        $created = ! $this->installed($options);
        $detected = $this->integrator->detected($options->output);

        if ($created) {
            if ($framework === null) {
                throw new RuntimeException('Choose a documentation framework for first setup.');
            }
            if ($this->files->isDirectory($options->output) && $this->files->allFiles($options->output) !== []) {
                throw new RuntimeException(
                    "Docs output [{$options->output}] is not empty and has no Fumadocs package.json.",
                );
            }
            $this->creator->create($options->output, $framework, $options->packageManager);
        } else {
            $framework ??= $detected;
            if ($framework === null) {
                throw new RuntimeException('Existing docs app has no .fumadocs/framework.json marker.');
            }
            if ($detected !== null && $detected !== $framework) {
                throw new RuntimeException(
                    "Docs app uses [{$detected->value}], not [{$framework->value}].",
                );
            }
        }

        $written = $this->integrator->integrate($options, $framework, $force, $created);
        $installed = false;
        if ($installDependencies && $options->installDependencies) {
            $this->dependencies->install($options->output, $options->packageManager);
            $installed = true;
        }

        return new InstallationResult($created, $installed, $framework, $written);
    }
}
