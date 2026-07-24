<?php

declare(strict_types=1);

namespace Acme\Demo;

use Countable;

interface Identifiable
{
    public function id(): string;
}

trait HasIdentity
{
    public function id(): string
    {
        return 'id';
    }
}

abstract readonly class BaseWidget {}

/** @internal */
#[\Attribute]
final readonly class Example
{
    public function __construct(public string $name) {}
}

/**
 * A documented widget.
 *
 * Widgets demonstrate rich PHP API extraction.
 *
 * @see WidgetState
 */
#[\Attribute]
final readonly class Widget extends BaseWidget implements Countable, Identifiable
{
    use HasIdentity;

    /** Widget type. */
    public const string KIND = 'widget';

    /** Display name. */
    protected string $name;

    private string $secret;

    public function __construct(string $name = 'default')
    {
        $this->name = $name;
        $this->secret = '';
    }

    /**
     * Find a widget.
     *
     * Returns the located widget when one exists.
     *
     * @param  string  $id  External identifier.
     * @return self|null Located widget.
     *
     * @throws \RuntimeException When lookup fails.
     */
    #[Example('lookup')]
    public static function find(string $id, bool $fresh = false): ?self
    {
        if ($id === '') {
            throw new \RuntimeException('Missing identifier.');
        }

        return $fresh ? new self($id) : null;
    }

    /** @internal */
    public function hidden(): void {}

    public function count(): int
    {
        return 1;
    }

    public function revealSecret(): string
    {
        return $this->secret;
    }
}

enum WidgetState: string
{
    /** Ready for use. */
    case Ready = 'ready';
}

/**
 * Format a widget.
 *
 * @param  Widget  $widget  Widget to format.
 */
function format_widget(Widget $widget): string
{
    return $widget->id();
}

/** @internal */
function internal_helper(): void {}
