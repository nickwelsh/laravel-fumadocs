<?php

declare(strict_types=1);

use LaravelFumadocs\Analysis\AttributeFormatter;
use LaravelFumadocs\Analysis\DocBlockParser;
use LaravelFumadocs\Analysis\PhpSourceAnalyzer;
use LaravelFumadocs\Analysis\TypeFormatter;
use LaravelFumadocs\Configuration\SourceOptions;
use LaravelFumadocs\Data\ApiMember;
use LaravelFumadocs\Data\ApiSymbol;
use PhpParser\ParserFactory;
use PhpParser\PrettyPrinter\Standard;

function sourceAnalyzer(): PhpSourceAnalyzer
{
    $printer = new Standard;

    return new PhpSourceAnalyzer(
        (new ParserFactory)->createForNewestSupportedVersion(),
        $printer,
        new DocBlockParser,
        new TypeFormatter,
        new AttributeFormatter($printer),
    );
}

it('extracts PHP APIs without loading source files', function (): void {
    $root = dirname(__DIR__);
    $index = sourceAnalyzer()->analyze(new SourceOptions(
        root: $root,
        paths: [$root.'/Fixtures/source'],
        exclude: [],
        visibility: ['public', 'protected'],
        includeInternal: false,
    ));

    expect($index->warnings)->toBe([])
        ->and($index->symbols)->toHaveCount(6);

    $widget = $index->keyed()->get('Acme\Demo\Widget');
    expect($widget)->toBeInstanceOf(ApiSymbol::class);
    if (! $widget instanceof ApiSymbol) {
        throw new RuntimeException('Widget symbol missing.');
    }

    expect($widget->kind)->toBe('class')
        ->and($widget->modifiers)->toBe(['final', 'readonly'])
        ->and($widget->extends)->toBe(['Acme\Demo\BaseWidget'])
        ->and($widget->implements)->toBe(['Countable', 'Acme\Demo\Identifiable'])
        ->and($widget->traits)->toBe(['Acme\Demo\HasIdentity'])
        ->and($widget->attributes)->toBe(['Attribute']);

    $members = collect($widget->members)->keyBy('name');
    $find = $members->get('find');
    expect($members->keys()->all())->toContain('KIND', 'name', '__construct', 'find', 'count')
        ->and($members->has('secret'))->toBeFalse()
        ->and($members->has('hidden'))->toBeFalse()
        ->and($find)->toBeInstanceOf(ApiMember::class);
    if (! $find instanceof ApiMember) {
        throw new RuntimeException('Find method missing.');
    }
    expect($find->type)->toBe('?self')
        ->and($find->parameters[0]->description)->toBe('External identifier.')
        ->and($find->attributes)->toBe(["Acme\Demo\Example('lookup')"]);

    expect($index->keyed()->has('Acme\Demo\internal_helper'))->toBeFalse();
});

it('can include private and internal APIs', function (): void {
    $root = dirname(__DIR__);
    $index = sourceAnalyzer()->analyze(new SourceOptions(
        root: $root,
        paths: [$root.'/Fixtures/source'],
        exclude: [],
        visibility: ['public', 'protected', 'private'],
        includeInternal: true,
    ));

    $widget = $index->keyed()->get('Acme\Demo\Widget');
    expect($widget)->toBeInstanceOf(ApiSymbol::class);
    if (! $widget instanceof ApiSymbol) {
        throw new RuntimeException('Widget symbol missing.');
    }
    $members = collect($widget->members)->keyBy('name');

    expect($members->keys()->all())->toContain('secret', 'hidden')
        ->and($index->keyed()->has('Acme\Demo\internal_helper'))->toBeTrue();
});
