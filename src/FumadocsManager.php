<?php

declare(strict_types=1);

namespace LaravelFumadocs;

use LaravelFumadocs\Configuration\FumadocsOptions;
use LaravelFumadocs\Contracts\SourceAnalyzer;
use LaravelFumadocs\Generation\ApiReferenceGenerator;
use LaravelFumadocs\Generation\GenerationResult;
use LaravelFumadocs\Installation\DocumentationFramework;
use LaravelFumadocs\Installation\InstallationResult;
use LaravelFumadocs\Installation\ScaffoldInstaller;
use LaravelFumadocs\OpenApi\OpenApiIntegrator;

final readonly class FumadocsManager
{
    public function __construct(
        private SourceAnalyzer $analyzer,
        private ApiReferenceGenerator $generator,
        private ScaffoldInstaller $installer,
        private OpenApiIntegrator $openApi,
    ) {}

    public function installed(FumadocsOptions $options): bool
    {
        return $this->installer->installed($options);
    }

    public function install(
        FumadocsOptions $options,
        ?DocumentationFramework $framework,
        bool $force = false,
        bool $installDependencies = true,
    ): InstallationResult {
        return $this->installer->install($options, $framework, $force, $installDependencies);
    }

    public function generate(FumadocsOptions $options, bool $generateOpenApi = true): GenerationResult
    {
        $index = $this->analyzer->analyze($options->source);
        $result = $this->generator->generate(
            index: $index,
            output: $options->output,
            apiDirectory: $options->apiDirectory,
            baseUrl: $options->baseUrl,
            sourceUrl: $options->sourceUrl,
            sourceBranch: $options->sourceBranch,
        );
        $this->openApi->configure($options);

        if ($generateOpenApi) {
            $this->openApi->generate($options);
        }

        return $result;
    }
}
