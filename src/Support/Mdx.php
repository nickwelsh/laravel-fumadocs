<?php

declare(strict_types=1);

namespace LaravelFumadocs\Support;

final class Mdx
{
    public function frontmatter(string $value): string
    {
        return '"'.str_replace(
            ['\\', '"', "\r", "\n"],
            ['\\\\', '\\"', '', ' '],
            $value,
        ).'"';
    }

    public function text(string $value): string
    {
        return str_replace(
            ['{', '}', '<', '>'],
            ['&#123;', '&#125;', '&lt;', '&gt;'],
            trim($value),
        );
    }

    public function attribute(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5);
    }

    public function code(string $value): string
    {
        return str_replace('`', '&#96;', $value);
    }

    public function heading(string $value): string
    {
        return trim((string) preg_replace('/[^A-Za-z0-9 _.-]+/', '', $value));
    }
}
