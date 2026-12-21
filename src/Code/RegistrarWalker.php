<?php

declare(strict_types=1);

namespace Purmali\ExtensionInspector\Code;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\ArgPlaceholder;
use PhpParser\Node\Expr;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt;
use PhpParser\Node\VariadicPlaceholder;
use Purmali\ExtensionInspector\Output\ManifestBuilder;
use Purmali\ExtensionInspector\Vocabulary;

/**
 * Walks the entry class's `register()` in order and turns calls on the registrar and its builders into entries,
 * following builders kept in variables, fluent chains, `foreach` over literal arrays, and calls into package classes
 * that receive a registrar or builder (`$this->pages($package)`, `(new Elements)($package->elements())`). Nothing runs.
 */
final class RegistrarWalker
{
    private const MAX_DEPTH = 8;

    /** @var list<string> class::method currently walked, to stop recursion */
    private array $stack = [];

    private ?string $firstPageLabel = null;

    private bool $pages = false;

    private readonly Budget $budget;

    public function __construct(private readonly ClassLocator $classes, private readonly ValueResolver $resolver, ?Budget $budget = null)
    {
        $this->budget = $budget ?? new Budget;
    }

    /**
     * @param  array<string, mixed>  $manifest
     * @return string|null why the entry class could not be walked, or null when it was
     */
    public function walk(string $entry, string $package, array $manifest, ManifestBuilder $out): ?string
    {
        $located = $this->classes->find($entry);
        if ($located === null) {
            $errors = $this->classes->errors();

            return $errors === [] ? 'Entry class '.$entry.' was not found' : end($errors);
        }
        $method = $located->node->getMethod('register');
        if ($method === null || $method->params === [] || ! $method->params[0]->var instanceof Expr\Variable || ! is_string($method->params[0]->var->name)) {
            return 'Entry class '.$entry.' has no register() method';
        }
        $frame = new Frame($located->name, new Scope($located->name), [$method->params[0]->var->name => new Receiver('PackageRegistrar')]);
        $this->stack = [$entry.'::register'];
        $this->statements($method->stmts ?? [], $frame, $package, $out);
        if ($this->pages) {
            $label = is_string($manifest['label'] ?? null) ? $manifest['label'] : $this->firstPageLabel;
            $out->add('navigation_group', $package.'/Menu', $label === null ? [] : ['label' => $label]);
            $out->add('settings_page', $package);
        }

        return null;
    }

    /** @param array<Stmt> $stmts */
    private function statements(array $stmts, Frame $frame, string $package, ManifestBuilder $out): Frame
    {
        foreach ($stmts as $stmt) {
            $frame = $this->statement($stmt, $frame, $package, $out);
        }

        return $frame;
    }

    /** Walks one statement, then forgets every variable it changed in a way the walk does not follow. */
    private function statement(Stmt $stmt, Frame $frame, string $package, ManifestBuilder $out): Frame
    {
        $this->budget->spend();
        $expr = $stmt instanceof Stmt\Expression || $stmt instanceof Stmt\Return_ ? $stmt->expr : null;
        $modelled = $expr instanceof Expr\Assign && $expr->var instanceof Expr\Variable && is_string($expr->var->name) ? $expr : null;

        return $this->effects($stmt, $frame, $package, $out)->after(Writes::of($stmt, $modelled, $this->parameters($frame)));
    }

    private function effects(Stmt $stmt, Frame $frame, string $package, ManifestBuilder $out): Frame
    {
        switch (true) {
            case $stmt instanceof Stmt\Expression:
                return $this->expression($stmt->expr, $frame, $package, $out)[1];
            case $stmt instanceof Stmt\Return_:
                return $stmt->expr === null ? $frame : $this->expression($stmt->expr, $frame, $package, $out)[1];
            case $stmt instanceof Stmt\Foreach_:
                return $this->loop($stmt, $frame, $package, $out);
            case $stmt instanceof Stmt\If_:
                $this->statements($stmt->stmts, $frame, $package, $out);
                foreach ($stmt->elseifs as $elseif) {
                    $this->statements($elseif->stmts, $frame, $package, $out);
                }
                $this->statements($stmt->else->stmts ?? [], $frame, $package, $out);

                return $frame;
            case $stmt instanceof Stmt\TryCatch:
                $this->statements($stmt->stmts, $frame, $package, $out);
                foreach ($stmt->catches as $catch) {
                    $this->statements($catch->stmts, $frame, $package, $out);
                }
                $this->statements($stmt->finally->stmts ?? [], $frame, $package, $out);

                return $frame;
            case $stmt instanceof Stmt\Block:
                $this->statements($stmt->stmts, $frame, $package, $out);

                return $frame;
            case $stmt instanceof Stmt\For_ || $stmt instanceof Stmt\While_ || $stmt instanceof Stmt\Do_:
                // A later pass may see values an earlier one assigned, so the loop's own writes are unknown from the start.
                $this->statements($stmt->stmts, $frame->after(Writes::of($stmt, null, $this->parameters($frame))), $package, $out);

                return $frame;
            case $stmt instanceof Stmt\Switch_:
                foreach ($stmt->cases as $case) {
                    $this->statements($case->stmts, $frame, $package, $out);
                }

                return $frame;
            default:
                return $frame;
        }
    }

