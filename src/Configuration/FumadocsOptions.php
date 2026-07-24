<?php

declare(strict_types=1);

namespace LaravelFumadocs\Configuration;

use Illuminate\Contracts\Config\Repository;
use InvalidArgumentException;

final readonly class FumadocsOptions
{
    /**
     * @param  list<string>  $openApiSpecs
     */
    public function __construct(
        public string $root,
        public string $title,
        public string $description,
        public string $output,
        public string $baseUrl,
        public SourceOptions $source,
        public string $apiDirectory,
        public ?string $sourceUrl,
        public string $sourceBranch,
        public string $manualDirectory,
        public bool $openApiEnabled,
        public array $openApiSpecs,
        public string $openApiDirectory,
        public ?string $framework,
        public string $packageManager,
        public bool $installDependencies,
    ) {}

    public static function fromRepository(Repository $config, string $root): self
    {
        $sourcePaths = self::strings($config->get('fumadocs.source.paths', [$root.'/src']));
        $sourceExcludes = self::strings($config->get('fumadocs.source.exclude', []));
        $visibility = self::visibility($config->get('fumadocs.source.visibility', ['public', 'protected']));
        $output = self::string($config->get('fumadocs.output', $root.'/docs'), 'output');
        $packageManager = self::string($config->get('fumadocs.node.package_manager', 'npm'), 'node.package_manager');
        $framework = self::nullableString($config->get('fumadocs.framework'));

        if (! in_array($packageManager, ['npm', 'pnpm', 'yarn', 'bun'], true)) {
            throw new InvalidArgumentException('Fumadocs package manager must be npm, pnpm, yarn, or bun.');
        }
        if ($framework !== null && ! in_array($framework, ['next', 'astro', 'waku', 'react-router', 'tanstack-start'], true)) {
            throw new InvalidArgumentException("Unsupported Fumadocs framework [{$framework}].");
        }

        return new self(
            root: $root,
            title: self::string($config->get('fumadocs.title', 'Documentation'), 'title'),
            description: self::string($config->get('fumadocs.description', 'Documentation and API reference.'), 'description'),
            output: $output,
            baseUrl: '/'.trim(self::string($config->get('fumadocs.base_url', '/docs'), 'base_url'), '/'),
            source: new SourceOptions(
                root: $root,
                paths: $sourcePaths,
                exclude: $sourceExcludes,
                visibility: $visibility,
                includeInternal: (bool) $config->get('fumadocs.source.include_internal', false),
            ),
            apiDirectory: self::string($config->get('fumadocs.api.directory', 'content/docs/api'), 'api.directory'),
            sourceUrl: self::nullableString($config->get('fumadocs.api.source_url')),
            sourceBranch: self::string($config->get('fumadocs.api.source_branch', 'main'), 'api.source_branch'),
            manualDirectory: self::string($config->get('fumadocs.manual.directory', 'content/docs/guide'), 'manual.directory'),
            openApiEnabled: (bool) $config->get('fumadocs.openapi.enabled', false),
            openApiSpecs: self::strings($config->get('fumadocs.openapi.specs', [])),
            openApiDirectory: self::string($config->get('fumadocs.openapi.directory', 'content/docs/openapi'), 'openapi.directory'),
            framework: $framework,
            packageManager: $packageManager,
            installDependencies: (bool) $config->get('fumadocs.node.install', true),
        );
    }

    private static function string(mixed $value, string $key): string
    {
        if (! is_string($value) || trim($value) === '') {
            throw new InvalidArgumentException("Fumadocs [{$key}] must be a non-empty string.");
        }

        return $value;
    }

    private static function nullableString(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? $value : null;
    }

    /**
     * @return list<string>
     */
    private static function strings(mixed $value): array
    {
        if (! is_array($value)) {
            throw new InvalidArgumentException('Fumadocs path options must be arrays of strings.');
        }

        $values = [];
        foreach ($value as $item) {
            if (! is_string($item)) {
                throw new InvalidArgumentException('Fumadocs path options must contain only strings.');
            }
            $values[] = $item;
        }

        return $values;
    }

    /**
     * @return list<'public'|'protected'|'private'>
     */
    private static function visibility(mixed $value): array
    {
        $values = self::strings($value);
        foreach ($values as $visibility) {
            if (! in_array($visibility, ['public', 'protected', 'private'], true)) {
                throw new InvalidArgumentException("Invalid visibility [{$visibility}].");
            }
        }

        /** @var list<'public'|'protected'|'private'> $values */
        return $values;
    }
}
