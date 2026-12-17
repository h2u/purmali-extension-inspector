<?php

namespace Acme\Values;

use Acme\Values\Names as N;

class ColorType
{
    public function key(): string
    {
        return N::NAME;
    }

    public function label(): string
    {
        $label = 'acme/values::color';

        return $label;
    }
}
