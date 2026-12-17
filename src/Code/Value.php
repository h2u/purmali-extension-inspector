<?php

declare(strict_types=1);

namespace Purmali\ExtensionInspector\Code;

/** A value read from code: either known exactly or unknown. */
final class Value
{
    private function __construct(private readonly bool $known, private readonly mixed $value) {}

    public static function known(mixed $value): self
    {
        return new self(true, $value);
    }

    public static function unknown(): self
    {
        return new self(false, null);
    }

    public function isKnown(): bool
    {
        return $this->known;
    }

    /** The value; null when unknown (check isKnown() when null is meaningful). */
    public function value(): mixed
    {
        return $this->value;
    }

    /** The value when it is a string, otherwise null. */
    public function string(): ?string
    {
        return $this->known && is_string($this->value) ? $this->value : null;
    }
}
