<?php

declare(strict_types=1);

namespace LaravelFumadocs\Data;

final readonly class ApiParameter
{
    public function __construct(
        public string $name,
        public ?string $type,
        public ?string $default,
        public bool $byReference,
        public bool $variadic,
        public string $description = '',
    ) {}
}
