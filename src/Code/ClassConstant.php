<?php

declare(strict_types=1);

namespace Purmali\ExtensionInspector\Code;

/** A constant or enum case of a class outside the package, such as a CMS enum: known by name only. */
final class ClassConstant
{
    public function __construct(public readonly string $class, public readonly string $name) {}
}
