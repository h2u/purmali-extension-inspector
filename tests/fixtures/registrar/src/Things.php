<?php

namespace Acme\Kit;

final class Things
{
    public function key(): string { return 'acme.thing'; }

    public function labelKey(): string { return 'acme/kit::thing'; }

    public function label(): string { return 'acme/kit::orders'; }

    public function id(): string { return 'acme.kit:docs'; }
}
