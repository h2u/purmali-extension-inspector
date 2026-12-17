<?php

declare(strict_types=1);

namespace Purmali\ExtensionInspector\Code;

/**
 * The walker's view of one method body: the class `$this` is an instance of, known values, the variables holding
 * receivers, and the variables that may be references (their value is never trusted again).
 */
final class Frame
{
    /**
     * @param  array<string, Receiver>  $receivers
     * @param  array<string, true>  $aliases
     */
    public function __construct(public readonly string $class, public readonly Scope $scope, private readonly array $receivers, private readonly array $aliases = []) {}

    public function receiver(string $variable): ?Receiver
    {
        return $this->receivers[$variable] ?? null;
    }

    public function withReceiver(string $variable, Receiver $receiver): self
    {
        return new self($this->class, $this->scope, [...$this->receivers, $variable => $receiver], $this->aliases);
    }

    public function withValue(string $variable, Value $value): self
    {
        $receivers = $this->receivers;
        unset($receivers[$variable]);

        return new self($this->class, $this->scope->with($variable, isset($this->aliases[$variable]) ? Value::unknown() : $value), $receivers, $this->aliases);
    }

    /** Applies what a statement changed without the walker following it. */
    public function after(Writes $writes): self
    {
        $frame = $this;
        foreach ($writes->aliased() as $variable) {
            $frame = new self($frame->class, $frame->scope, $frame->receivers, [...$frame->aliases, $variable => true]);
        }
        foreach ($writes->all() ? [...$this->scope->names(), ...array_keys($this->receivers)] : $writes->aliased() as $variable) {
            $frame = $frame->withValue((string) $variable, Value::unknown());
        }
        // A forgotten value is no longer trusted; a registrar or builder passed along stays the object it was.
        foreach ($writes->forgotten() as $variable) {
            $frame = new self($frame->class, $frame->scope->with($variable, Value::unknown()), $frame->receivers, $frame->aliases);
        }

        return $frame;
    }
}
