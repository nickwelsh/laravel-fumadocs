<?php

declare(strict_types=1);

namespace LaravelFumadocs\Generation;

use LaravelFumadocs\Data\ApiMember;
use LaravelFumadocs\Data\ApiParameter;
use LaravelFumadocs\Data\ApiSymbol;
use LaravelFumadocs\Support\Mdx;

final readonly class ApiPageRenderer
{
    public function __construct(private Mdx $mdx) {}

    public function render(ApiSymbol $symbol, ?string $sourceUrl, string $sourceBranch): string
    {
        $summary = $symbol->docs->summary !== '' ? $symbol->docs->summary : "{$symbol->kind} {$symbol->name}";
        $lines = [
            '---',
            'title: '.$this->mdx->frontmatter($symbol->shortName),
            'description: '.$this->mdx->frontmatter($summary),
            '---',
            '',
            '# '.$this->mdx->heading($symbol->shortName),
            '',
            '`'.$this->mdx->code($symbol->name).'`',
            '',
        ];

        if ($symbol->docs->deprecated !== null) {
            $message = $symbol->docs->deprecated === '' ? 'This API is deprecated.' : $symbol->docs->deprecated;
            $lines[] = '> **Deprecated:** '.$this->mdx->text($message);
            $lines[] = '';
        }

        if ($symbol->docs->summary !== '') {
            $lines[] = $this->mdx->text($symbol->docs->summary);
            $lines[] = '';
        }
        if ($symbol->docs->description !== '') {
            $lines[] = $this->mdx->text($symbol->docs->description);
            $lines[] = '';
        }

        $lines[] = '```php';
        $lines[] = $this->declaration($symbol);
        $lines[] = '```';
        $lines[] = '';

        $relations = [
            'Extends' => $symbol->extends,
            'Implements' => $symbol->implements,
            'Uses' => $symbol->traits,
        ];
        foreach ($relations as $label => $items) {
            if ($items === []) {
                continue;
            }

            $links = array_map(
                fn (string $item): string => '<ApiLink symbol="'.$this->mdx->attribute($item).'" />',
                $items,
            );
            $lines[] = "**{$label}:** ".implode(', ', $links);
            $lines[] = '';
        }

        if ($symbol->attributes !== []) {
            $lines[] = '**Attributes:** '.implode(', ', array_map(
                fn (string $attribute): string => '`'.$this->mdx->code($attribute).'`',
                $symbol->attributes,
            ));
            $lines[] = '';
        }

        if ($symbol->kind === 'function') {
            $this->appendParameters($lines, $symbol->parameters);
            $this->appendReturnAndThrows($lines, $symbol->returnType, $symbol->docs->returns, $symbol->docs->throws);
        } else {
            $groups = [
                'Constants' => 'constant',
                'Cases' => 'case',
                'Properties' => 'property',
                'Methods' => 'method',
            ];
            foreach ($groups as $heading => $kind) {
                $members = array_values(array_filter(
                    $symbol->members,
                    static fn (ApiMember $member): bool => $member->kind === $kind,
                ));
                if ($members !== []) {
                    $this->appendMembers($lines, $heading, $members);
                }
            }
        }

        $lines[] = '## Source';
        $lines[] = '';
        $label = $symbol->file.':'.$symbol->line;
        $lines[] = $sourceUrl === null
            ? '`'.$this->mdx->code($label).'`'
            : '['.$this->mdx->text($label).']('.$this->sourceLink($sourceUrl, $sourceBranch, $symbol->file, $symbol->line).')';
        $lines[] = '';

        return implode("\n", $lines);
    }

    private function declaration(ApiSymbol $symbol): string
    {
        if ($symbol->kind === 'function') {
            return 'function '.$symbol->shortName.'('.$this->parameterSignature($symbol->parameters).')'
                .($symbol->returnType === null ? '' : ': '.$symbol->returnType);
        }

        $declaration = trim(implode(' ', [...$symbol->modifiers, $symbol->kind, $symbol->shortName]));
        if ($symbol->extends !== []) {
            $declaration .= ' extends '.implode(', ', $symbol->extends);
        }
        if ($symbol->implements !== []) {
            $declaration .= ' implements '.implode(', ', $symbol->implements);
        }

        return $declaration;
    }

    /**
     * @param  list<ApiMember>  $members
     * @param  list<string>  $lines
     */
    private function appendMembers(array &$lines, string $heading, array $members): void
    {
        $lines[] = '## '.$heading;
        $lines[] = '';

        foreach ($members as $member) {
            $lines[] = '### '.$this->mdx->heading($member->name);
            $lines[] = '';
            if ($member->docs->deprecated !== null) {
                $lines[] = '> **Deprecated:** '.$this->mdx->text(
                    $member->docs->deprecated === '' ? 'This API is deprecated.' : $member->docs->deprecated,
                );
                $lines[] = '';
            }
            if ($member->docs->summary !== '') {
                $lines[] = $this->mdx->text($member->docs->summary);
                $lines[] = '';
            }
            if ($member->docs->description !== '') {
                $lines[] = $this->mdx->text($member->docs->description);
                $lines[] = '';
            }
            $lines[] = '```php';
            $lines[] = $this->memberSignature($member);
            $lines[] = '```';
            $lines[] = '';

            if ($member->attributes !== []) {
                $lines[] = '**Attributes:** '.implode(', ', array_map(
                    fn (string $attribute): string => '`'.$this->mdx->code($attribute).'`',
                    $member->attributes,
                ));
                $lines[] = '';
            }

            $this->appendParameters($lines, $member->parameters);
            $this->appendReturnAndThrows(
                $lines,
                $member->type,
                $member->docs->returns,
                $member->docs->throws,
            );
        }
    }

    private function memberSignature(ApiMember $member): string
    {
        $prefix = implode(' ', $member->modifiers);
        $prefix = $prefix === '' ? '' : $prefix.' ';

        if ($member->kind === 'method') {
            return $prefix.'function '.$member->name.'('.$this->parameterSignature($member->parameters).')'
                .($member->type === null ? '' : ': '.$member->type);
        }

        if ($member->kind === 'property') {
            return $prefix.($member->type === null ? '' : $member->type.' ')
                .'$'.$member->name.($member->default === null ? '' : ' = '.$member->default).';';
        }

        if ($member->kind === 'case') {
            return 'case '.$member->name.($member->default === null ? '' : ' = '.$member->default).';';
        }

        return $prefix.'const '.($member->type === null ? '' : $member->type.' ')
            .$member->name.' = '.$member->default.';';
    }

    /**
     * @param  list<ApiParameter>  $parameters
     */
    private function parameterSignature(array $parameters): string
    {
        return implode(', ', array_map(
            static function (ApiParameter $parameter): string {
                $signature = $parameter->type === null ? '' : $parameter->type.' ';
                $signature .= $parameter->byReference ? '&' : '';
                $signature .= $parameter->variadic ? '...' : '';
                $signature .= '$'.$parameter->name;

                return $signature.($parameter->default === null ? '' : ' = '.$parameter->default);
            },
            $parameters,
        ));
    }

    /**
     * @param  list<string>  $lines
     * @param  list<ApiParameter>  $parameters
     */
    private function appendParameters(array &$lines, array $parameters): void
    {
        if ($parameters === []) {
            return;
        }

        $lines[] = '| Parameter | Type | Description |';
        $lines[] = '| --- | --- | --- |';
        foreach ($parameters as $parameter) {
            $name = ($parameter->variadic ? '...' : '').'$'.$parameter->name;
            $lines[] = '| `'.$this->mdx->code($name).'` | `'
                .$this->mdx->code($parameter->type ?? 'mixed').'` | '
                .$this->mdx->text($parameter->description).' |';
        }
        $lines[] = '';
    }

    /**
     * @param  list<string>  $lines
     * @param  list<string>  $throws
     */
    private function appendReturnAndThrows(
        array &$lines,
        ?string $type,
        ?string $returnDescription,
        array $throws,
    ): void {
        if ($type !== null || $returnDescription !== null) {
            $lines[] = '**Returns:** `'.$this->mdx->code($type ?? 'mixed').'`'
                .($returnDescription === null || $returnDescription === '' ? '' : ' — '.$this->mdx->text($returnDescription));
            $lines[] = '';
        }

        if ($throws !== []) {
            $lines[] = '**Throws:**';
            $lines[] = '';
            foreach ($throws as $throw) {
                $lines[] = '- `'.$this->mdx->code($throw).'`';
            }
            $lines[] = '';
        }
    }

    private function sourceLink(string $sourceUrl, string $branch, string $file, int $line): string
    {
        $base = rtrim(str_replace('{branch}', rawurlencode($branch), $sourceUrl), '/');

        return $base.'/'.str_replace('%2F', '/', rawurlencode($file)).'#L'.$line;
    }
}
