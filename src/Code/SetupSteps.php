<?php

declare(strict_types=1);

namespace Purmali\ExtensionInspector\Code;

use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt;
use Purmali\ExtensionInspector\Output\ManifestBuilder;

/**
 * Reads the `steps` argument of `$package->setup([...])` and adds one `setup` entry per step, id `<package>/<step>`,
 * with the facts `required`, `label` (the title key, left out without a title) and `fields` (comma-joined). A step
 * is either `Step::make('id')` with a fluent chain, or a package class implementing `SetupStep` whose
 * `define(StepBuilder $step)` makes the same calls on its parameter.
 */
final class SetupSteps
{
    private const STEP = 'Purmali\\SDK\\Setup\\Step';

    private const SUFFIX = 'Step';

    public function __construct(private readonly ClassLocator $classes, private readonly ValueResolver $resolver) {}

    public function read(?Expr $steps, Scope $scope, string $package, ManifestBuilder $out): void
    {
        if (! $steps instanceof Expr\Array_) {
            $out->note('inspection_partial');

            return;
        }
        foreach ($steps->items as $item) {
            $step = $item->unpack ? null : $this->step($item->value, $scope);
            if ($step === null || $step['id'] === null) {
                $out->note('inspection_partial');

                continue;
            }
            if ($step['required'] === null || $step['fields'] === null) {
                $out->note('inspection_partial');
            }
            $out->add('setup', $package.'/'.$step['id'], array_filter([
                'required' => $step['required'],
                'label' => $step['label'],
                'fields' => $step['fields'],
            ], fn (mixed $fact) => $fact !== null));
        }
    }

    /** @return array{id: ?string, required: ?bool, label: ?string, fields: ?string}|null */
    private function step(Expr $expr, Scope $scope): ?array
    {
        if ($expr instanceof Expr\ClassConstFetch || $expr instanceof String_) {
            $class = $this->resolver->resolve($expr, $scope)->string();

            return $class === null ? null : $this->classStep($class);
        }
        $chain = $this->chain($expr);
        if ($chain === null || ! $chain['root'] instanceof Expr\StaticCall) {
            return null;
        }
        $root = $chain['root'];
        $class = $root->class instanceof Name ? $root->class->toString() : null;
        if ($class === null || ltrim($class, '\\') !== self::STEP || ! $root->name instanceof Identifier || $root->name->toString() !== 'make') {
            return null;
        }
        $first = $root->args[0] ?? null;
        $id = $first instanceof Arg ? $this->resolver->resolve($first->value, $scope)->string() : null;

        return ['id' => $id, ...$this->facts($chain['calls'], $scope)];
    }

    /** @return array{id: ?string, required: ?bool, label: ?string, fields: ?string}|null */
    private function classStep(string $class): ?array
    {
        $located = $this->classes->find($class);
        $define = $located?->node->getMethod('define');
        $parameter = $define?->params[0]->var ?? null;
        if ($located === null || $define === null || ! $parameter instanceof Expr\Variable || ! is_string($parameter->name)) {
            return null;
        }
        $calls = [];
        foreach ($define->stmts ?? [] as $stmt) {
            $expr = $stmt instanceof Stmt\Expression || $stmt instanceof Stmt\Return_ ? $stmt->expr : null;
            $chain = $expr === null ? null : $this->chain($expr);
            if ($chain !== null && $chain['root'] instanceof Expr\Variable && $chain['root']->name === $parameter->name) {
                $calls = [...$calls, ...$chain['calls']];
            }
        }
        $name = ltrim(strrchr('\\'.$located->name, '\\') ?: '', '\\');
        $short = str_ends_with($name, self::SUFFIX) ? substr($name, 0, -strlen(self::SUFFIX)) : $name;
        $id = strtolower((string) preg_replace('/(.)(?=[A-Z])/', '$1_', $short !== '' ? $short : $name));

        return ['id' => $id, ...$this->facts($calls, new Scope($located->name))];
    }

    /**
     * Method calls of a fluent chain in call order and the expression the chain starts from.
     *
     * @return array{root: Expr, calls: list<array{name: string, args: array<mixed>}>}|null
     */
    private function chain(Expr $expr): ?array
    {
        $calls = [];
        while ($expr instanceof Expr\MethodCall) {
            if (! $expr->name instanceof Identifier) {
                return null;
            }
            array_unshift($calls, ['name' => $expr->name->toString(), 'args' => $expr->args]);
            $expr = $expr->var;
        }

        return ['root' => $expr, 'calls' => $calls];
    }

    /**
     * @param  list<array{name: string, args: array<mixed>}>  $calls
     * @return array{required: ?bool, label: ?string, fields: ?string} fields is '' when never set, null when unresolved
     */
    private function facts(array $calls, Scope $scope): array
    {
        $required = null;
        $label = null;
        $fields = '';
        foreach ($calls as $call) {
            $first = $call['args'][0] ?? null;
            $value = $first instanceof Arg ? $this->resolver->resolve($first->value, $scope) : Value::unknown();
            switch ($call['name']) {
                case 'required':
                    $required = true;
                    break;
                case 'recommended':
                    $required = false;
                    break;
                case 'title':
                    $label = $value->string();
                    break;
                case 'fields':
                    $keys = $value->value();
                    $fields = $value->isKnown() && is_array($keys) && array_is_list($keys) && array_all($keys, fn (mixed $key) => is_string($key)) ? implode(',', $keys) : null;
                    break;
            }
        }

        return ['required' => $required, 'label' => $label, 'fields' => $fields];
    }
}
