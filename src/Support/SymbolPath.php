<?php

declare(strict_types=1);

namespace LaravelFumadocs\Support;

final class SymbolPath
{
    public function slug(string $value): string
    {
        $value = preg_replace('/([A-Z]+)([A-Z][a-z])/', '$1-$2', $value) ?? $value;
        $value = preg_replace('/([a-z0-9])([A-Z])/', '$1-$2', $value) ?? $value;
        $value = preg_replace('/[^A-Za-z0-9_-]+/', '-', $value) ?? $value;

        return strtolower(trim($value, '-'));
    }

    public function relative(string $symbol): string
    {
        return implode('/', array_map($this->slug(...), explode('\\', ltrim($symbol, '\\'))));
    }

    public function url(string $baseUrl, string $apiDirectory, string $symbol): string
    {
        $apiRoot = basename(str_replace('\\', '/', $apiDirectory));

        return '/'.trim($baseUrl, '/').'/'.$apiRoot.'/'.$this->relative($symbol);
    }
}
