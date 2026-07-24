<?php

declare(strict_types=1);

namespace LaravelFumadocs\Contracts;

use LaravelFumadocs\Configuration\SourceOptions;
use LaravelFumadocs\Data\ApiIndex;

interface SourceAnalyzer
{
    public function analyze(SourceOptions $options): ApiIndex;
}
