<?php

declare(strict_types=1);

namespace Purmali\ExtensionInspector\Code;

use PhpParser\Node\Stmt\ClassLike;

/** A class, interface, trait or enum of the package, parsed with names resolved to fully qualified ones. */
final class LocatedClass
{
    public function __construct(public readonly string $name, public readonly ClassLike $node, public readonly string $path) {}
}