    private function loop(Stmt\Foreach_ $loop, Frame $frame, string $package, ManifestBuilder $out): Frame
    {
        $items = $this->resolver->resolve($loop->expr, $frame->scope);
        $frame = $frame->after(Writes::of($loop->stmts, null, $this->parameters($frame)));
        $valueVar = $loop->valueVar instanceof Expr\Variable && is_string($loop->valueVar->name) ? $loop->valueVar->name : null;
        $keyVar = $loop->keyVar instanceof Expr\Variable && is_string($loop->keyVar->name) ? $loop->keyVar->name : null;
        if (! $items->isKnown() || ! is_array($items->value()) || $valueVar === null) {
            $unknown = $valueVar === null ? $frame : $frame->withValue($valueVar, Value::unknown());
            $this->statements($loop->stmts, $keyVar === null ? $unknown : $unknown->withValue($keyVar, Value::unknown()), $package, $out);

            return $frame;
        }
        foreach ($items->value() as $key => $item) {
            $iteration = $frame->withValue($valueVar, Value::known($item));
            $this->statements($loop->stmts, $keyVar === null ? $iteration : $iteration->withValue($keyVar, Value::known($key)), $package, $out);
        }

        return $frame;
    }

    /**
     * Applies an expression's effects and tells what it evaluates to when that is a registrar or builder.
     *
     * @return array{0: ?Receiver, 1: Frame}
     */
    private function expression(Expr $expr, Frame $frame, string $package, ManifestBuilder $out): array
    {
        if ($expr instanceof Expr\Assign && $expr->var instanceof Expr\Variable && is_string($expr->var->name)) {
            [$receiver, $frame] = $this->expression($expr->expr, $frame, $package, $out);

            return [$receiver, $receiver === null
                ? $frame->withValue($expr->var->name, $this->resolver->resolve($expr->expr, $frame->scope))
                : $frame->withReceiver($expr->var->name, $receiver)];
        }
        if ($expr instanceof Expr\Variable && is_string($expr->name)) {
            return [$frame->receiver($expr->name), $frame];
        }
        if ($expr instanceof Expr\MethodCall && $expr->name instanceof Identifier) {
            [$base, $frame] = $this->expression($expr->var, $frame, $package, $out);
            if ($base !== null) {
                return [$this->apply($base, $expr->name->toString(), $expr->args, $frame, $package, $out), $frame];
            }
            $this->follow($this->objectClass($expr->var, $frame), $expr->name->toString(), $expr->args, $frame, $package, $out);

            return [null, $frame];
        }
        if ($expr instanceof Expr\FuncCall && $expr->name instanceof Expr\New_) {
            $this->follow($this->objectClass($expr->name, $frame), '__invoke', $expr->args, $frame, $package, $out);

            return [null, $frame];
        }
        if ($expr instanceof Expr\StaticCall && $expr->class instanceof Name && $expr->name instanceof Identifier) {
            // `self::`, `static::` and `parent::` keep `$this`; a named class is called without one.
            $relative = in_array($expr->class->toLowerString(), ['self', 'static', 'parent'], true);
            $this->follow($this->resolver->className($expr->class, $frame->scope), $expr->name->toString(), $expr->args, $frame, $package, $out, $relative ? $frame->class : null);

            return [null, $frame];
        }

        return [null, $frame];
    }

