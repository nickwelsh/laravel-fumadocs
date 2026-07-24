<?php

declare(strict_types=1);

namespace LaravelFumadocs\Analysis;

use PhpParser\Node\AttributeGroup;
use PhpParser\PrettyPrinter\Standard;

final readonly class AttributeFormatter
{
    public function __construct(private Standard $printer) {}

    /**
     * @param  array<array-key, AttributeGroup>  $groups
     * @return list<string>
     */
    public function format(array $groups): array
    {
        $attributes = [];

        foreach ($groups as $group) {
            foreach ($group->attrs as $attribute) {
                $arguments = [];
                foreach ($attribute->args as $argument) {
                    $value = $this->printer->prettyPrintExpr($argument->value);
                    $arguments[] = $argument->name === null
                        ? $value
                        : $argument->name->toString().': '.$value;
                }

                $attributes[] = ltrim($attribute->name->toString(), '\\')
                    .($arguments === [] ? '' : '('.implode(', ', $arguments).')');
            }
        }

        return $attributes;
    }
}
