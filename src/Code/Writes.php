<?php

declare(strict_types=1);

namespace Purmali\ExtensionInspector\Code;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Stmt;

/**
 * The variables a statement or expression may change in ways the walker does not follow: compound assignment,
 * destructuring, increments, `unset`, references, arguments passed by reference, and every assignment the caller does
 * not model itself. After such a change the walker no longer trusts the variable's value, so it never reports an id
 * built from a stale one. Closure bodies are skipped: they have their own variables.
 */
final class Writes
{
    /** @var array<string, true> */
    private array $forget = [];

    /** @var array<string, true> */
    private array $alias = [];

    private bool $all = false;

    /**
     * @param  \Closure(Expr\CallLike): ?list<array{name: string, byRef: bool, variadic: bool}>  $parameters  the parameters of
     *                                                                                                        a call's target, or null when unknown (then every variable argument may change)
     */
    private function __construct(private readonly ?Expr\Assign $modelled, private readonly \Closure $parameters) {}

    /**
     * @param  Node|array<Node>  $nodes
     * @param  \Closure(Expr\CallLike): ?list<array{name: string, byRef: bool, variadic: bool}>  $parameters
     */
    public static function of(Node|array $nodes, ?Expr\Assign $modelled, \Closure $parameters): self
    {
        $writes = new self($modelled, $parameters);
        foreach (is_array($nodes) ? $nodes : [$nodes] as $node) {
            $writes->visit($node);
        }

        return $writes;
    }

    /** @return list<string> variables whose value may have changed */
    public function forgotten(): array
    {
        return array_map('strval', array_keys($this->forget));
    }

    /** @return list<string> variables that may now be references, changed later by writes to another name */
    public function aliased(): array
    {
        return array_map('strval', array_keys($this->alias));
    }

    /** Whether any variable may have changed (`extract()`, variable variables). */
    public function all(): bool
    {
        return $this->all;
    }

    private function visit(Node $node): void
    {
        if ($node instanceof Expr\ArrowFunction || $node instanceof Stmt\ClassLike || $node instanceof Stmt\Function_) {
            return;
        }
        if ($node instanceof Expr\Closure) {
            foreach ($node->uses as $use) {
                $use->byRef && $this->mark($use->var, $this->alias);
            }

            return;
        }
        $this->record($node);
        foreach ($node->getSubNodeNames() as $name) {
            $child = $node->$name;
            foreach (is_array($child) ? $child : [$child] as $item) {
                if ($item instanceof Node) {
                    $this->visit($item);
                }
            }
        }
    }

    private function record(Node $node): void
    {
        match (true) {
            $node instanceof Expr\Assign => $node === $this->modelled || $this->mark($node->var, $this->forget),
            $node instanceof Expr\AssignOp, $node instanceof Expr\PreInc, $node instanceof Expr\PostInc,
            $node instanceof Expr\PreDec, $node instanceof Expr\PostDec => $this->mark($node->var, $this->forget),
            $node instanceof Expr\AssignRef => $this->reference($node),
            $node instanceof Stmt\Unset_ => array_map(fn (Expr $var) => $this->mark($var, $this->forget), $node->vars),
            $node instanceof Stmt\Global_ => array_map(fn (Expr $var) => $this->mark($var, $this->alias), $node->vars),
            $node instanceof Stmt\Static_ => array_map(fn (Node\StaticVar $var) => $this->mark($var->var, $this->alias), $node->vars),
            $node instanceof Stmt\Foreach_ => $this->foreach($node),
            $node instanceof Expr\CallLike => $this->call($node),
            default => null,
        };
    }

    private function reference(Expr\AssignRef $assign): void
    {
        $this->mark($assign->var, $this->alias);
        $this->mark($assign->expr, $this->alias);
    }

    private function foreach(Stmt\Foreach_ $loop): void
    {
        if ($loop->byRef) {
            $this->mark($loop->valueVar, $this->alias);
        } else {
            $this->mark($loop->valueVar, $this->forget);
        }
        $loop->keyVar === null || $this->mark($loop->keyVar, $this->forget);
    }

    private function call(Expr\CallLike $call): void
    {
        if ($call instanceof Expr\FuncCall && $call->name instanceof Node\Name && in_array($call->name->toLowerString(), ['extract', 'parse_str'], true)) {
            $this->all = true;
        }
        if ($call->isFirstClassCallable()) {
            return;
        }
        $parameters = ($this->parameters)($call);
        $variadic = null;
        $byName = [];
        foreach ($parameters ?? [] as $parameter) {
            $byName[$parameter['name']] = $parameter;
            $parameter['variadic'] && $variadic = $parameter;
        }
        foreach ($call->getArgs() as $position => $arg) {
            $parameter = $arg->name !== null ? ($byName[$arg->name->toString()] ?? $variadic) : ($parameters[$position] ?? $variadic);
            if ($parameters === null || $arg->byRef || ($parameter !== null && $parameter['byRef'])) {
                $this->mark($arg->value, $this->forget);
            }
        }
    }

    /** @param array<string, true> $into */
    private function mark(Expr $target, array &$into): true
    {
        if ($target instanceof Expr\List_ || $target instanceof Expr\Array_) {
            foreach ($target->items as $item) {
                $item === null || $this->mark($item->value, $into);
            }

            return true;
        }
        while ($target instanceof Expr\ArrayDimFetch || $target instanceof Expr\PropertyFetch || $target instanceof Expr\NullsafePropertyFetch || $target instanceof Expr\StaticPropertyFetch) {
            if ($target instanceof Expr\StaticPropertyFetch) {
                return true;
            }
            $target = $target->var;
        }
        if ($target instanceof Expr\Variable) {
            if (is_string($target->name)) {
                $target->name === 'this' || $into[$target->name] = true;
            } else {
                $this->all = true;
            }
        }

        return true;
    }
}
