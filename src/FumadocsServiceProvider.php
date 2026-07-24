<?php

declare(strict_types=1);

namespace LaravelFumadocs;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\ServiceProvider;
use LaravelFumadocs\Analysis\AttributeFormatter;
use LaravelFumadocs\Analysis\DocBlockParser;
use LaravelFumadocs\Analysis\PhpSourceAnalyzer;
use LaravelFumadocs\Analysis\TypeFormatter;
use LaravelFumadocs\Configuration\FumadocsOptions;
use LaravelFumadocs\Console\GenerateCommand;
use LaravelFumadocs\Console\InstallCommand;
use LaravelFumadocs\Contracts\CreatesFumadocsApp;
use LaravelFumadocs\Contracts\SourceAnalyzer;
use LaravelFumadocs\Generation\ApiPageRenderer;
use LaravelFumadocs\Generation\ApiReferenceGenerator;
use LaravelFumadocs\Installation\FrameworkIntegrator;
use LaravelFumadocs\Installation\FumadocsAppCreator;
use LaravelFumadocs\Installation\NodeDependencyInstaller;
use LaravelFumadocs\Installation\ScaffoldInstaller;
use LaravelFumadocs\Links\ApiLinkResolver;
use LaravelFumadocs\OpenApi\OpenApiIntegrator;
use LaravelFumadocs\Support\Mdx;
use LaravelFumadocs\Support\SymbolPath;
use PhpParser\Parser;
use PhpParser\ParserFactory;
use PhpParser\PrettyPrinter\Standard;

final class FumadocsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/fumadocs.php', 'fumadocs');

        $this->app->singleton(FumadocsOptions::class, function (): FumadocsOptions {
            /** @var Repository $config */
            $config = $this->app->make(Repository::class);

            return FumadocsOptions::fromRepository($config, $this->app->basePath());
        });
        $this->app->singleton(Parser::class, static fn (): Parser => (new ParserFactory)->createForNewestSupportedVersion());
        $this->app->singleton(Standard::class);
        $this->app->singleton(DocBlockParser::class);
        $this->app->singleton(TypeFormatter::class);
        $this->app->singleton(AttributeFormatter::class);
        $this->app->singleton(SourceAnalyzer::class, PhpSourceAnalyzer::class);
        $this->app->singleton(Mdx::class);
        $this->app->singleton(SymbolPath::class);
        $this->app->singleton(ApiPageRenderer::class);
        $this->app->singleton(ApiReferenceGenerator::class);
        $this->app->singleton(CreatesFumadocsApp::class, FumadocsAppCreator::class);
        $this->app->singleton(FrameworkIntegrator::class, function (): FrameworkIntegrator {
            return new FrameworkIntegrator(
                $this->app->make(Filesystem::class),
                __DIR__.'/../resources/integration',
            );
        });
        $this->app->singleton(NodeDependencyInstaller::class);
        $this->app->singleton(ScaffoldInstaller::class);
        $this->app->singleton(OpenApiIntegrator::class);
        $this->app->singleton(FumadocsManager::class);
        $this->app->singleton(ApiLinkResolver::class, function (): ApiLinkResolver {
            $options = $this->app->make(FumadocsOptions::class);

            return new ApiLinkResolver(
                $this->app->make(Filesystem::class),
                $options->output.'/public/api-symbols.json',
            );
        });
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                GenerateCommand::class,
                InstallCommand::class,
            ]);

            $this->publishes([
                __DIR__.'/../config/fumadocs.php' => $this->app->configPath('fumadocs.php'),
            ], 'fumadocs-config');
        }
    }
}
