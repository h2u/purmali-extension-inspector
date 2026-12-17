<?php

declare(strict_types=1);

namespace Purmali\ExtensionInspector\Tests;

use PhpParser\Node\Expr;
use PhpParser\Node\Stmt\Return_;
use PhpParser\NodeFinder;
use PHPUnit\Framework\TestCase;
use Purmali\ExtensionInspector\Code\ClassConstant;
use Purmali\ExtensionInspector\Code\ClassLocator;
use Purmali\ExtensionInspector\Code\ObjectValue;
use Purmali\ExtensionInspector\Code\Scope;
use Purmali\ExtensionInspector\Code\Value;
use Purmali\ExtensionInspector\Code\ValueResolver;
use Purmali\ExtensionInspector\Files\DirectoryFiles;

final class ValueResolverTest extends TestCase
{
    private ClassLocator $classes;

    private ValueResolver $resolver;

    protected function setUp(): void
    {
        $this->classes = new ClassLocator(new DirectoryFiles(__DIR__.'/fixtures/values'), ['Acme\\Values\\' => 'src/']);
        $this->resolver = new ValueResolver($this->classes);
    }

    public function test_literals_arrays_and_concatenation(): void
    {
        self::assertSame('a.b', $this->value("'a'.'.'.'b'"));
        self::assertSame(42, $this->value('42'));
        self::assertTrue($this->value('true'));
        self::assertNull($this->resolve('null')->isKnown() ? $this->value('null') : 'unknown');
        self::assertSame(['x' => 1, 2], $this->value("['x' => 1, 2]"));
    }

    public function test_class_constants_and_class_names(): void
    {
        self::assertSame('acme.color', $this->value('N::NAME'));
        self::assertSame('acme.color.full', $this->value('Names::FULL'));
        self::assertSame('Acme\\Values\\ColorType', $this->value('ColorType::class'));
        self::assertSame('large', $this->value('Size::Large->value'));
    }

    public function test_constants_of_classes_outside_the_package_are_references(): void
    {
        $value = $this->value('\\Purmali\\SDK\\EnvironmentVariableKind::Public');

        self::assertEquals(new ClassConstant('Purmali\\SDK\\EnvironmentVariableKind', 'Public'), $value);
    }

    public function test_new_keeps_positional_and_named_arguments(): void
    {
        $object = $this->value("new ColorType('a', label: 'b')");

        self::assertInstanceOf(ObjectValue::class, $object);
        self::assertSame('Acme\\Values\\ColorType', $object->class);
        self::assertSame('a', $object->argument(0, 'key')?->value());
        self::assertSame('b', $object->argument(1, 'label')?->value());
        self::assertNull($object->argument(2, 'missing'));
    }

    public function test_variables_come_from_the_scope(): void
    {
        $scope = $this->scope()->with('name', Value::known('bound'));

        self::assertSame('bound', $this->resolver->resolve($this->expr('$name'), $scope)->value());
        self::assertFalse($this->resolver->resolve($this->expr('$other'), $scope)->isKnown());
    }

    public function test_single_return_methods_resolve_including_parents(): void
    {
        self::assertSame('acme.color', $this->resolver->methodReturn('Acme\\Values\\ColorType', 'key')->value());
        self::assertSame('acme.color', $this->resolver->methodReturn('Acme\\Values\\WideColorType', 'key')->value());
    }

    public function test_methods_with_more_than_a_return_are_unknown(): void
    {
        self::assertFalse($this->resolver->methodReturn('Acme\\Values\\ColorType', 'label')->isKnown());
    }

    public function test_dynamic_expressions_are_unknown(): void
    {
        self::assertFalse($this->resolve("sprintf('%s', 'a')")->isKnown());
        self::assertFalse($this->resolve("'a'.\$x")->isKnown());
        self::assertFalse($this->resolve('Names::MISSING')->isKnown());
    }

    public function test_broken_class_is_not_found_and_the_error_is_kept(): void
    {
        self::assertNull($this->classes->find('Acme\\Values\\Broken'));
        self::assertNotSame([], $this->classes->errors());
    }

    private function value(string $code): mixed
    {
        $value = $this->resolve($code);
        self::assertTrue($value->isKnown(), "unresolved: $code");

        return $value->value();
    }

    private function resolve(string $code): Value
    {
        return $this->resolver->resolve($this->expr($code), $this->scope());
    }

    private function scope(): Scope
    {
        return new Scope('Acme\\Values\\Names');
    }

    private function expr(string $code): Expr
    {
        $stmts = ClassLocator::parse("<?php namespace Acme\\Values; use Acme\\Values\\Names as N; return $code;");
        $return = (new NodeFinder)->findFirstInstanceOf($stmts, Return_::class);
        self::assertNotNull($return?->expr);

        return $return->expr;
    }
}
