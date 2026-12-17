<?php

declare(strict_types=1);

namespace Purmali\ExtensionInspector\Code;

/** Where an expression is read: the current class (for self/static/parent) and the variables known so far. */
final class Scope
{
    /** @param array<string, Value> $variables */
    public function __construct(public readonly ?string $class, private readonly array $variables = []) {}

    public function with(string $name, Value $value): self
    {
        return new self($this->class, [...$this->variables, $name => $value]);
    }

    public function variable(string $name): ?Value
    {
        return $this->variables[$name] ?? null;
    }
}
