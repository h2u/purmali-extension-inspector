<?php

declare(strict_types=1);

namespace Purmali\ExtensionInspector\Code;

use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar;
use PhpParser\Node\Stmt;

/**
 * Works out the value of an expression without running it: literals, arrays, concatenation, class names, constants
 * and enum cases of package classes, `new X(...)`, variables bound in the scope, and methods of package classes whose
 * body is a single `return`. Anything else is unknown.
 */
final class ValueResolver
{
    private const MAX_DEPTH = 16;

    private int $depth = 0;

    private readonly Budget $budget;

    /** @param array<string, array<string, string|int>> $enums backing values of enums outside the package: class => case => value */
    public function __construct(private readonly ClassLocator $classes, private readonly array $enums = [], ?Budget $budget = null)
    {
        $this->budget = $budget ?? new Budget;
    }

    /** The backing value of an enum case, from the package's own enums or the known outside ones. */
    public function enumCase(ClassConstant $case): string|int|null
    {
        if (isset($this->enums[$case->class][$case->name])) {
            return $this->enums[$case->class][$case->name];
        }
        $located = $this->classes->find($case->class);
        foreach ($located === null ? [] : $located->node->stmts as $stmt) {
            if ($stmt instanceof Stmt\EnumCase && $stmt->name->toString() === $case->name && $stmt->expr !== null) {
                $value = $this->resolve($stmt->expr, new Scope($case->class))->value();

                return is_string($value) || is_int($value) ? $value : null;
            }
        }

        return null;
    }

    public function resolve(Expr $expr, Scope $scope): Value
    {
        if ($this->depth >= self::MAX_DEPTH) {
            return Value::unknown();
        }
        $this->budget->spend();
        $this->depth++;
        try {
            return $this->evaluate($expr, $scope);
        } finally {
            $this->depth--;
        }
    }

    /**
     * The value a package class's method returns when its body is exactly `return <expr>;`, searching parents.
     * `static` in that body means $static, the class the method was called on.
     */
    public function methodReturn(string $class, string $method, ?string $static = null): Value
    {
        foreach ($this->lineage($class) as $located) {
            $node = $located->node->getMethod($method);
            if ($node === null) {
                continue;
            }
            $stmts = $node->stmts ?? [];
            if (count($stmts) !== 1 || ! $stmts[0] instanceof Stmt\Return_ || $stmts[0]->expr === null) {
                return Value::unknown();
            }

            return $this->resolve($stmts[0]->expr, new Scope($located->name, [], $static ?? $class));
        }

        return Value::unknown();
    }

    /**
     * A package class and its package parents, nearest first; a cycle in `extends` ends the list.
     *
     * @return list<LocatedClass>
     */
    public function lineage(string $class): array
    {
        $lineage = [];
        $seen = [];
        $located = $this->classes->find($class);
        while ($located !== null && ! isset($seen[strtolower($located->name)])) {
            $this->budget->spend();
            $seen[strtolower($located->name)] = true;
            $lineage[] = $located;
            $parent = $this->parent($located);
            $located = $parent === null ? null : $this->classes->find($parent);
        }

        return $lineage;
    }

    /** A class constant or enum case of a package class (searching parents), or a reference for other classes. */
    public function constant(string $class, string $name): Value
    {
        if (! $this->classes->owns($class)) {
            return Value::known(new ClassConstant($class, $name));
        }
        foreach ($this->lineage($class) as $located) {
            foreach ($located->node->stmts as $stmt) {
                if ($stmt instanceof Stmt\ClassConst) {
                    foreach ($stmt->consts as $const) {
                        if ($const->name->toString() === $name) {
                            return $this->resolve($const->value, new Scope($located->name));
                        }
                    }
                }
                if ($stmt instanceof Stmt\EnumCase && $stmt->name->toString() === $name) {
                    return Value::known(new ClassConstant($located->name, $name));
                }
            }
        }

        return Value::unknown();
    }

    private function evaluate(Expr $expr, Scope $scope): Value
    {
        return match (true) {
            $expr instanceof Scalar\String_, $expr instanceof Scalar\Int_, $expr instanceof Scalar\Float_ => Value::known($expr->value),
            $expr instanceof Expr\ConstFetch => match ($expr->name->toLowerString()) {
                'true' => Value::known(true), 'false' => Value::known(false), 'null' => Value::known(null), default => Value::unknown(),
            },
            $expr instanceof Expr\Array_ => $this->array($expr, $scope),
            $expr instanceof Expr\BinaryOp\Concat => $this->concat($expr, $scope),
            $expr instanceof Expr\ClassConstFetch => $this->classConstant($expr, $scope),
            $expr instanceof Expr\PropertyFetch => $this->enumValue($expr, $scope),
            $expr instanceof Expr\New_ => $this->object($expr, $scope),
            $expr instanceof Expr\StaticCall => $this->staticCall($expr, $scope),
            $expr instanceof Expr\Variable => is_string($expr->name) ? ($scope->variable($expr->name) ?? Value::unknown()) : Value::unknown(),
            default => Value::unknown(),
        };
    }

