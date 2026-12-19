<?php

declare(strict_types=1);

namespace Purmali\ExtensionInspector\Tests;

use PHPUnit\Framework\TestCase;
use Purmali\ExtensionInspector\Inspector;
use Purmali\ExtensionInspector\Tests\Support\Zips;

final class MigrationTablesTest extends TestCase
{
    public function test_created_tables_are_owned_and_altered_core_tables_are_not(): void
    {
        $manifest = $this->inspect([
            'migrations/2026_01_01_000001_acme_records_create_items.php' => <<<'PHP'
                <?php
                use Illuminate\Database\Migrations\Migration;
                use Illuminate\Support\Facades\Schema;
                return new class extends Migration {
                    private const TABLE = 'acme_records_tags';
                    public function up(): void
                    {
                        Schema::create('acme_records_items', function ($table) { $table->id(); });
                        Schema::connection('reporting')->create(self::TABLE, fn ($t) => null);
                        Schema::table('users', function ($table) { $table->string('nickname'); });
                    }
                    public function down(): void { Schema::dropIfExists('acme_records_items'); }
                };
                PHP,
        ]);

        self::assertSame([
            ['indexes' => [], 'name' => 'acme_records_items', 'owned' => true],
            ['indexes' => [], 'name' => 'acme_records_tags', 'owned' => true],
            ['indexes' => [], 'name' => 'users', 'owned' => false],
        ], $manifest['schema']['tables']);
        self::assertTrue($manifest['schema']['complete']);
        self::assertSame(['acme_records_items', 'acme_records_tags'], $manifest['removes']['tables']);
        self::assertContains(['kind' => 'table', 'group' => 'data', 'id' => 'users', 'facts' => ['owned' => false]], $manifest['contributions']);
        self::assertSame([], $manifest['notes']);
    }

    public function test_dynamic_table_name_marks_the_schema_incomplete(): void
    {
        $manifest = $this->inspect(['migrations/2026_01_01_000001_acme_records_x.php' => "<?php\nuse Illuminate\\Support\\Facades\\Schema;\nreturn new class { public function up(): void { Schema::create(\$this->name(), fn () => null); } };\n"]);

        self::assertFalse($manifest['schema']['complete']);
        self::assertSame(['schema_incomplete'], $manifest['schema']['notes']);
        self::assertContains('schema_incomplete', $manifest['notes']);
    }

    public function test_unparsable_migration_marks_the_schema_incomplete(): void
    {
        $manifest = $this->inspect(['migrations/2026_01_01_000001_acme_records_x.php' => '<?php return new class {']);

        self::assertFalse($manifest['schema']['complete']);
    }

    /**
     * @param  array<string, string>  $files
     * @return array<string, mixed>
     */
    private function inspect(array $files): array
    {
        return (new Inspector)->archive(Zips::make(['extension.json' => (string) json_encode(['id' => 'acme/records', 'version' => '1.0.0']), ...$files]))->manifest('pgsql');
    }
}
