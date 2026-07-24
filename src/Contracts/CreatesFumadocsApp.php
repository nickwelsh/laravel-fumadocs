<?php

declare(strict_types=1);

namespace LaravelFumadocs\Contracts;

use LaravelFumadocs\Installation\DocumentationFramework;

interface CreatesFumadocsApp
{
    public function create(
        string $output,
        DocumentationFramework $framework,
        string $packageManager,
    ): void;
}
