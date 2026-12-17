<?php

declare(strict_types=1);

namespace Purmali\ExtensionInspector\Code;

/** The walker's view of one method body: its class, known values and the variables holding receivers. */
final class Frame
{
    /** @param array<string, Receiver> $receivers */
    public function __construct(public readonly string $class, public readonly Scope $scope, private readonly array $receivers) {}

    public function receiver(string $variable): ?Receiver
    {
        return $this->receivers[$variable] ?? null;
    }

    public function withReceiver(string $variable, Receiver $receiver): self
    {
        return new self($this->class, $this->scope, [...$this->receivers, $variable => $receiver]);
    }

    public function withValue(string $variable, Value $value): self
    {
        $receivers = $this->receivers;
        unset($receivers[$variable]);

        return new self($this->class, $this->scope->with($variable, $value), $receivers);
    }
}
