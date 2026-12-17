<?php

declare(strict_types=1);

namespace Purmali\ExtensionInspector\Tests;

use PHPUnit\Framework\TestCase;
use Purmali\ExtensionInspector\InspectionFailed;
use Purmali\ExtensionInspector\Inspector;
use Purmali\ExtensionInspector\Tests\Support\Zips;

/**
 * Packages built to stall, exhaust or mislead the inspector. The registry runs it on anonymous uploads, so every case
 * must end quickly with a catchable result, and a value the inspector cannot follow must never become a wrong id.
 */
final class HostilePackageTest extends TestCase
{
    private const HEAD = "<?php\nnamespace Acme\\X;\nuse Purmali\\SDK\\Registration\\PackageRegistrar;\n";

    public function test_a_class_that_extends_itself_does_not_loop(): void
    {
        $manifest = $this->inspect(['XExtension' => 'class XExtension extends XExtension { public function register(PackageRegistrar $package): void { $this->helper($package); } }']);

        self::assertSame([], $this->ids($manifest));
    }

    public function test_cyclic_parents_in_values_do_not_recurse_forever(): void
    {
        $manifest = $this->inspect([
            'XExtension' => $this->entry('$package->fieldType(new A, null); $package->mount(A::SLUG, null, null);'),
            'A' => 'class A extends B {}',
            'B' => 'class B extends A {}',
        ]);

        self::assertSame([], $this->ids($manifest));
        self::assertContains('inspection_partial', $manifest['notes']);
    }

    public function test_exponentially_many_helper_calls_stop_at_the_budget(): void
    {
        $methods = '';
        for ($level = 0; $level < 8; $level++) {
            $calls = str_repeat('$this->m'.($level + 1).'($p); ', 40);
            $methods .= 'private function m'.$level.'(PackageRegistrar $p): void { '.($level === 7 ? '$p->mount(\'portal\', null, null);' : $calls).' } ';
        }
        $manifest = $this->inspect(['XExtension' => 'final class XExtension { '.$methods.' public function register(PackageRegistrar $package): void { $this->m0($package); } }']);

        self::assertSame(['recording_failed'], $manifest['notes']);
        self::assertStringContainsString('budget', $manifest['error']);
    }

    public function test_exponentially_nested_constants_stop_at_the_budget(): void
    {
        $constants = '';
        for ($level = 0; $level < 6; $level++) {
            $constants .= 'public const C'.$level.' = ['.implode(', ', array_fill(0, 60, 'self::C'.($level + 1))).']; ';
        }
        $manifest = $this->inspect([
            'XExtension' => $this->entry('$package->mount(Names::C0, null, null);'),
            'Names' => 'final class Names { '.$constants.'public const C6 = \'x\'; }',
        ]);

        self::assertSame(['recording_failed'], $manifest['notes']);
    }

    public function test_deeply_nested_code_is_refused_without_exhausting_memory(): void
    {
        $nested = str_repeat('[', 100_000).str_repeat(']', 100_000);
        $manifest = $this->inspect(['XExtension' => 'final class XExtension { public function register(PackageRegistrar $package): void { $x = '.$nested.'; } }']);

        self::assertSame(['recording_failed'], $manifest['notes']);
        self::assertStringContainsString('nest', $manifest['error']);
    }

    public function test_deeply_nested_migrations_mark_the_schema_incomplete(): void
    {
        $nested = str_repeat('[', 100_000).str_repeat(']', 100_000);
        $manifest = $this->inspect(['XExtension' => $this->entry('')], ['migrations/0001_x.php' => "<?php\n\$x = $nested;\n"]);

        self::assertContains('schema_incomplete', $manifest['notes']);
    }

    public function test_large_lang_files_do_not_exhaust_memory(): void
    {
        $text = (string) json_encode(['x.title' => str_repeat('a', 1_900_000)]);
        $files = [];
        for ($index = 0; $index < 25; $index++) {
            $files[sprintf('lang/en-a%04d.json', $index)] = $text;
        }
        $limit = ini_get('memory_limit');
        ini_set('memory_limit', '96M');
        try {
            $manifest = $this->inspect(['XExtension' => $this->entry('')], $files);
        } finally {
            ini_set('memory_limit', (string) $limit);
        }

        self::assertContains(['kind' => 'translation', 'group' => 'technical', 'id' => 'x.title', 'facts' => []], $manifest['contributions']);
    }

    public function test_a_package_that_reads_too_much_is_refused(): void
    {
        $text = (string) json_encode(['x.title' => str_repeat('a', 1_900_000)]);
        $files = [];
        for ($index = 0; $index < 40; $index++) {
            $files[sprintf('lang/en-a%04d.json', $index)] = $text;
        }

        $this->expectException(InspectionFailed::class);
        $this->expectExceptionMessage('package_too_large');
        $this->inspect(['XExtension' => $this->entry('')], $files);
    }

    public function test_a_constant_of_an_outside_class_as_attribute_definition_is_partial(): void
    {
        $manifest = $this->inspect(['XExtension' => $this->entry('$package->attribute(\'page\', \Other\Defs::MOOD);')]);

        self::assertSame([], $this->ids($manifest));
        self::assertContains('inspection_partial', $manifest['notes']);
    }

    public function test_an_autoload_list_is_not_a_crash(): void
    {
        $manifest = (new Inspector)->archive(Zips::make([
            'extension.json' => (string) json_encode(['id' => 'acme/x', 'version' => '1.0.0', 'entry' => 'Acme\\X\\XExtension', 'autoload' => ['src/']]),
        ]))->manifest('pgsql');

        self::assertSame(['recording_failed'], $manifest['notes']);
    }

