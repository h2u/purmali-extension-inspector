<?php

declare(strict_types=1);

namespace Purmali\ExtensionInspector\Code;

/** The inspection did more work than {@see Budget} allows; the phase that threw is treated as not read. */
final class BudgetExhausted extends \RuntimeException {}
