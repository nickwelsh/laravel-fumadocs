<?php

declare(strict_types=1);

namespace LaravelFumadocs\Configuration;

final readonly class SourceOptions
{
    /**
     * @param  list<string>  $paths
     * @param  list<string>  $exclude
     * @param  list<'public'|'protected'|'private'>  $visibility
     */
    public function __construct(
        public string $root,
        public array $paths,
        public array $exclude,
        public array $visibility,
        public bool $includeInternal,
    ) {}
}
