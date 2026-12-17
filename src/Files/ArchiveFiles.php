<?php

declare(strict_types=1);

namespace Purmali\ExtensionInspector\Files;

use Purmali\ExtensionInspector\InspectionFailed;

/**
 * A package inside a ZIP archive, read in memory and never extracted. As in the CMS installer, the package is either
 * at the archive root or inside one top-level directory, and `extension.json` must be there.
 */
final class ArchiveFiles implements PackageFiles
{
    public const MAX_ENTRIES = 10_000;

    private const MANIFEST = 'extension.json';

    /** Finder's resource forks; the CMS installer ignores them too. */
    private const IGNORED = '__MACOSX/';

    /** @var list<string> */
    private array $notes = [];

    private int $bytes = 0;

    /** @param array<string, int> $entries relative path => index */
    private function __construct(private readonly \ZipArchive $zip, private readonly array $entries) {}

    public static function open(string $path): self
    {
        $zip = new \ZipArchive;
        if (! is_file($path) || $zip->open($path, \ZipArchive::RDONLY) !== true) {
            throw new InspectionFailed('archive_unreadable');
        }
        if ($zip->numFiles > self::MAX_ENTRIES) {
            throw new InspectionFailed('too_many_entries', (string) $zip->numFiles);
        }
        $names = [];
        for ($index = 0; $index < $zip->numFiles; $index++) {
            $name = (string) $zip->getNameIndex($index);
            if (str_starts_with($name, '/') || str_contains($name, '\\') || Paths::safe($name) === null) {
                throw new InspectionFailed('unsafe_entry', $name);
            }
            if (! str_starts_with($name, self::IGNORED)) {
                $names[$name] = $index;
            }
        }
        $prefix = self::prefix(array_keys($names));
        if ($prefix === null) {
            throw new InspectionFailed('manifest_missing');
        }
        $entries = [];
        foreach ($names as $name => $index) {
            $relative = substr($name, strlen($prefix));
            if ($relative !== '' && ! str_ends_with($relative, '/')) {
                $entries[$relative] = $index;
            }
        }

        return new self($zip, $entries);
    }

    public function read(string $path): ?string
    {
        $relative = Paths::safe($path);
        if ($relative === null || ! isset($this->entries[$relative])) {
            return null;
        }
        $stat = $this->zip->statIndex($this->entries[$relative]);
        if ($stat === false || $stat['size'] > self::MAX_FILE_BYTES) {
            $this->notes[] = 'file_too_large';

            return null;
        }
        $contents = $this->zip->getFromIndex($this->entries[$relative], self::MAX_FILE_BYTES + 1);

        return $contents === false || strlen($contents) > self::MAX_FILE_BYTES ? null : $this->count($contents);
    }

    public function files(string $directory): array
    {
        $prefix = trim($directory, '/') === '' ? '' : trim($directory, '/').'/';
        $files = array_values(array_filter(array_keys($this->entries), fn (string $name) => str_starts_with($name, $prefix) && ! str_contains(substr($name, strlen($prefix)), '/')));
        sort($files, SORT_STRING);

        return $files;
    }

    public function notes(): array
    {
        return array_values(array_unique($this->notes));
    }

    /** Every PHP file the package holds, so oversized ones are noted even when nothing asks for them. */
    public function noteOversizedPhp(): void
    {
        foreach ($this->entries as $name => $index) {
            $stat = $this->zip->statIndex($index);
            if (str_ends_with($name, '.php') && $stat !== false && $stat['size'] > self::MAX_FILE_BYTES) {
                $this->notes[] = 'file_too_large';
            }
        }
    }

    /** @param list<string> $names */
    private static function prefix(array $names): ?string
    {
        if (in_array(self::MANIFEST, $names, true)) {
            return '';
        }
        $tops = array_unique(array_map(fn (string $name) => explode('/', $name, 2)[0], $names));
        if (count($tops) !== 1) {
            return null;
        }
        $prefix = reset($tops).'/';

        return in_array($prefix.self::MANIFEST, $names, true) ? $prefix : null;
    }

    /** @throws InspectionFailed once the inspection has read more than {@see PackageFiles::MAX_TOTAL_BYTES} */
    private function count(string $contents): string
    {
        $this->bytes += strlen($contents);
        if ($this->bytes > self::MAX_TOTAL_BYTES) {
            throw new InspectionFailed('package_too_large');
        }

        return $contents;
    }
}
