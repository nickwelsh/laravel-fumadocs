<?php

declare(strict_types=1);

namespace LaravelFumadocs\Installation;

use Illuminate\Filesystem\Filesystem;
use LaravelFumadocs\Configuration\FumadocsOptions;
use RuntimeException;

final readonly class FrameworkIntegrator
{
    public function __construct(
        private Filesystem $files,
        private string $templates,
    ) {}

    /**
     * @return list<string>
     */
    public function integrate(
        FumadocsOptions $options,
        DocumentationFramework $framework,
        bool $force,
        bool $fresh = false,
    ): array {
        $written = [];
        $this->patchPackageJson($options->output);
        $this->patchMdxRegistry($options, $framework);
        $this->patchStyles($options->output, $framework);
        $this->patchTitle($options, $framework);
        $this->patchBaseUrl($options, $framework);

        if ($fresh) {
            foreach (['test.mdx', 'meta.json'] as $starter) {
                $path = $options->output.'/content/docs/'.$starter;
                if ($this->files->isFile($path)) {
                    $this->files->delete($path);
                }
            }
        }

        $componentDirectory = $options->output.'/'.$framework->componentDirectory();
        $written[] = $this->copy(
            'api-link.tsx.stub',
            $componentDirectory.'/api-link.tsx',
            $force,
            ['{{ manifest_import }}' => $framework->manifestImport()],
        );
        $written[] = $this->copy(
            'api-page.tsx.stub',
            $componentDirectory.'/api-page.tsx',
            $force,
        );
        $written[] = $this->copy(
            'generate-openapi.mjs.stub',
            $options->output.'/scripts/generate-openapi.mjs',
            $force,
        );
        $written[] = $this->copy(
            'guide-index.mdx.stub',
            $this->within($options->output, $options->manualDirectory).'/index.mdx',
            false,
            [
                '{{ title }}' => $options->title,
                '{{ description_json }}' => $this->jsonString($options->description),
            ],
        );
        $written[] = $this->copy(
            'guide-meta.json.stub',
            $this->within($options->output, $options->manualDirectory).'/meta.json',
            false,
        );
        $written[] = $this->copy(
            'root-index.mdx.stub',
            $options->output.'/content/docs/index.mdx',
            $fresh || $force,
            [
                '{{ title }}' => $options->title,
                '{{ title_json }}' => $this->jsonString($options->title),
                '{{ description_json }}' => $this->jsonString($options->description),
            ],
        );

        $manifest = $options->output.'/public/api-symbols.json';
        if (! $this->files->exists($manifest)) {
            $this->files->ensureDirectoryExists(dirname($manifest));
            $this->files->put($manifest, "{\n  \"symbols\": {}\n}\n");
            $written[] = $manifest;
        }

        $marker = $options->output.'/.fumadocs/framework.json';
        $this->files->ensureDirectoryExists(dirname($marker));
        $this->files->put($marker, $this->json([
            'framework' => $framework->value,
            'template' => $framework->template(),
        ]));
        $written[] = $marker;

        return array_values(array_filter($written));
    }

    public function detected(string $output): ?DocumentationFramework
    {
        $marker = $output.'/.fumadocs/framework.json';
        if (! $this->files->exists($marker)) {
            return null;
        }

        $data = json_decode($this->files->get($marker), true);
        if (! is_array($data) || ! isset($data['framework']) || ! is_string($data['framework'])) {
            return null;
        }

        return DocumentationFramework::tryFrom($data['framework']);
    }

    private function patchPackageJson(string $output): void
    {
        $path = $output.'/package.json';
        if (! $this->files->exists($path)) {
            throw new RuntimeException('Official Fumadocs creator did not produce package.json.');
        }

        $package = json_decode($this->files->get($path), true);
        if (! is_array($package)) {
            throw new RuntimeException('Generated Fumadocs package.json is invalid.');
        }

        $dependencies = isset($package['dependencies']) && is_array($package['dependencies'])
            ? $package['dependencies']
            : [];
        $scripts = isset($package['scripts']) && is_array($package['scripts'])
            ? $package['scripts']
            : [];
        $dependencies['fumadocs-openapi'] = '^11.2.2';
        $dependencies['shiki'] = '^3.0.0';
        $scripts['generate:openapi'] = 'node scripts/generate-openapi.mjs';
        ksort($dependencies);
        ksort($scripts);
        $package['dependencies'] = $dependencies;
        $package['scripts'] = $scripts;
        $this->files->put($path, $this->json($package));
    }

    private function patchMdxRegistry(FumadocsOptions $options, DocumentationFramework $framework): void
    {
        $path = $options->output.'/'.$framework->mdxRegistry();
        if ($framework === DocumentationFramework::Astro && ! $this->files->exists($path)) {
            $path = $options->output.'/src/pages/'.trim($options->baseUrl, '/').'/[...slug].astro';
        }
        if (! $this->files->exists($path)) {
            throw new RuntimeException("Fumadocs {$framework->value} MDX registry changed: [{$path}] missing.");
        }

        $content = $this->files->get($path);
        if (str_contains($content, 'ApiLink') && str_contains($content, 'OpenAPIPage')) {
            return;
        }

        if ($framework === DocumentationFramework::Astro) {
            $content = $this->replaceOnce(
                $content,
                'import defaultMdxComponents from "fumadocs-ui/mdx";',
                "import defaultMdxComponents from \"fumadocs-ui/mdx\";\n"
                    ."import { ApiLink } from \"@/components/api-link\";\n"
                    .'import { OpenAPIPage } from "@/components/api-page";',
                $path,
            );
            $content = $this->replaceOnce(
                $content,
                '<Content components={{ ...defaultMdxComponents }} />',
                '<Content components={{ ...defaultMdxComponents, ApiLink, OpenAPIPage }} />',
                $path,
            );
        } else {
            $content = $this->replaceOnce(
                $content,
                "import type { MDXComponents } from 'mdx/types';",
                "import type { MDXComponents } from 'mdx/types';\n"
                    ."import { ApiLink } from './api-link';\n"
                    ."import { OpenAPIPage } from './api-page';",
                $path,
            );
            $content = $this->replaceOnce(
                $content,
                '    ...defaultMdxComponents,',
                "    ...defaultMdxComponents,\n    ApiLink,\n    OpenAPIPage,",
                $path,
            );
        }

        $this->files->put($path, $content);
    }

    private function patchStyles(string $output, DocumentationFramework $framework): void
    {
        $path = $output.'/'.$framework->stylesheet();
        if (! $this->files->exists($path)) {
            throw new RuntimeException("Fumadocs {$framework->value} stylesheet changed: [{$path}] missing.");
        }

        $content = $this->files->get($path);
        $import = "@import 'fumadocs-openapi/css/preset.css';";
        if (! str_contains($content, $import)) {
            $content = rtrim($content)."\n".$import."\n";
            $this->files->put($path, $content);
        }
    }

    private function patchTitle(FumadocsOptions $options, DocumentationFramework $framework): void
    {
        if ($framework === DocumentationFramework::Astro) {
            $path = $options->output.'/src/components/docs.tsx';
            $content = $this->files->get($path);
            $content = preg_replace(
                "/title: '[^']*'/",
                'title: '.$this->singleQuoted($options->title),
                $content,
                1,
            ) ?? $content;
            $this->files->put($path, $content);

            return;
        }

        $shared = match ($framework) {
            DocumentationFramework::Next => 'lib/shared.ts',
            DocumentationFramework::Waku, DocumentationFramework::TanStackStart => 'src/lib/shared.ts',
            default => 'app/lib/shared.ts',
        };
        $path = $options->output.'/'.$shared;
        $content = $this->files->get($path);
        $content = preg_replace(
            "/export const appName = '[^']*';/",
            'export const appName = '.$this->singleQuoted($options->title).';',
            $content,
            1,
        ) ?? $content;
        $this->files->put($path, $content);
    }

    private function patchBaseUrl(FumadocsOptions $options, DocumentationFramework $framework): void
    {
        $base = trim($options->baseUrl, '/');
        if (
            $base === ''
            || str_contains($base, '..')
            || preg_match('#^[A-Za-z0-9._~/-]+$#', $base) !== 1
        ) {
            throw new RuntimeException("Invalid documentation base URL [{$options->baseUrl}].");
        }

        if ($framework === DocumentationFramework::Astro) {
            $source = $options->output.'/src/lib/source.ts';
            $content = $this->files->get($source);
            $content = str_replace("baseUrl: '/',", "baseUrl: '/{$base}',", $content);
            $this->files->put($source, $content);
            $this->moveRoute(
                $options->output.'/src/pages/[...slug].astro',
                $options->output.'/src/pages/'.$base.'/[...slug].astro',
            );

            return;
        }

        $shared = match ($framework) {
            DocumentationFramework::Next => 'lib/shared.ts',
            DocumentationFramework::Waku, DocumentationFramework::TanStackStart => 'src/lib/shared.ts',
            default => 'app/lib/shared.ts',
        };
        $sharedPath = $options->output.'/'.$shared;
        $content = $this->files->get($sharedPath);
        $content = preg_replace(
            "/export const docsRoute = '[^']*';/",
            "export const docsRoute = '/{$base}';",
            $content,
            1,
        ) ?? $content;
        $this->files->put($sharedPath, $content);

        if ($base === 'docs') {
            return;
        }

        match ($framework) {
            DocumentationFramework::Next => $this->moveRoute(
                $options->output.'/app/docs',
                $options->output.'/app/'.$base,
            ),
            DocumentationFramework::Waku => $this->moveRoute(
                $options->output.'/src/pages/docs',
                $options->output.'/src/pages/'.$base,
            ),
            DocumentationFramework::ReactRouter => $this->patchReactRouterRoute($options->output, $base),
            default => $this->patchTanStackRoute($options->output, $base),
        };
    }

    private function patchReactRouterRoute(string $output, string $base): void
    {
        $path = $output.'/app/routes.ts';
        $content = $this->files->get($path);
        $content = str_replace("route('docs/*',", "route('{$base}/*',", $content);
        $this->files->put($path, $content);
    }

    private function patchTanStackRoute(string $output, string $base): void
    {
        $target = $output.'/src/routes/'.$base;
        $this->moveRoute($output.'/src/routes/docs', $target);

        foreach ($this->files->allFiles($target) as $file) {
            $content = $this->files->get($file->getPathname());
            $content = str_replace("'/docs/", "'/{$base}/", $content);
            $this->files->put($file->getPathname(), $content);
        }
    }

    private function moveRoute(string $source, string $target): void
    {
        if ($source === $target || ! $this->files->exists($source)) {
            return;
        }
        if ($this->files->exists($target)) {
            return;
        }

        $this->files->ensureDirectoryExists(dirname($target));
        if (is_dir($source)) {
            $this->files->moveDirectory($source, $target);
        } else {
            $this->files->move($source, $target);
        }
    }

    private function within(string $output, string $relative): string
    {
        $relative = str_replace('\\', '/', $relative);
        if ($relative === '' || str_starts_with($relative, '/') || str_contains($relative, '../')) {
            throw new RuntimeException("Invalid integration path [{$relative}].");
        }

        return rtrim($output, '/').'/'.$relative;
    }

    /**
     * @param  array<string, string>  $replacements
     */
    private function copy(
        string $template,
        string $target,
        bool $force,
        array $replacements = [],
    ): string {
        if ($this->files->exists($target) && ! $force) {
            return '';
        }

        $source = $this->templates.'/'.$template;
        if (! $this->files->exists($source)) {
            throw new RuntimeException("Integration template [{$template}] missing.");
        }

        $content = str_replace(
            array_keys($replacements),
            array_values($replacements),
            $this->files->get($source),
        );
        $this->files->ensureDirectoryExists(dirname($target));
        $this->files->put($target, $content);

        return $target;
    }

    private function replaceOnce(string $content, string $search, string $replace, string $path): string
    {
        if (! str_contains($content, $search)) {
            throw new RuntimeException("Fumadocs template changed: integration anchor missing in [{$path}].");
        }

        $position = strpos($content, $search);
        if ($position === false) {
            throw new RuntimeException("Unable to patch [{$path}].");
        }

        return substr_replace($content, $replace, $position, strlen($search));
    }

    /**
     * @param  array<mixed>  $value
     */
    private function json(array $value): string
    {
        $json = json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            throw new RuntimeException('Unable to encode integration JSON.');
        }

        return $json."\n";
    }

    private function jsonString(string $value): string
    {
        $json = json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return $json === false ? '""' : $json;
    }

    private function singleQuoted(string $value): string
    {
        return "'".str_replace(['\\', "'"], ['\\\\', "\\'"], $value)."'";
    }
}