    private function array(Expr\Array_ $expr, Scope $scope): Value
    {
        $result = [];
        foreach ($expr->items as $item) {
            if ($item->unpack || $item->byRef) {
                return Value::unknown();
            }
            $value = $this->resolve($item->value, $scope);
            if (! $value->isKnown()) {
                return Value::unknown();
            }
            if ($item->key === null) {
                $result[] = $value->value();

                continue;
            }
            $key = $this->resolve($item->key, $scope);
            if (! $key->isKnown() || ! (is_string($key->value()) || is_int($key->value()))) {
                return Value::unknown();
            }
            $result[$key->value()] = $value->value();
        }

        return Value::known($result);
    }

    private function concat(Expr\BinaryOp\Concat $expr, Scope $scope): Value
    {
        $left = $this->resolve($expr->left, $scope);
        $right = $this->resolve($expr->right, $scope);
        if (! $left->isKnown() || ! $right->isKnown() || ! is_scalar($left->value()) || ! is_scalar($right->value())) {
            return Value::unknown();
        }

        return Value::known((string) $left->value().(string) $right->value());
    }

    private function classConstant(Expr\ClassConstFetch $expr, Scope $scope): Value
    {
        $class = $this->className($expr->class, $scope);
        if ($class === null || ! $expr->name instanceof Identifier) {
            return Value::unknown();
        }
        $name = $expr->name->toString();

        return strtolower($name) === 'class' ? Value::known($class) : $this->constant($class, $name);
    }

    /** `Enum::Case->value` of a backed enum of the package or a known outside enum. */
    private function enumValue(Expr\PropertyFetch $expr, Scope $scope): Value
    {
        if (! $expr->name instanceof Identifier || $expr->name->toString() !== 'value' || ! $expr->var instanceof Expr\ClassConstFetch) {
            return Value::unknown();
        }
        $case = $this->resolve($expr->var, $scope)->value();
        $value = $case instanceof ClassConstant ? $this->enumCase($case) : null;

        return $value === null ? Value::unknown() : Value::known($value);
    }

    /** `X::factory()` of a package class whose body is a single `return`. */
    private function staticCall(Expr\StaticCall $expr, Scope $scope): Value
    {
        $class = $this->className($expr->class, $scope);
        if ($class === null || ! $expr->name instanceof Identifier || ! $this->classes->owns($class)) {
            return Value::unknown();
        }
        // `self::`, `static::` and `parent::` keep the class the outer call was made on; a named class does not.
        $forwards = $expr->class instanceof Name && in_array($expr->class->toLowerString(), ['self', 'static', 'parent'], true);

        return $this->methodReturn($class, $expr->name->toString(), $forwards ? $scope->static : null);
    }

    private function object(Expr\New_ $expr, Scope $scope): Value
    {
        $class = $expr->class instanceof Name ? $this->className($expr->class, $scope) : null;
        if ($class === null) {
            return Value::unknown();
        }
        $positional = [];
        $named = [];
        foreach ($expr->args as $index => $arg) {
            if (! $arg instanceof Arg || $arg->unpack) {
                return Value::unknown();
            }
            $value = $this->resolve($arg->value, $scope);
            if ($arg->name === null) {
                $positional[$index] = $value;
            } else {
                $named[$arg->name->toString()] = $value;
            }
        }

        return Value::known(new ObjectValue($class, $positional, $named));
    }

    /** Fully qualified class name of a name node; self, static and parent relative to the scope's class. */
    public function className(Expr|Name $name, Scope $scope): ?string
    {
        if (! $name instanceof Name) {
            return null;
        }
        $lower = $name->toLowerString();
        if ($lower === 'self') {
            return $scope->class;
        }
        if ($lower === 'static') {
            return $scope->static;
        }
        if ($lower === 'parent') {
            $located = $scope->class === null ? null : $this->classes->find($scope->class);

            return $located === null ? null : $this->parent($located);
        }

        return $name->toString();
    }

    public function parent(LocatedClass $located): ?string
    {
        return $located->node instanceof Stmt\Class_ ? $located->node->extends?->toString() : null;
    }
}