    /** @param array<Arg|ArgPlaceholder|VariadicPlaceholder> $args */
    private function apply(Receiver $receiver, string $method, array $args, Frame $frame, string $package, ManifestBuilder $out): ?Receiver
    {
        $rule = Vocabulary::rule($receiver->name, $method);
        if ($rule === null) {
            return null;
        }
        $arguments = [...$receiver->context, ...$this->arguments($rule['params'], $args, $frame, $package, $out)];
        $context = new RuleContext($package, $arguments, $this->resolver);
        if ($rule['kind'] === null && $receiver->name === 'PackageRegistrar' && $method === 'uninstall') {
            $out->uninstall();
        }
        if ($receiver->name === 'PackageRegistrar' && $method === 'setup') {
            (new SetupSteps($this->classes, $this->resolver))->read($this->argument($args, 0, 'steps'), $frame->scope, $package, $out);
        }
        if ($rule['kind'] !== null && $rule['id'] !== null) {
            $this->add($rule['kind'], ($rule['id'])($context), $rule['facts'] === null ? [] : ($rule['facts'])($context), $out);
        }
        if ($rule['returns'] === 'self') {
            return $receiver;
        }
        if ($rule['returns'] === null) {
            return null;
        }

        $key = $arguments['key'] ?? null;

        return new Receiver($rule['returns'], $rule['returns'] === 'PackagePointContributions' ? ['point' => $key instanceof Value ? $key : Value::unknown()] : []);
    }

    /**
     * @param  string|list<string>|null  $ids
     * @param  array<string, mixed>  $facts
     */
    private function add(string $kind, string|array|null $ids, array $facts, ManifestBuilder $out): void
    {
        if ($ids === null) {
            $out->note('inspection_partial');

            return;
        }
        $known = array_filter($facts, fn (mixed $fact) => $fact !== null);
        if (count($known) !== count($facts)) {
            $out->note('inspection_partial');
        }
        foreach (is_array($ids) ? $ids : [$ids] as $id) {
            $out->add($kind, $id, $known);
        }
        if ($kind === 'page' && ! $this->pages) {
            $this->pages = true;
            $this->firstPageLabel = is_string($known['label'] ?? null) ? $known['label'] : null;
        }
    }

    /**
     * Arguments by parameter name, each walked first so builders passed as arguments are known.
     *
     * @param  list<string>  $params
     * @param  array<Arg|ArgPlaceholder|VariadicPlaceholder>  $args
     * @return array<string, Value|list<Value>>
     */
    private function arguments(array $params, array $args, Frame $frame, string $package, ManifestBuilder $out): array
    {
        $named = [];
        $variadic = null;
        foreach ($params as $index => $param) {
            if (str_starts_with($param, '...')) {
                $variadic = [$index, substr($param, 3)];
            }
        }
        foreach ($args as $position => $arg) {
            if (! $arg instanceof Arg) {
                continue;
            }
            $value = $arg->unpack ? Value::unknown() : $this->resolver->resolve($arg->value, $frame->scope);
            if ($arg->name !== null) {
                $named[$arg->name->toString()] = $value;
            } elseif ($variadic !== null && $position >= $variadic[0]) {
                $named[$variadic[1]] = [...(is_array($named[$variadic[1]] ?? null) ? $named[$variadic[1]] : []), $value];
            } elseif (isset($params[$position])) {
                $named[$params[$position]] = $value;
            }
        }

        return $named;
    }

    /** The package class an object expression is an instance of: `$this`, `new X`, or a variable holding `new X`. */
    private function objectClass(Expr $expr, Frame $frame): ?string
    {
        if ($expr instanceof Expr\Variable && $expr->name === 'this') {
            return $frame->class;
        }
        $value = $this->resolver->resolve($expr, $frame->scope)->value();

        return $value instanceof ObjectValue ? $value->class : null;
    }

