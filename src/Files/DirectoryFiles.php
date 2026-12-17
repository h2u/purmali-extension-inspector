<?php

declare(strict_types=1);

namespace Purmali\ExtensionInspector\Files;

use Purmali\ExtensionInspector\InspectionFailed;

/** A package unpacked in a directory. Symbolic links are never followed. */
final class DirectoryFiles implements PackageFiles
{
    /** @var list<string> */
    private array $notes = [];

    private int $bytes = 0;

    public function __construct(private readonly string $root) {}

    public function read(string $path): ?string
    {
        $file = $this->path($path);
        if ($file === null || ! is_file($file)) {
            return null;
        }
        if (filesize($file) > self::MAX_FILE_BYTES) {
            $this->notes[] = 'file_too_large';

            return null;
        }
        $contents = file_get_contents($file);

        return $contents === false ? null : $this->count($contents);
    }

    public function files(string $directory): array
    {
        $dir = $this->path($directory);
        if ($dir === null || ! is_dir($dir)) {
            return [];
        }
        $prefix = trim($directory, '/') === '' ? '' : trim($directory, '/').'/';
        $files = [];
        foreach (scandir($dir) ?: [] as $name) {
            if ($name !== '.' && $name !== '..' && ! is_link($dir.'/'.$name) && is_file($dir.'/'.$name)) {
                $files[] = $prefix.$name;
            }
        }
        sort($files, SORT_STRING);

        return $files;
    }

    public function notes(): array
    {
        return array_values(array_unique($this->notes));
    }

    /** The absolute path, or null when the path leaves the root or passes a symbolic link. */
    private function path(string $path): ?string
    {
        $relative = Paths::safe($path);
        if ($relative === null) {
            return null;
        }
        $current = rtrim($this->root, '/');
        foreach ($relative === '' ? [] : explode('/', $relative) as $segment) {
            $current .= '/'.$segment;
            if (is_link($current)) {
                return null;
            }
        }

        return $current;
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
