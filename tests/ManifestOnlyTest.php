<?php

declare(strict_types=1);

namespace Purmali\ExtensionInspector\Tests;

use PHPUnit\Framework\TestCase;
use Purmali\ExtensionInspector\InspectionFailed;
use Purmali\ExtensionInspector\Inspector;

final class ManifestOnlyTest extends TestCase
{
    private const FIXTURES = __DIR__.'/fixtures/';

    public function test_minimal_package_has_settings_entry_and_empty_complete_schema(): void
    {
        $manifest = (new Inspector)->directory(self::FIXTURES.'minimal')->manifest('pgsql');

        self::assertSame(1, $manifest['format']);
        self::assertSame('acme/minimal', $manifest['package']);
        self::assertSame('1.0.0', $manifest['version']);
        self::assertSame(1, $manifest['sdk']);
        self::assertSame([['kind' => 'settings', 'group' => 'settings', 'id' => 'acme/minimal', 'facts' => ['count' => 0]]], $manifest['contributions']);
        self::assertSame(['complete' => true, 'engine' => 'pgsql', 'notes' => [], 'statements' => 0, 'tables' => []], $manifest['schema']);
        self::assertSame(['core' => ['settings', 'key_value', 'attribute_values', 'mounts', 'route_overrides', 'handler_states'], 'tables' => [], 'uninstall_callback' => false], $manifest['removes']);
        self::assertSame([], $manifest['notes']);
        self::assertSame([], $manifest['extension_points']);
        self::assertSame([], $manifest['uses_points']);
        self::assertArrayNotHasKey('error', $manifest);
    }

    public function test_disks_permissions_and_points_come_from_extension_json(): void
    {
        $manifest = (new Inspector)->directory(self::FIXTURES.'declared')->manifest('mysql');

        self::assertSame([
            ['kind' => 'disk', 'group' => 'storage', 'id' => 'acme/declared/cache', 'facts' => ['label' => 'acme/declared::disks.cache', 'public' => false, 'show_in_files' => false]],
            ['kind' => 'disk', 'group' => 'storage', 'id' => 'acme/declared/uploads', 'facts' => ['label' => 'acme/declared::disks.uploads', 'public' => true, 'show_in_files' => true]],
            ['kind' => 'extension_point', 'group' => 'technical', 'id' => 'acme/declared:widgets', 'facts' => ['label' => 'acme/declared::points.widgets', 'version' => '1.0.0']],
            ['kind' => 'permission', 'group' => 'access', 'id' => 'acme.declared.manage', 'facts' => ['label' => 'acme/declared::permissions.manage']],
            ['kind' => 'settings', 'group' => 'settings', 'id' => 'acme/declared', 'facts' => ['count' => 2]],
        ], $manifest['contributions']);
        self::assertSame([['contract' => null, 'description' => null, 'label' => 'acme/declared::points.widgets', 'name' => 'widgets', 'version' => '1.0.0']], $manifest['extension_points']);
        self::assertSame([['point' => 'acme/other:cards', 'range' => '^1.0']], $manifest['uses_points']);
        self::assertSame('mysql', $manifest['schema']['engine']);
    }

    public function test_output_is_sorted_like_contribution_manifest_build(): void
    {
        $manifest = (new Inspector)->directory(self::FIXTURES.'declared')->manifest('pgsql');

        $pairs = array_map(fn (array $entry) => [$entry['kind'], $entry['id']], $manifest['contributions']);
        $sorted = $pairs;
        usort($sorted, fn (array $a, array $b) => $a <=> $b);
        self::assertSame($sorted, $pairs);
        self::assertSame(['format', 'package', 'version', 'sdk', 'contributions', 'extension_points', 'uses_points', 'schema', 'removes', 'notes'], array_keys($manifest));
        self::assertSame(['label', 'public', 'show_in_files'], array_keys($manifest['contributions'][0]['facts']));
    }

    public function test_missing_manifest_is_refused(): void
    {
        $this->expectException(InspectionFailed::class);

        (new Inspector)->directory(self::FIXTURES.'does-not-exist');
    }
}
