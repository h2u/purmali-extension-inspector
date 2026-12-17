<?php

declare(strict_types=1);

namespace Purmali\ExtensionInspector\Tests;

use PHPUnit\Framework\TestCase;
use Purmali\ExtensionInspector\InspectionFailed;
use Purmali\ExtensionInspector\Inspector;
use Purmali\ExtensionInspector\Tests\Support\Zips;

final class ArchiveFilesTest extends TestCase
{
    private const MINIMAL = __DIR__.'/fixtures/minimal';

    public function test_traversal_entry_is_refused(): void
    {
        $zip = Zips::make(['extension.json' => (string) file_get_contents(self::MINIMAL.'/extension.json'), '../evil.php' => '<?php']);

        $this->expectException(InspectionFailed::class);

        (new Inspector)->archive($zip);
    }

    public function test_absolute_entry_is_refused(): void
    {
        $zip = Zips::make(['extension.json' => (string) file_get_contents(self::MINIMAL.'/extension.json'), '/etc/evil.php' => '<?php']);

        $this->expectException(InspectionFailed::class);

        (new Inspector)->archive($zip);
    }

    public function test_too_many_entries_is_refused(): void
    {
        $entries = ['extension.json' => (string) file_get_contents(self::MINIMAL.'/extension.json')];
        for ($i = 0; $i < 10_000; $i++) {
            $entries["f/$i.txt"] = '';
        }

        $this->expectException(InspectionFailed::class);

        (new Inspector)->archive(Zips::make($entries));
    }

    public function test_large_php_file_is_skipped_with_note(): void
    {
        $json = json_decode((string) file_get_contents(self::MINIMAL.'/extension.json'), true);
        $json['entry'] = 'Acme\\Minimal\\Extension';
        $json['autoload'] = ['Acme\\Minimal\\' => 'src/'];
        $zip = Zips::make(['extension.json' => (string) json_encode($json), 'src/Extension.php' => '<?php '.str_repeat(' ', 2 * 1024 * 1024 + 1)]);

        $manifest = (new Inspector)->archive($zip)->manifest('pgsql');

        self::assertContains('file_too_large', $manifest['notes']);
    }

    public function test_archive_and_directory_give_the_same_manifest(): void
    {
        $directory = (new Inspector)->directory(__DIR__.'/fixtures/declared')->manifest('pgsql');

        self::assertSame($directory, (new Inspector)->archive(Zips::fromDirectory(__DIR__.'/fixtures/declared'))->manifest('pgsql'));
        self::assertSame($directory, (new Inspector)->archive(Zips::fromDirectory(__DIR__.'/fixtures/declared', 'acme-declared/'))->manifest('pgsql'));
    }

    public function test_archive_without_manifest_is_refused(): void
    {
        $this->expectException(InspectionFailed::class);

        (new Inspector)->archive(Zips::make(['a/x.txt' => '', 'b/y.txt' => '']));
    }
}
