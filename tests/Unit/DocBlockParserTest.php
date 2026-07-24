<?php

declare(strict_types=1);

use LaravelFumadocs\Analysis\DocBlockParser;

it('extracts prose and useful tags', function (): void {
    $docs = (new DocBlockParser)->parse(<<<'DOC'
/**
 * Short summary.
 *
 * Longer description.
 *
 * @param string $name The name.
 * @return string The result.
 * @throws RuntimeException On failure.
 * @see OtherClass
 * @deprecated Use something else.
 * @internal
 */
DOC);

    expect($docs->summary)->toBe('Short summary.')
        ->and($docs->description)->toBe('Longer description.')
        ->and($docs->parameters)->toBe(['name' => 'The name.'])
        ->and($docs->parameterTypes)->toBe(['name' => 'string'])
        ->and($docs->returns)->toBe('The result.')
        ->and($docs->returnType)->toBe('string')
        ->and($docs->throws)->toBe(['RuntimeException On failure.'])
        ->and($docs->see)->toBe(['OtherClass'])
        ->and($docs->deprecated)->toBe('Use something else.')
        ->and($docs->internal)->toBeTrue();
});