    /**
     * Walks a package method that receives a registrar or builder, with its parameters bound to the arguments.
     *
     * @param  array<Arg|ArgPlaceholder|VariadicPlaceholder>  $args
     */
    private function follow(?string $class, string $method, array $args, Frame $frame, string $package, ManifestBuilder $out, ?string $instance = null): void
    {
        $this->budget->spend();
        $receivers = [];
        foreach ($args as $position => $arg) {
            if ($arg instanceof Arg && ! $arg->unpack) {
                [$receiver] = $this->expression($arg->value, $frame, $package, $out);
                if ($receiver !== null) {
                    $receivers[$arg->name?->toString() ?? $position] = $receiver;
                }
            }
        }
        if ($class === null || $receivers === [] || count($this->stack) >= self::MAX_DEPTH) {
            return;
        }
        [$owner, $node] = $this->method($class, $method);
        if ($node === null || in_array($owner.'::'.$method, $this->stack, true)) {
            return;
        }
        $instance ??= $class;
        $callee = new Frame($instance, new Scope($owner, [], $instance), []);
        foreach ($node->params as $index => $param) {
            if (! $param->var instanceof Expr\Variable || ! is_string($param->var->name)) {
                continue;
            }
            $name = $param->var->name;
            $receiver = $receivers[$name] ?? $receivers[$index] ?? null;
            $arg = $this->argument($args, $index, $name);
            $callee = $receiver !== null ? $callee->withReceiver($name, $receiver)
                : $callee->withValue($name, $arg === null ? ($param->default === null ? Value::unknown() : $this->resolver->resolve($param->default, $callee->scope)) : $this->resolver->resolve($arg, $frame->scope));
        }
        $this->stack[] = $owner.'::'.$method;
        $this->statements($node->stmts ?? [], $callee, $package, $out);
        array_pop($this->stack);
    }

    /** @param array<Arg|ArgPlaceholder|VariadicPlaceholder> $args */
    private function argument(array $args, int $index, string $name): ?Expr
    {
        foreach ($args as $arg) {
            if ($arg instanceof Arg && $arg->name?->toString() === $name) {
                return $arg->value;
            }
        }
        $arg = $args[$index] ?? null;

        return $arg instanceof Arg && $arg->name === null ? $arg->value : null;
    }

    /** @return array{0: string, 1: ?Stmt\ClassMethod} the class that declares the method, searching parents */
    private function method(string $class, string $method): array
    {
        foreach ($this->resolver->lineage($class) as $located) {
            $node = $located->node->getMethod($method);
            if ($node !== null) {
                return [$located->name, $node];
            }
        }

        return [$class, null];
    }

    /**
     * The parameters of what a call reaches, so {@see Writes} knows which arguments it may change: none for registrar
     * and builder methods, the declared ones for package methods and internal functions, unknown otherwise.
     *
     * @return \Closure(Expr\CallLike): ?list<array{name: string, byRef: bool, variadic: bool}>
     */
    private function parameters(Frame $frame): \Closure
    {
        $declared = fn (?Stmt\ClassMethod $node): ?array => $node === null ? null
            : array_values(array_map(fn (Node\Param $param) => ['name' => $param->var instanceof Expr\Variable && is_string($param->var->name) ? $param->var->name : '', 'byRef' => $param->byRef, 'variadic' => $param->variadic], $node->params));

        return function (Expr\CallLike $call) use ($frame, $declared): ?array {
            if ($call instanceof Expr\FuncCall) {
                $name = $call->name instanceof Name ? $call->name->toString() : null;
                if ($name === null || ! function_exists($name)) {
                    return null;
                }
                $function = new \ReflectionFunction($name);

                return $function->isInternal() ? array_map(fn (\ReflectionParameter $p) => ['name' => $p->getName(), 'byRef' => $p->isPassedByReference(), 'variadic' => $p->isVariadic()], $function->getParameters()) : null;
            }
            if ($call instanceof Expr\MethodCall || $call instanceof Expr\NullsafeMethodCall) {
                $root = $call->var;
                while ($root instanceof Expr\MethodCall || $root instanceof Expr\NullsafeMethodCall) {
                    $root = $root->var;
                }
                if ($root instanceof Expr\Variable && is_string($root->name) && $frame->receiver($root->name) !== null) {
                    return [];
                }
                $class = $call->var instanceof Expr\Variable && $call->var->name === 'this' ? $frame->class : null;

                return $class === null || ! $call->name instanceof Identifier ? null : $declared($this->method($class, $call->name->toString())[1]);
            }
            if ($call instanceof Expr\StaticCall || $call instanceof Expr\New_) {
                $class = $call->class instanceof Name ? $this->resolver->className($call->class, $frame->scope) : null;
                $method = $call instanceof Expr\New_ ? '__construct' : ($call->name instanceof Identifier ? $call->name->toString() : null);
                if ($class === null || $method === null) {
                    return null;
                }
                if (! $this->classes->owns($class)) {
                    // Purmali's own value objects and registrars take nothing by reference.
                    return str_starts_with(ltrim($class, '\\'), 'Purmali\\') ? [] : null;
                }

                return $declared($this->method($class, $method)[1]) ?? ($call instanceof Expr\New_ ? [] : null);
            }

            return null;
        };
    }
}
