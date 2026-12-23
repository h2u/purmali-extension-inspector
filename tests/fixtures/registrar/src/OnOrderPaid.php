<?php

namespace Acme\Kit;

use Purmali\Handlers\HandlerEvent;

final class OnOrderPaid extends HandlerEvent
{
    public static function eventName(): string
    {
        return 'acme.kit:OnOrderPaid';
    }

    public static function group(): string
    {
        return 'acme/kit';
    }
}
