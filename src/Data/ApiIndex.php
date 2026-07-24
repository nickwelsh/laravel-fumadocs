<?php

declare(strict_types=1);

namespace LaravelFumadocs\Data;

use Illuminate\Support\Collection;

final readonly class ApiIndex
{
    /**
     * @param  list<ApiSymbol>  $symbols
     * @param  list<string>  $warnings
     */
    public function __construct(
        public array $symbols,
        public array $warnings = [],
    ) {}

    /**
     * @return Collection<string, ApiSymbol>
     */
    public function keyed(): Collection
    {
        return collect($this->symbols)->keyBy(
            static fn (ApiSymbol $symbol): string => ltrim($symbol->name, '\\'),
        );
    }
}
