<?php

declare(strict_types=1);

namespace Purmali\ExtensionInspector\Code;

/** What a vocabulary rule sees of one call: the package and the call's arguments by parameter name. */
final class RuleContext
{
    /** @param array<string, Value|list<Value>> $arguments parameter name => value; a variadic parameter holds a list */
    public function __construct(public readonly string $package, private readonly array $arguments, private readonly ValueResolver $resolver) {}

    /** `vendor.name` for `vendor/name`. */
    public function dotted(): string
    {
        return str_replace('/', '.', $this->package);
    }

    public function string(string $name): ?string
    {
        $value = $this->arguments[$name] ?? null;

        return $value instanceof Value ? $value->string() : null;
    }

    /** @return mixed the argument's value, or null when it is missing or unknown */
    public function value(string $name): mixed
    {
        $value = $this->arguments[$name] ?? null;

        return $value instanceof Value ? $value->value() : null;
    }

    public function passed(string $name): bool
    {
        return array_key_exists($name, $this->arguments);
    }

    /** A string constructor argument of an object argument, such as the `key` of `new AttributeEntity('x', ...)`. */
    public function constructed(string $name, int $position, string $parameter): ?string
    {
        $object = $this->value($name);

        return $object instanceof ObjectValue ? $object->argument($position, $parameter)?->string() : null;
    }

    /** What a single-return method of an object or `::class` argument returns, such as `$type->key()`. */
    public function method(string $name, string $method): ?string
    {
        $value = $this->value($name);
        $class = $value instanceof ObjectValue ? $value->class : $value;

        return is_string($class) ? $this->resolver->methodReturn($class, $method)->string() : null;
    }

    /** What a single-return static method of a `::class` constructor argument returns, such as `eventName()` of the event. */
    public function constructedMethod(string $name, int $position, string $parameter, string $method): ?string
    {
        $class = $this->constructed($name, $position, $parameter);

        return $class === null ? null : $this->resolver->methodReturn($class, $method)->string();
    }

    /** The backing value of an enum argument, from the package or the known CMS enums; `$default` when not passed. */
    public function enum(string $name, ?string $default = null): ?string
    {
        if (! $this->passed($name)) {
            return $default;
        }
        $value = $this->value($name);

        $case = is_string($value) ? $value : ($value instanceof ClassConstant ? $this->resolver->enumCase($value) : null);

        return $case === null ? null : (string) $case;
    }

    /**
     * Strings of a variadic argument; null when any of them is unknown.
     *
     * @return list<string>|null
     */
    public function strings(string $name): ?array
    {
        $values = $this->arguments[$name] ?? [];
        $strings = [];
        foreach (is_array($values) ? $values : [$values] as $value) {
            $string = $value->string();
            if ($string === null) {
                return null;
            }
            $strings[] = $string;
        }

        return $strings;
    }
}
