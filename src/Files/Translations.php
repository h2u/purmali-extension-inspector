<?php

declare(strict_types=1);

namespace Purmali\ExtensionInspector\Files;

/**
 * The package's `lang/<locale>.json` files, filtered as the CMS stages them: JSON objects of strings whose keys sit in
 * the package namespace (`name.` or `vendor.name.`, hyphens as underscores) and are not reserved. Unlike the CMS, an
 * invalid file or key is skipped instead of failing the whole package.
 */
final class Translations
{
    private const RESERVED = ['core', 'site', 'validation', 'auth', 'pagination', 'passwords'];

    /** @var array<string, array<string, true>> path => keys it holds; texts are read again only when asked for */
    private array $catalogs = [];

    /** @var list<string> */
    private readonly array $prefixes;

    public function __construct(private readonly PackageFiles $files, string $package)
    {
        [$vendor, $name] = explode('/', $package, 2);
        $name = str_replace('-', '_', $name);
        $this->prefixes = [$name.'.', str_replace('-', '_', $vendor).'.'.$name.'.'];
        foreach ($files->files('lang') as $path) {
            if (self::locale($path) !== null) {
                $keys = array_map(fn () => true, $this->catalog($path));
                $keys === [] || $this->catalogs[$path] = $keys;
            }
        }
        ksort($this->catalogs, SORT_STRING);
    }

    /** @return list<string> every key, sorted */
    public function keys(): array
    {
        $keys = [];
        foreach ($this->catalogs as $catalog) {
            $keys += $catalog;
        }
        $keys = array_map('strval', array_keys($keys));
        sort($keys, SORT_STRING);

        return $keys;
    }

    /**
     * Texts of the given keys, per locale; locales without any of them are left out.
     *
     * @param  list<string>  $keys
     * @return array<string, array<string, string>>
     */
    public function texts(array $keys): array
    {
        $wanted = array_flip($keys);
        $texts = [];
        foreach ($this->catalogs as $path => $catalog) {
            if (array_intersect_key($catalog, $wanted) === []) {
                continue;
            }
            $named = array_intersect_key($this->catalog($path), $wanted);
            $locale = (string) self::locale($path);
            $texts[$locale] = [...$texts[$locale] ?? [], ...$named];
            ksort($texts[$locale], SORT_STRING);
        }
        ksort($texts, SORT_STRING);

        return $texts;
    }

    private static function locale(string $path): ?string
    {
        $locale = basename($path, '.json');

        return str_ends_with($path, '.json') && preg_match('/^[a-z]{2,3}(-[A-Za-z0-9]{2,8})*$/', $locale) === 1 ? $locale : null;
    }

    /** @return array<string, string> the file's texts in the package namespace; empty when it is not a JSON object */
    private function catalog(string $path): array
    {
        $values = json_decode((string) $this->files->read($path), true);
        if (! is_array($values) || ($values !== [] && array_is_list($values))) {
            return [];
        }
        $catalog = [];
        foreach ($values as $key => $text) {
            $key = (string) $key;
            if (is_string($text) && ! in_array(explode('.', $key)[0], self::RESERVED, true) && array_any($this->prefixes, fn (string $prefix) => str_starts_with($key, $prefix))) {
                $catalog[$key] = $text;
            }
        }

        return $catalog;
    }
}
