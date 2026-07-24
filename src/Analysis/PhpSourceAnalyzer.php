<?php

declare(strict_types=1);

namespace LaravelFumadocs\Analysis;

use LaravelFumadocs\Configuration\SourceOptions;
use LaravelFumadocs\Contracts\SourceAnalyzer;
use LaravelFumadocs\Data\ApiIndex;
use LaravelFumadocs\Data\ApiMember;
use LaravelFumadocs\Data\ApiParameter;
use LaravelFumadocs\Data\ApiSymbol;
use LaravelFumadocs\Data\DocBlock;
use PhpParser\Error;
use PhpParser\Node;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\Parser;
use PhpParser\PrettyPrinter\Standard;
use Symfony\Component\Finder\Finder;
use Throwable;

final readonly class PhpSourceAnalyzer implements SourceAnalyzer
{
    public function __construct(
        private Parser $parser,
        private Standard $printer,
        private DocBlockParser $docBlocks,
        private TypeFormatter $types,
        private AttributeFormatter $attributes,
    ) {}

    public function analyze(SourceOptions $options): ApiIndex
    {
        $symbols = [];
        $warnings = [];

        foreach ($this->files($options) as $file) {
            try {
                $code = file_get_contents($file);
                if ($code === false) {
                    $warnings[] = "Unable to read {$file}";

                    continue;
                }

                $nodes = $this->parser->parse($code);
                if ($nodes === null) {
                    continue;
                }

                $traverser = new NodeTraverser;
                $traverser->addVisitor(new NameResolver);
                $nodes = $traverser->traverse($nodes);
                $finder = new NodeFinder;

                foreach ($finder->findInstanceOf($nodes, Stmt\ClassLike::class) as $node) {
                    if ($node instanceof Stmt\Class_ && $node->isAnonymous()) {
                        continue;
                    }

                    $symbol = $this->classLike($node, $this->relativePath($file, $options->root), $options);
                    if ($symbol !== null) {
                        $symbols[] = $symbol;
                    }
                }

                foreach ($finder->findInstanceOf($nodes, Stmt\Function_::class) as $node) {
                    $symbol = $this->function($node, $this->relativePath($file, $options->root), $options);
                    if ($symbol !== null) {
                        $symbols[] = $symbol;
                    }
                }
            } catch (Error $error) {
                $warnings[] = "{$file}: {$error->getMessage()}";
            } catch (Throwable $error) {
                $warnings[] = "{$file}: {$error->getMessage()}";
            }
        }

        usort(
            $symbols,
            static fn (ApiSymbol $left, ApiSymbol $right): int => strcasecmp($left->name, $right->name),
        );

        return new ApiIndex($symbols, $warnings);
    }

    /**
     * @return list<string>
     */
    private function files(SourceOptions $options): array
    {
        $files = [];

        foreach ($options->paths as $path) {
            if (! is_dir($path)) {
                continue;
            }

            $finder = (new Finder)
                ->files()
                ->in($path)
                ->name('*.php')
                ->ignoreDotFiles(true)
                ->sortByName();

            foreach ($finder as $file) {
                $pathname = $file->getRealPath();
                if ($pathname === false || $this->excluded($pathname, $options->exclude)) {
                    continue;
                }

                $files[] = $pathname;
            }
        }

        return array_values(array_unique($files));
    }

    /**
     * @param  list<string>  $patterns
     */
    private function excluded(string $file, array $patterns): bool
    {
        $normalized = str_replace('\\', '/', $file);

        foreach ($patterns as $pattern) {
            if (fnmatch($pattern, $normalized, FNM_PATHNAME) || fnmatch($pattern, $normalized)) {
                return true;
            }
        }

        return false;
    }

    private function relativePath(string $file, string $root): string
    {
        $root = rtrim(str_replace('\\', '/', $root), '/').'/';
        $file = str_replace('\\', '/', $file);

        return str_starts_with($file, $root) ? substr($file, strlen($root)) : $file;
    }

    private function classLike(Stmt\ClassLike $node, string $file, SourceOptions $options): ?ApiSymbol
    {
        if ($node->name === null) {
            return null;
        }

        $docs = $this->docBlocks->parse($node->getDocComment()?->getText());
        if ($docs->internal && ! $options->includeInternal) {
            return null;
        }

        $name = $this->resolvedName($node);
        $members = [];
        $traits = [];

        foreach ($node->stmts as $statement) {
            if ($statement instanceof Stmt\TraitUse) {
                foreach ($statement->traits as $trait) {
                    $traits[] = ltrim($trait->toString(), '\\');
                }

                continue;
            }

            foreach ($this->members($statement, $options) as $member) {
                $members[] = $member;
            }
        }

        return new ApiSymbol(
            kind: $this->classLikeKind($node),
            name: $name,
            shortName: $node->name->toString(),
            namespace: $this->namespace($name),
            modifiers: $this->classModifiers($node),
            extends: $this->extends($node),
            implements: $this->implements($node),
            traits: array_values(array_unique($traits)),
            attributes: $this->attributes->format($node->attrGroups),
            members: $members,
            parameters: [],
            returnType: null,
            docs: $docs,
            file: $file,
            line: $node->getStartLine(),
        );
    }

    private function function(Stmt\Function_ $node, string $file, SourceOptions $options): ?ApiSymbol
    {
        $docs = $this->docBlocks->parse($node->getDocComment()?->getText());
        if ($docs->internal && ! $options->includeInternal) {
            return null;
        }

        $name = $this->resolvedName($node);

        return new ApiSymbol(
            kind: 'function',
            name: $name,
            shortName: $node->name->toString(),
            namespace: $this->namespace($name),
            modifiers: $node->byRef ? ['returns-reference'] : [],
            extends: [],
            implements: [],
            traits: [],
            attributes: $this->attributes->format($node->attrGroups),
            members: [],
            parameters: $this->parameters($node, $docs),
            returnType: $this->types->format($node->returnType) ?? $docs->returnType,
            docs: $docs,
            file: $file,
            line: $node->getStartLine(),
        );
    }

    /**
     * @return list<ApiMember>
     */
    private function members(Stmt $statement, SourceOptions $options): array
    {
        if ($statement instanceof Stmt\ClassMethod) {
            $docs = $this->docBlocks->parse($statement->getDocComment()?->getText());

            return $this->includeMember($this->visibility($statement), $docs, $options)
                ? [new ApiMember(
                    kind: 'method',
                    name: $statement->name->toString(),
                    modifiers: $this->methodModifiers($statement),
                    type: $this->types->format($statement->returnType) ?? $docs->returnType,
                    default: null,
                    parameters: $this->parameters($statement, $docs),
                    attributes: $this->attributes->format($statement->attrGroups),
                    docs: $docs,
                    line: $statement->getStartLine(),
                )]
                : [];
        }

        if ($statement instanceof Stmt\Property) {
            $docs = $this->docBlocks->parse($statement->getDocComment()?->getText());
            if (! $this->includeMember($this->visibility($statement), $docs, $options)) {
                return [];
            }

            return array_values(array_map(
                fn (Stmt\PropertyProperty $property): ApiMember => new ApiMember(
                    kind: 'property',
                    name: $property->name->toString(),
                    modifiers: $this->propertyModifiers($statement),
                    type: $this->types->format($statement->type) ?? $docs->varType,
                    default: $property->default === null ? null : $this->printer->prettyPrintExpr($property->default),
                    parameters: [],
                    attributes: $this->attributes->format($statement->attrGroups),
                    docs: $docs,
                    line: $property->getStartLine(),
                ),
                $statement->props,
            ));
        }

        if ($statement instanceof Stmt\ClassConst) {
            $docs = $this->docBlocks->parse($statement->getDocComment()?->getText());
            if (! $this->includeMember($this->visibility($statement), $docs, $options)) {
                return [];
            }

            return array_values(array_map(
                fn (Node\Const_ $constant): ApiMember => new ApiMember(
                    kind: 'constant',
                    name: $constant->name->toString(),
                    modifiers: $this->constantModifiers($statement),
                    type: $this->types->format($statement->type) ?? $docs->varType,
                    default: $this->printer->prettyPrintExpr($constant->value),
                    parameters: [],
                    attributes: $this->attributes->format($statement->attrGroups),
                    docs: $docs,
                    line: $constant->getStartLine(),
                ),
                $statement->consts,
            ));
        }

        if ($statement instanceof Stmt\EnumCase) {
            $docs = $this->docBlocks->parse($statement->getDocComment()?->getText());
            if ($docs->internal && ! $options->includeInternal) {
                return [];
            }

            return [new ApiMember(
                kind: 'case',
                name: $statement->name->toString(),
                modifiers: ['public'],
                type: null,
                default: $statement->expr === null ? null : $this->printer->prettyPrintExpr($statement->expr),
                parameters: [],
                attributes: $this->attributes->format($statement->attrGroups),
                docs: $docs,
                line: $statement->getStartLine(),
            )];
        }

        return [];
    }

    private function includeMember(string $visibility, DocBlock $docs, SourceOptions $options): bool
    {
        return in_array($visibility, $options->visibility, true)
            && (! $docs->internal || $options->includeInternal);
    }

    /**
     * @return list<ApiParameter>
     */
    private function parameters(FunctionLike $node, DocBlock $docs): array
    {
        $parameters = [];

        foreach ($node->getParams() as $parameter) {
            $name = $parameter->var instanceof Node\Expr\Variable && is_string($parameter->var->name)
                ? $parameter->var->name
                : 'parameter';
            $parameters[] = new ApiParameter(
                name: $name,
                type: $this->types->format($parameter->type) ?? ($docs->parameterTypes[$name] ?? null),
                default: $parameter->default === null ? null : $this->printer->prettyPrintExpr($parameter->default),
                byReference: $parameter->byRef,
                variadic: $parameter->variadic,
                description: $docs->parameters[$name] ?? '',
            );
        }

        return $parameters;
    }

    private function resolvedName(Stmt\ClassLike|Stmt\Function_ $node): string
    {
        if (property_exists($node, 'namespacedName') && $node->namespacedName instanceof Name) {
            return ltrim($node->namespacedName->toString(), '\\');
        }

        return $node->name?->toString() ?? 'anonymous';
    }

    private function namespace(string $name): string
    {
        $position = strrpos($name, '\\');

        return $position === false ? '' : substr($name, 0, $position);
    }

    private function classLikeKind(Stmt\ClassLike $node): string
    {
        return match (true) {
            $node instanceof Stmt\Interface_ => 'interface',
            $node instanceof Stmt\Trait_ => 'trait',
            $node instanceof Stmt\Enum_ => 'enum',
            default => 'class',
        };
    }

    /**
     * @return list<string>
     */
    private function classModifiers(Stmt\ClassLike $node): array
    {
        if (! $node instanceof Stmt\Class_) {
            return [];
        }

        return array_values(array_filter([
            $node->isAbstract() ? 'abstract' : null,
            $node->isFinal() ? 'final' : null,
            $node->isReadonly() ? 'readonly' : null,
        ]));
    }

    /**
     * @return list<string>
     */
    private function extends(Stmt\ClassLike $node): array
    {
        if ($node instanceof Stmt\Class_ && $node->extends !== null) {
            return [ltrim($node->extends->toString(), '\\')];
        }

        if ($node instanceof Stmt\Interface_) {
            return array_values(array_map(
                static fn (Name $name): string => ltrim($name->toString(), '\\'),
                $node->extends,
            ));
        }

        return [];
    }

    /**
     * @return list<string>
     */
    private function implements(Stmt\ClassLike $node): array
    {
        if ($node instanceof Stmt\Class_ || $node instanceof Stmt\Enum_) {
            return array_values(array_map(
                static fn (Name $name): string => ltrim($name->toString(), '\\'),
                $node->implements,
            ));
        }

        return [];
    }

    private function visibility(Stmt\ClassMethod|Stmt\Property|Stmt\ClassConst $node): string
    {
        return match (true) {
            $node->isPrivate() => 'private',
            $node->isProtected() => 'protected',
            default => 'public',
        };
    }

    /**
     * @return list<string>
     */
    private function methodModifiers(Stmt\ClassMethod $node): array
    {
        return array_values(array_filter([
            $this->visibility($node),
            $node->isStatic() ? 'static' : null,
            $node->isAbstract() ? 'abstract' : null,
            $node->isFinal() ? 'final' : null,
            $node->byRef ? 'returns-reference' : null,
        ]));
    }

    /**
     * @return list<string>
     */
    private function propertyModifiers(Stmt\Property $node): array
    {
        return array_values(array_filter([
            $this->visibility($node),
            $node->isStatic() ? 'static' : null,
            $node->isReadonly() ? 'readonly' : null,
        ]));
    }

    /**
     * @return list<string>
     */
    private function constantModifiers(Stmt\ClassConst $node): array
    {
        return array_values(array_filter([
            $this->visibility($node),
            $node->isFinal() ? 'final' : null,
        ]));
    }
}
