<?php

declare(strict_types=1);

namespace Purmali\ExtensionInspector\Tests;

use PHPUnit\Framework\TestCase;
use Purmali\ExtensionInspector\Vocabulary;

final class VocabularyTest extends TestCase
{
    public function test_methods_lists_every_rule_and_inert_method(): void
    {
        $methods = Vocabulary::methods();

        foreach (['PackageRegistrar::page', 'PackageRegistrar::routes', 'PackageRoutes::route', 'PackageRegistrar::package', 'PackageSeo::id', 'PylonSchedule::*'] as $method) {
            self::assertContains($method, $methods);
        }
        self::assertSame(array_values(array_unique($methods)), $methods);
        foreach ($methods as $method) {
            [$receiver] = explode('::', $method);
            self::assertArrayHasKey($receiver, Vocabulary::RECEIVERS, $method);
        }
    }

    public function test_every_builder_a_rule_returns_is_a_known_receiver(): void
    {
        foreach (Vocabulary::RECEIVERS as $receiver => $class) {
            self::assertStringStartsWith('Purmali\\', $class);
        }
        foreach (Vocabulary::methods() as $method) {
            [$receiver, $name] = explode('::', $method);
            $rule = $name === '*' ? null : Vocabulary::rule($receiver, $name);
            $returns = $rule['returns'] ?? null;
            self::assertTrue($returns === null || $returns === 'self' || isset(Vocabulary::RECEIVERS[$returns]), $method);
        }
    }
}
