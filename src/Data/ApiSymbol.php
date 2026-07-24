<?php

declare(strict_types=1);

namespace LaravelFumadocs\Data;

final readonly class ApiSymbol
{
    /**
     * @param  list<string>  $modifiers
     * @param  list<string>  $extends
     * @param  list<string>  $implements
     * @param  list<string>  $traits
     * @param  list<string>  $attributes
     * @param  list<ApiMember>  $members
     * @param  list<ApiParameter>  $parameters
     */
    public function __construct(
        public string $kind,
        public string $name,
        public string $shortName,
        public string $namespace,
        public array $modifiers,
        public array $extends,
        public array $implements,
        public array $traits,
        public array $attributes,
        public array $members,
        public array $parameters,
        public ?string $returnType,
        public DocBlock $docs,
        public string $file,
        public int $line,
    ) {}
}
