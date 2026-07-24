<?php

declare(strict_types=1);

namespace LaravelFumadocs\Installation;

final readonly class InstallationResult
{
    /**
     * @param  list<string>  $files
     */
    public function __construct(
        public bool $created,
        public bool $dependenciesInstalled,
        public DocumentationFramework $framework,
        public array $files,
    ) {}
}
