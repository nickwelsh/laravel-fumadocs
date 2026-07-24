<?php

declare(strict_types=1);

namespace LaravelFumadocs\Installation;

enum DocumentationFramework: string
{
    case Next = 'next';
    case Astro = 'astro';
    case Waku = 'waku';
    case ReactRouter = 'react-router';
    case TanStackStart = 'tanstack-start';

    public function template(): string
    {
        return match ($this) {
            self::Next => '+next+fuma-docs-mdx',
            default => $this->value,
        };
    }

    public function componentDirectory(): string
    {
        return match ($this) {
            self::Next => 'components',
            self::Astro, self::Waku, self::TanStackStart => 'src/components',
            self::ReactRouter => 'app/components',
        };
    }

    public function mdxRegistry(): string
    {
        return match ($this) {
            self::Next => 'components/mdx.tsx',
            self::Astro => 'src/pages/[...slug].astro',
            self::Waku => 'src/components/mdx.tsx',
            self::ReactRouter => 'app/components/mdx.tsx',
            self::TanStackStart => 'src/components/mdx.tsx',
        };
    }

    public function stylesheet(): string
    {
        return match ($this) {
            self::Next => 'app/global.css',
            self::Astro => 'src/styles/global.css',
            self::Waku => 'src/styles/globals.css',
            self::ReactRouter => 'app/app.css',
            self::TanStackStart => 'src/styles/app.css',
        };
    }

    public function manifestImport(): string
    {
        return match ($this) {
            self::Next => '../public/api-symbols.json',
            default => '../../public/api-symbols.json',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(
            static fn (self $framework): string => $framework->value,
            self::cases(),
        );
    }
}
