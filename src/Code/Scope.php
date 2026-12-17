<?php

declare(strict_types=1);

namespace Purmali\ExtensionInspector\Code;

/**
 * Where an expression is read: the class that declares the code (for `self` and `parent`), the class it was called on
 * (for `static`, which may be a subclass) and the variables known so far.
 */
final class Scope
{
    public readonly ?string $static;

    /** @param array<string, Value> $variables */
    public function __construct(public readonly ?string $class, private readonly array $variables = [], ?string $static = null)
    {
        $this->static = $static ?? $class;
    }

    public function with(string $name, Value $value): self
    {
        return new self($this->class, [...$this->variables, $name => $value], $this->static);
    }

    public function variable(string $name): ?Value
    {
        return $this->variables[$name] ?? null;
    }

    /** @return list<string> */
    public function names(): array
    {
        return array_map('strval', array_keys($this->variables));
    }
}
