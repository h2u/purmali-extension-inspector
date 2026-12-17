<?php

declare(strict_types=1);

namespace Purmali\ExtensionInspector\Tests;

use PHPUnit\Framework\TestCase;
use Purmali\ExtensionInspector\Inspection;
use Purmali\ExtensionInspector\Inspector;
use Purmali\ExtensionInspector\Tests\Support\Zips;

final class TranslationsTest extends TestCase
{
    public function test_lang_keys_become_translation_entries_and_foreign_keys_are_ignored(): void
    {
        $manifest = $this->inspect([
            'lang/en.json' => json_encode(['blog_kit.title' => 'Blog', 'acme.blog_kit.menu' => 'Menu', 'core.title' => 'No', 'other.x' => 'No']),
            'lang/lv.json' => json_encode(['blog_kit.title' => 'Blogs', 'blog_kit.only_lv' => 'Tikai']),
            'lang/notes.txt' => 'ignored',
        ])->manifest('pgsql');

        $translations = array_values(array_filter($manifest['contributions'], fn (array $e) => $e['kind'] === 'translation'));
        self::assertSame(['acme.blog_kit.menu', 'blog_kit.only_lv', 'blog_kit.title'], array_column($translations, 'id'));
        self::assertSame(['technical'], array_values(array_unique(array_column($translations, 'group'))));
    }

    public function test_texts_hold_only_label_keys_per_locale(): void
    {
        $texts = $this->inspect([
            'lang/en.json' => json_encode(['blog_kit.feed' => 'Feed', 'blog_kit.title' => 'Blog', 'blog_kit.unused' => 'Unused']),
            'lang/lv.json' => json_encode(['blog_kit.feed' => 'Plūsma']),
        ], "\$package->routes()->route('feed', [], null, 'blog_kit.feed');")->texts();

        self::assertSame(['en' => ['blog_kit.feed' => 'Feed', 'blog_kit.title' => 'Blog'], 'lv' => ['blog_kit.feed' => 'Plūsma']], $texts);
    }

    /** @param array<string, string|false> $files */
    private function inspect(array $files, string $register = ''): Inspection
    {
        $entry = "<?php\nnamespace Acme\\Blog;\nfinal class BlogExtension { public function register(\$package): void { $register } }\n";

        return (new Inspector)->archive(Zips::make([
            'extension.json' => (string) json_encode(['id' => 'acme/blog-kit', 'version' => '1.0.0', 'label' => 'blog_kit.title', 'entry' => 'Acme\\Blog\\BlogExtension', 'autoload' => ['Acme\\Blog\\' => 'src/']]),
            'src/BlogExtension.php' => $entry,
            ...array_map(fn (string|false $contents) => (string) $contents, $files),
        ]));
    }
}
