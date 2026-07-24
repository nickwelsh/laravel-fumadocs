<?php

declare(strict_types=1);

namespace LaravelFumadocs\Data;

final readonly class ApiMember
{
    /**
     * @param  list<string>  $modifiers
     * @param  list<ApiParameter>  $parameters
     * @param  list<string>  $attributes
     */
    public function __construct(
        public string $kind,
        public string $name,
        public array $modifiers,
        public ?string $type,
        public ?string $default,
        public array $parameters,
        public array $attributes,
        public DocBlock $docs,
        public int $line,
    ) {}
}
