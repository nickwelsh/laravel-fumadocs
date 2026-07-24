<?php

declare(strict_types=1);

namespace LaravelFumadocs\Installation;

use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

final class NodeDependencyInstaller
{
    public function install(string $directory, string $packageManager): void
    {
        $binary = (new ExecutableFinder)->find($packageManager);
        if ($binary === null) {
            throw new RuntimeException("Unable to find [{$packageManager}] in PATH.");
        }

        $process = new Process([$binary, 'install'], $directory);
        $process->setTimeout(600);
        $process->run();

        if (! $process->isSuccessful()) {
            throw new RuntimeException(trim($process->getErrorOutput()."\n".$process->getOutput()));
        }
    }
}
