<?php

declare(strict_types=1);

namespace LaravelFumadocs\Console;

use Illuminate\Console\Command;
use LaravelFumadocs\Configuration\FumadocsOptions;
use LaravelFumadocs\FumadocsManager;
use LaravelFumadocs\Installation\DocumentationFramework;
use RuntimeException;
use Throwable;

final class InstallCommand extends Command
{
    protected $signature = 'fumadocs:install
        {--framework= : next, astro, waku, react-router, or tanstack-start}
        {--force : Overwrite package-owned scaffold files}
        {--no-dependencies : Skip Node dependency installation}';

    protected $description = 'Install the generated Fumadocs application';

    public function handle(FumadocsManager $manager, FumadocsOptions $options): int
    {
        try {
            $result = $manager->install(
                options: $options,
                framework: $this->framework($options),
                force: (bool) $this->option('force'),
                installDependencies: ! (bool) $this->option('no-dependencies'),
            );
        } catch (Throwable $error) {
            $this->components->error($error->getMessage());

            return self::FAILURE;
        }

        $this->components->info(
            $result->created ? 'Fumadocs app installed.' : 'Fumadocs app updated.',
        );
        $this->line("Framework: {$result->framework->value}.");
        $this->line(count($result->files).' scaffold files written.');
        if ($result->dependenciesInstalled) {
            $this->line('Node dependencies installed.');
        }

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
