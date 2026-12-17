<?php

declare(strict_types=1);

namespace Purmali\ExtensionInspector\Code;

/** A value in the walked code that is a registrar or one of its builders, with what its creation passed on. */
final class Receiver
{
    /** @param array<string, Value> $context arguments later rules need, such as the `point` of `point('x')` */
    public function __construct(public readonly string $name, public readonly array $context = []) {}
}
