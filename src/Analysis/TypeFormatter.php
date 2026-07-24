<?php

declare(strict_types=1);

namespace LaravelFumadocs\Analysis;

use PhpParser\Node;
use PhpParser\Node\Identifier;
use PhpParser\Node\IntersectionType;
use PhpParser\Node\Name;
use PhpParser\Node\NullableType;
use PhpParser\Node\UnionType;

final class TypeFormatter
{
    public function format(Node|string|null $type): ?string
    {
        if ($type === null) {
            return null;
        }

        if (is_string($type)) {
            return $type;
        }

        if ($type instanceof Identifier) {
            return $type->name;
        }

        if ($type instanceof Name) {
            return ltrim($type->toString(), '\\');
        }

        if ($type instanceof NullableType) {
            return '?'.$this->format($type->type);
        }

        if ($type instanceof UnionType) {
            return implode('|', array_map($this->format(...), $type->types));
        }

        if ($type instanceof IntersectionType) {
            return implode('&', array_map($this->format(...), $type->types));
        }

        return null;
    }
}
