<?php

declare(strict_types=1);

namespace LaravelFumadocs\Tests\Fakes;

use Illuminate\Filesystem\Filesystem;
use LaravelFumadocs\Contracts\CreatesFumadocsApp;
use LaravelFumadocs\Installation\DocumentationFramework;

final readonly class FakeAppCreator implements CreatesFumadocsApp
{
    public function __construct(private Filesystem $files) {}

    public function create(
        string $output,
        DocumentationFramework $framework,
        string $packageManager,
    ): void {
        $this->write($output.'/package.json', json_encode([
            'name' => 'fixture',
            'private' => true,
            'scripts' => ['build' => 'fixture-build'],
            'dependencies' => ['fumadocs-core' => '16.0.0'],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n");
        $this->write($output.'/'.$framework->stylesheet(), "@import 'tailwindcss';\n");
        $this->write($output.'/content/docs/index.mdx', "# Starter\n");
        $this->write($output.'/content/docs/test.mdx', "# Test\n");

        if ($framework === DocumentationFramework::Astro) {
            $this->write($output.'/src/pages/[...slug].astro', <<<'ASTRO'
---
import defaultMdxComponents from "fumadocs-ui/mdx";
---
<Content components={{ ...defaultMdxComponents }} />
ASTRO);
            $this->write($output.'/src/components/docs.tsx', <<<'TSX'
export const options = {
  nav: { title: 'Fumadocs on Astro' },
};
TSX);
            $this->write($output.'/src/lib/source.ts', "export const source = loader({ baseUrl: '/', source });\n");

            return;
        }

        $this->write($output.'/'.$framework->mdxRegistry(), <<<'TSX'
import defaultMdxComponents from 'fumadocs-ui/mdx';
import type { MDXComponents } from 'mdx/types';

export function getMDXComponents() {
  return {
    ...defaultMdxComponents,
  } satisfies MDXComponents;
}
TSX);

        $shared = match ($framework) {
            DocumentationFramework::Next => 'lib/shared.ts',
            DocumentationFramework::Waku, DocumentationFramework::TanStackStart => 'src/lib/shared.ts',
            default => 'app/lib/shared.ts',
        };
        $this->write($output.'/'.$shared, <<<'TS'
export const appName = 'Fixture';
export const docsRoute = '/docs';
TS);

        match ($framework) {
            DocumentationFramework::Next => $this->write($output.'/app/docs/page.tsx', 'export default {};'),
            DocumentationFramework::Waku => $this->write($output.'/src/pages/docs/index.tsx', 'export default {};'),
            DocumentationFramework::ReactRouter => $this->write(
                $output.'/app/routes.ts',
                "export default [route('docs/*', 'routes/docs.tsx')];\n",
            ),
            default => $this->write(
                $output.'/src/routes/docs/$.tsx',
                "export const Route = createFileRoute('/docs/$')({});\n",
            ),
        };
    }

    private function write(string $path, string $content): void
    {
        $this->files->ensureDirectoryExists(dirname($path));
        $this->files->put($path, $content);
    }
}
