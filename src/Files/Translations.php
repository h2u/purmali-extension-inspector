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

    /** @var array<string, array<string, string>> locale => key => text */
    private array $catalogs = [];

    public function __construct(PackageFiles $files, string $package)
    {
        [$vendor, $name] = explode('/', $package, 2);
        $name = str_replace('-', '_', $name);
        $prefixes = [$name.'.', str_replace('-', '_', $vendor).'.'.$name.'.'];
        foreach ($files->files('lang') as $path) {
            $locale = basename($path, '.json');
            if (! str_ends_with($path, '.json') || preg_match('/^[a-z]{2,3}(-[A-Za-z0-9]{2,8})*$/', $locale) !== 1) {
                continue;
            }
            $values = json_decode((string) $files->read($path), true);
            if (! is_array($values) || ($values !== [] && array_is_list($values))) {
                continue;
            }
            foreach ($values as $key => $text) {
                $key = (string) $key;
                if (is_string($text) && ! in_array(explode('.', $key)[0], self::RESERVED, true) && array_any($prefixes, fn (string $prefix) => str_starts_with($key, $prefix))) {
                    $this->catalogs[$locale][$key] = $text;
                }
            }
        }
        ksort($this->catalogs, SORT_STRING);
    }

    /** @return list<string> every key, sorted */
    public function keys(): array
    {
        $keys = array_keys(array_merge(...array_values($this->catalogs ?: [[]])));
        $keys = array_map('strval', $keys);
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
        foreach ($this->catalogs as $locale => $catalog) {
            $named = array_intersect_key($catalog, $wanted);
            if ($named !== []) {
                ksort($named, SORT_STRING);
                $texts[$locale] = $named;
            }
        }

        return $texts;
    }
}
