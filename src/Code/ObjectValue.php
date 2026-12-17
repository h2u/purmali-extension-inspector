<?php

declare(strict_types=1);

namespace Purmali\ExtensionInspector\Code;

/** `new X(...)`: the class and its constructor arguments, by position and by name. */
final class ObjectValue
{
    /**
     * @param  array<int, Value>  $positional
     * @param  array<string, Value>  $named
     */
    public function __construct(public readonly string $class, private readonly array $positional, private readonly array $named) {}

    /** The argument passed at a position or by name, or null when it was not passed. */
    public function argument(int $position, string $name): ?Value
    {
        return $this->named[$name] ?? $this->positional[$position] ?? null;
    }
}
