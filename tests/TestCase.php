<?php

declare(strict_types=1);

namespace LaravelFumadocs\Tests;

use LaravelFumadocs\FumadocsServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    /**
     * @return list<class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [FumadocsServiceProvider::class];
    }
}
