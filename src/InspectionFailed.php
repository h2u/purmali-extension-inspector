<?php

declare(strict_types=1);

namespace Purmali\ExtensionInspector;

/** The package cannot be inspected at all: the source or its extension.json is unreadable. */
final class InspectionFailed extends \RuntimeException
{
    public function __construct(public readonly string $reason, string $detail = '')
    {
        parent::__construct($detail === '' ? $reason : $reason.': '.$detail);
    }
}
