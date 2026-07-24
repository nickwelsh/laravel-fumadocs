<?php

declare(strict_types=1);

namespace LaravelFumadocs\Console;

use Illuminate\Console\Command;
use LaravelFumadocs\Configuration\FumadocsOptions;
use LaravelFumadocs\FumadocsManager;
use LaravelFumadocs\Installation\DocumentationFramework;
use RuntimeException;
use Throwable;

final class GenerateCommand extends Command
{
    protected $signature = 'fumadocs:generate
        {--framework= : next, astro, waku, react-router, or tanstack-start}
        {--force-setup : Overwrite package-owned scaffold files during setup}
        {--no-dependencies : Skip Node dependency installation during first setup}
        {--no-openapi : Write OpenAPI config but skip its Node generator}';

    protected $description = 'Set up Fumadocs when needed and generate documentation';

    public function handle(FumadocsManager $manager, FumadocsOptions $options): int
    {
        try {
            if (! $manager->installed($options)) {
                $this->components->info('First run: installing Fumadocs app.');
                $manager->install(
                    options: $options,
                    framework: $this->framework($options),
                    force: (bool) $this->option('force-setup'),
                    installDependencies: ! (bool) $this->option('no-dependencies'),
                );
            }

            $result = $manager->generate(
                options: $options,
                generateOpenApi: ! (bool) $this->option('no-openapi'),
            );
        } catch (Throwable $error) {
            $this->components->error($error->getMessage());

            return self::FAILURE;
        }

        $this->components->info("Generated {$result->symbols} API symbols.");
        $this->line(count($result->files).' files written.');

        foreach ($result->warnings as $warning) {
            $this->components->warn($warning);
        }

        $this->newLine();
        $this->line("Run <fg=cyan>cd {$options->output} && {$options->packageManager} run dev</>.");

        return self::SUCCESS;
    }

    private function framework(FumadocsOptions $options): ?DocumentationFramework
    {
        $value = $this->option('framework');
        $value = is_string($value) && $value !== '' ? $value : $options->framework;
        if ($value === null && $this->input->isInteractive()) {
            $choice = $this->choice('Documentation framework', DocumentationFramework::values());
            if (! is_string($choice)) {
                throw new RuntimeException('Choose one documentation framework.');
            }
            $value = $choice;
        }
        if ($value === null) {
            return null;
        }

        return DocumentationFramework::tryFrom($value)
            ?? throw new RuntimeException("Unsupported framework [{$value}].");
    }
}
