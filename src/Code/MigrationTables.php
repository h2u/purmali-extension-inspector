<?php

declare(strict_types=1);

namespace Purmali\ExtensionInspector\Code;

use PhpParser\Error;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt;
use PhpParser\NodeFinder;
use Purmali\ExtensionInspector\Files\PackageFiles;

/**
 * Names of the tables the package's migrations create or change: the first argument of `Schema::create()` and
 * `Schema::table()`, also after `Schema::connection(...)`, read from `up()`. Columns are not read.
 */
final class MigrationTables
{
    private const DIRECTORY = 'migrations';

    private const CALLS = ['create', 'table'];

    public function __construct(private readonly ValueResolver $resolver) {}

    /** @return array{names: list<string>, complete: bool} */
    public function tables(PackageFiles $files): array
    {
        $names = [];
        $complete = true;
        foreach ($files->files(self::DIRECTORY) as $path) {
            if (! str_ends_with($path, '.php')) {
                continue;
            }
            $code = $files->read($path);
            try {
                $stmts = $code === null ? null : ClassLocator::parse($code);
            } catch (Error) {
                $stmts = null;
            }
            if ($stmts === null) {
                $complete = false;

                continue;
            }
            foreach ($this->calls($stmts) as [$call, $constants]) {
                $name = $this->name($call, $constants);
                if ($name === null) {
                    $complete = false;
                } else {
                    $names[$name] = true;
                }
            }
        }
        $names = array_keys($names);
        sort($names, SORT_STRING);

        return ['names' => array_map('strval', $names), 'complete' => $complete];
    }

    /**
     * @param  array<Node>  $stmts
     * @return list<array{0: Expr\StaticCall|Expr\MethodCall, 1: array<string, Expr>}>
     */
    private function calls(array $stmts): array
    {
        $finder = new NodeFinder;
        $calls = [];
        $classes = $finder->findInstanceOf($stmts, Stmt\Class_::class);
        foreach ($classes === [] ? [null] : $classes as $class) {
            $constants = [];
            foreach ($class?->getConstants() ?? [] as $group) {
                foreach ($group->consts as $const) {
                    $constants[$const->name->toString()] = $const->value;
                }
            }
            $up = $class?->getMethod('up');
            $scope = $up === null ? ($class === null ? $stmts : [$class]) : [$up];
            foreach ($finder->find($scope, fn (Node $node) => $this->isSchemaCall($node)) as $call) {
                if ($call instanceof Expr\StaticCall || $call instanceof Expr\MethodCall) {
                    $calls[] = [$call, $constants];
                }
            }
        }

        return $calls;
    }

    private function isSchemaCall(Node $node): bool
    {
        if (! ($node instanceof Expr\StaticCall || $node instanceof Expr\MethodCall) || ! $node->name instanceof Identifier || ! in_array($node->name->toString(), self::CALLS, true)) {
            return false;
        }
        if ($node instanceof Expr\StaticCall) {
            return self::isSchema($node);
        }
        $target = $node->var;

        return $target instanceof Expr\StaticCall && $target->name instanceof Identifier && $target->name->toString() === 'connection' && self::isSchema($target);
    }

    private static function isSchema(Expr\StaticCall $call): bool
    {
        return $call->class instanceof Name && $call->class->getLast() === 'Schema';
    }

    /** @param array<string, Expr> $constants the migration class's own constants */
    private function name(Expr\StaticCall|Expr\MethodCall $call, array $constants): ?string
    {
        $arg = $call->args[0] ?? null;
        if (! $arg instanceof Node\Arg) {
            return null;
        }
        $expr = $arg->value;
        if ($expr instanceof Expr\ClassConstFetch && $expr->class instanceof Name && in_array($expr->class->toLowerString(), ['self', 'static'], true) && $expr->name instanceof Identifier) {
            $expr = $constants[$expr->name->toString()] ?? $expr;
        }

        return $this->resolver->resolve($expr, new Scope(null))->string();
    }
}
