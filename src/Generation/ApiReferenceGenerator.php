<?php

declare(strict_types=1);

namespace LaravelFumadocs\Generation;

use Illuminate\Filesystem\Filesystem;
use LaravelFumadocs\Data\ApiIndex;
use LaravelFumadocs\Support\SymbolPath;
use RuntimeException;

final readonly class ApiReferenceGenerator
{
    public function __construct(
        private Filesystem $files,
        private SymbolPath $paths,
        private ApiPageRenderer $renderer,
    ) {}

    public function generate(
        ApiIndex $index,
        string $output,
        string $apiDirectory,
        string $baseUrl,
        ?string $sourceUrl,
        string $sourceBranch,
    ): GenerationResult {
        $output = rtrim($output, DIRECTORY_SEPARATOR);
        $apiRoot = $this->within($output, $apiDirectory);
        $generated = [];
        $namespacePages = [];

        $this->files->ensureDirectoryExists($apiRoot);

        foreach ($index->symbols as $symbol) {
            $relative = $this->paths->relative($symbol->name).'.mdx';
            $target = $apiRoot.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relative);
            $this->files->ensureDirectoryExists(dirname($target));
            $this->files->put($target, $this->renderer->render($symbol, $sourceUrl, $sourceBranch));
            $generated[] = $target;
            $this->registerPage($namespacePages, $relative);
        }

        $indexFile = $apiRoot.DIRECTORY_SEPARATOR.'index.mdx';
        $this->files->put($indexFile, $this->indexPage($index));
        $generated[] = $indexFile;

        foreach ($this->writeMetaFiles($apiRoot, $namespacePages) as $meta) {
            $generated[] = $meta;
        }

        $symbolFile = $output.DIRECTORY_SEPARATOR.'public'.DIRECTORY_SEPARATOR.'api-symbols.json';
        $this->files->ensureDirectoryExists(dirname($symbolFile));
        $this->files->put($symbolFile, $this->symbolManifest($index, $baseUrl, $apiDirectory));
        $generated[] = $symbolFile;

        $manifest = $output.DIRECTORY_SEPARATOR.'.fumadocs'.DIRECTORY_SEPARATOR.'generated.json';
        $this->files->ensureDirectoryExists(dirname($manifest));
        $this->removeStaleFiles($manifest, $generated, $output);
        $this->files->put($manifest, $this->json([
            'generated_at' => gmdate(DATE_ATOM),
            'files' => array_map(
                static fn (string $file): string => ltrim(str_replace($output, '', $file), DIRECTORY_SEPARATOR),
                $generated,
            ),
        ]));
        $generated[] = $manifest;

        return new GenerationResult(count($index->symbols), $index->warnings, $generated);
    }

    private function within(string $output, string $relative): string
    {
        $normalized = str_replace('\\', '/', $relative);
        if ($normalized === '' || str_starts_with($normalized, '/') || str_contains($normalized, '../')) {
            throw new RuntimeException("Invalid output path [{$relative}].");
        }

        return $output.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $normalized);
    }

    /**
     * @param  array<string, list<string>>  $pages
     */
    private function registerPage(array &$pages, string $relative): void
    {
        $parts = explode('/', $relative);
        $file = (string) array_pop($parts);
        $directory = implode('/', $parts);
        $pages[$directory] ??= [];
        $pages[$directory][] = substr($file, 0, -4);

        while ($parts !== []) {
            $child = (string) array_pop($parts);
            $parent = implode('/', $parts);
            $pages[$parent] ??= [];
            if (! in_array($child, $pages[$parent], true)) {
                $pages[$parent][] = $child;
            }
        }
    }

    /**
     * @param  array<string, list<string>>  $pages
     * @return list<string>
     */
    private function writeMetaFiles(string $apiRoot, array $pages): array
    {
        $written = [];
        $pages[''] ??= [];

        foreach ($pages as $directory => $items) {
            natcasesort($items);
            $path = $directory === '' ? $apiRoot : $apiRoot.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $directory);
            $this->files->ensureDirectoryExists($path);
            $title = $directory === '' ? 'API Reference' : $this->title(basename($directory));
            $data = [
                'title' => $title,
                'pages' => $directory === '' ? ['index', ...array_values($items)] : array_values($items),
            ];
            if ($directory === '') {
                $data['description'] = 'Generated PHP API documentation.';
                $data['root'] = true;
            }

            $target = $path.DIRECTORY_SEPARATOR.'meta.json';
            $this->files->put($target, $this->json($data));
            $written[] = $target;
        }

        return $written;
    }

    private function title(string $slug): string
    {
        return ucwords(str_replace(['-', '_'], ' ', $slug));
    }

    private function indexPage(ApiIndex $index): string
    {
        /** @var array<string, int> $counts */
        $counts = [];
        foreach ($index->symbols as $symbol) {
            $counts[$symbol->kind] = ($counts[$symbol->kind] ?? 0) + 1;
        }
        ksort($counts);
        $lines = [
            '---',
            'title: "API Reference"',
            'description: "Generated PHP symbols and signatures."',
            '---',
            '',
            '# API Reference',
            '',
            'Generated from the current PHP source tree.',
            '',
            '| Kind | Count |',
            '| --- | ---: |',
        ];

        foreach ($counts as $kind => $count) {
            $lines[] = '| '.ucfirst($kind).' | '.$count.' |';
        }

        $lines[] = '';

        return implode("\n", $lines);
    }

    private function symbolManifest(ApiIndex $index, string $baseUrl, string $apiDirectory): string
    {
        $symbols = [];
        foreach ($index->symbols as $symbol) {
            $symbols[$symbol->name] = [
                'url' => $this->paths->url($baseUrl, $apiDirectory, $symbol->name),
                'kind' => $symbol->kind,
                'label' => $symbol->shortName,
            ];
        }
        ksort($symbols, SORT_NATURAL | SORT_FLAG_CASE);

        return $this->json(['symbols' => $symbols]);
    }

    /**
     * @param  array<string, mixed>  $value
     */
    private function json(array $value): string
    {
        $json = json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            throw new RuntimeException('Unable to encode generated JSON.');
        }

        return $json."\n";
    }

    /**
     * @param  list<string>  $generated
     */
    private function removeStaleFiles(string $manifest, array $generated, string $output): void
    {
        if (! $this->files->exists($manifest)) {
            return;
        }

        $decoded = json_decode($this->files->get($manifest), true);
        if (! is_array($decoded) || ! isset($decoded['files']) || ! is_array($decoded['files'])) {
            return;
        }

        $current = array_flip($generated);
        foreach ($decoded['files'] as $relative) {
            if (! is_string($relative)) {
                continue;
            }

            $file = $this->within($output, $relative);
            if (! isset($current[$file]) && $this->files->isFile($file)) {
                $this->files->delete($file);
            }
        }
    }
}
