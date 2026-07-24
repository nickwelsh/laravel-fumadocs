<?php

declare(strict_types=1);

namespace LaravelFumadocs\Generation;

final readonly class GenerationResult
{
    /**
     * @param  list<string>  $warnings
     * @param  list<string>  $files
     */
    public function __construct(
        public int $symbols,
        public array $warnings,
        public array $files,
    ) {}
}
