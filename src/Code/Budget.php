<?php

declare(strict_types=1);

namespace Purmali\ExtensionInspector\Code;

/**
 * How much work one phase of an inspection may do: every statement walked, helper followed and value resolved spends
 * a step. A package built to make the walk grow without end stops here instead of running for hours.
 */
final class Budget
{
    public const STEPS = 100_000;

    private int $left;

    public function __construct(private readonly int $steps = self::STEPS)
    {
        $this->left = $steps;
    }

    /** @throws BudgetExhausted */
    public function spend(): void
    {
        if (--$this->left < 0) {
            throw new BudgetExhausted('Inspection budget exhausted after '.$this->steps.' steps');
        }
    }

    public function refill(): void
    {
        $this->left = $this->steps;
    }
}