    public function test_labels_that_are_not_strings_raise_no_warning(): void
    {
        set_error_handler(fn (int $level, string $message) => throw new \ErrorException($message, 0, $level));
        try {
            $manifest = (new Inspector)->archive(Zips::make([
                'extension.json' => (string) json_encode(['id' => 'acme/x', 'version' => '1.0.0',
                    'permissions' => [['key' => 'acme.x.view', 'label' => ['x']]], 'disks' => [['name' => 'files', 'label' => ['x']]],
                    'extension_points' => ['cards' => ['version' => ['1'], 'label' => ['x']]]]),
            ]))->manifest('pgsql');
        } finally {
            restore_error_handler();
        }

        self::assertContains(['kind' => 'permission', 'group' => 'access', 'id' => 'acme.x.view', 'facts' => ['label' => '']], $manifest['contributions']);
    }

    public function test_variables_changed_in_ways_the_walker_does_not_follow_are_unknown(): void
    {
        foreach ([
            'compound assignment' => '$id = \'a\'; $id .= \'_x\';',
            'assignment in a branch' => '$id = \'a\'; if (getenv(\'X\')) { $id = \'b\'; }',
            'assignment in a loop' => '$id = \'a\'; while (getenv(\'X\')) { $id = \'b\'; }',
            'destructuring' => '$id = \'a\'; [$id] = [\'b\'];',
            'by-reference argument' => '$id = \'a\'; preg_match(\'/(.)/\', \'z\', $id);',
            'reference' => '$id = \'a\'; $other = &$id; $other = \'b\';',
            'unset' => '$id = \'a\'; unset($id);',
            'increment' => '$id = 1; $id++;',
        ] as $case => $code) {
            $manifest = $this->inspect(['XExtension' => $this->entry($code.' $package->mount($id, null, null);')]);

            self::assertSame([], $this->ids($manifest), $case);
            self::assertContains('inspection_partial', $manifest['notes'], $case);
        }
    }

    public function test_assignments_in_a_branch_are_followed_inside_the_branch(): void
    {
        $manifest = $this->inspect(['XExtension' => $this->entry('if (getenv(\'X\')) { $id = \'b\'; $package->mount($id, null, null); }')]);

        self::assertSame(['mount acme/x/b'], $this->ids($manifest));
    }

    public function test_static_refers_to_the_class_the_method_was_called_on(): void
    {
        $manifest = $this->inspect([
            'XExtension' => 'final class XExtension extends Base { public const SLUG = \'portal\'; public function register(PackageRegistrar $package): void { $package->fieldType(new Color, null); $this->mounts($package); } }',
            'Base' => 'abstract class Base { public const SLUG = \'base\'; protected function mounts(PackageRegistrar $package): void { $package->mount(static::SLUG, null, null); } }',
            'Shade' => 'abstract class Shade { public const KEY = \'shade.key\'; public function key(): string { return static::KEY; } }',
            'Color' => 'final class Color extends Shade { public const KEY = \'acme.color\'; }',
        ]);

        self::assertSame(['field_type acme.color', 'mount acme/x/portal'], $this->ids($manifest));
    }

    public function test_a_finder_archive_with_macos_metadata_is_read(): void
    {
        $manifest = (new Inspector)->archive(Zips::make([
            'pkg/extension.json' => (string) json_encode(['id' => 'acme/x', 'version' => '1.0.0']),
            '__MACOSX/pkg/._extension.json' => 'metadata',
        ]))->manifest('pgsql');

        self::assertSame('acme/x', $manifest['package']);
    }

    public function test_tables_created_in_a_migration_helper_are_found(): void
    {
        $migration = "<?php\nuse Illuminate\\Support\\Facades\\Schema;\nreturn new class {\n public function up(): void { \$this->items(); \$this->other(); }\n private function items(): void { Schema::create('acme_x_items', fn (\$t) => null); }\n private function other(): void { Schema::table('acme_x_notes', fn (\$t) => null); }\n};\n";
        $manifest = $this->inspect(['XExtension' => $this->entry('')], ['migrations/0001_x.php' => $migration]);

        self::assertSame(['acme_x_items', 'acme_x_notes'], array_column($manifest['schema']['tables'], 'name'));
        self::assertTrue($manifest['schema']['complete']);
    }

    public function test_a_migration_that_calls_what_cannot_be_followed_is_incomplete(): void
    {
        $migration = "<?php\nreturn new class {\n public function up(): void { \$this->helper->build(); }\n};\n";
        $manifest = $this->inspect(['XExtension' => $this->entry('')], ['migrations/0001_x.php' => $migration]);

        self::assertFalse($manifest['schema']['complete']);
    }

    /**
     * Kind and id of every entry besides the `settings` entry each package has.
     *
     * @param  array<string, mixed>  $manifest
     * @return list<string>
     */
    private function ids(array $manifest): array
    {
        return array_values(array_map(fn (array $e) => $e['kind'].' '.$e['id'], array_filter($manifest['contributions'], fn (array $e) => $e['kind'] !== 'settings')));
    }

    private function entry(string $register): string
    {
        return 'final class XExtension { public function register(PackageRegistrar $package): void { '.$register.' } }';
    }

    /**
     * @param  array<string, string>  $classes  class name => declaration in namespace Acme\X
     * @param  array<string, string>  $files  other package files
     * @return array<string, mixed>
     */
    private function inspect(array $classes, array $files = []): array
    {
        $entries = ['extension.json' => (string) json_encode(['id' => 'acme/x', 'version' => '1.0.0', 'entry' => 'Acme\\X\\XExtension', 'autoload' => ['Acme\\X\\' => 'src/']])];
        foreach ($classes as $class => $code) {
            $entries["src/$class.php"] = self::HEAD.$code."\n";
        }

        return (new Inspector)->archive(Zips::make([...$entries, ...$files]))->manifest('pgsql');
    }
}
