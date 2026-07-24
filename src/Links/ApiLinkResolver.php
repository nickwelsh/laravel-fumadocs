<?php

declare(strict_types=1);

namespace LaravelFumadocs\Links;

use Illuminate\Filesystem\Filesystem;

final readonly class ApiLinkResolver
{
    public function __construct(
        private Filesystem $files,
        private string $manifest,
    ) {}

    public function resolve(string $symbol): ?string
    {
        if (! $this->files->exists($this->manifest)) {
            return null;
        }

        $decoded = json_decode($this->files->get($this->manifest), true);
        $symbol = ltrim($symbol, '\\');

        if (
            ! is_array($decoded)
            || ! isset($decoded['symbols'])
            || ! is_array($decoded['symbols'])
            || ! isset($decoded['symbols'][$symbol])
            || ! is_array($decoded['symbols'][$symbol])
            || ! isset($decoded['symbols'][$symbol]['url'])
            || ! is_string($decoded['symbols'][$symbol]['url'])
        ) {
            return null;
        }

        return $decoded['symbols'][$symbol]['url'];
    }
}
