<?php

declare(strict_types=1);

namespace LaravelFumadocs\Data;

final readonly class DocBlock
{
    /**
     * @param  array<string, string>  $parameters
     * @param  array<string, string>  $parameterTypes
     * @param  list<string>  $throws
     * @param  list<string>  $see
     */
    public function __construct(
        public string $summary = '',
        public string $description = '',
        public array $parameters = [],
        public array $parameterTypes = [],
        public ?string $returns = null,
        public ?string $returnType = null,
        public ?string $varType = null,
        public array $throws = [],
        public array $see = [],
        public ?string $deprecated = null,
        public bool $internal = false,
    ) {}

    public function isEmpty(): bool
    {
        return $this->summary === ''
            && $this->description === ''
            && $this->parameters === []
            && $this->parameterTypes === []
            && $this->returns === null
            && $this->returnType === null
            && $this->varType === null
            && $this->throws === []
            && $this->see === []
            && $this->deprecated === null;
    }
}
