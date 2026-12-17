<?php

declare(strict_types=1);

namespace Purmali\ExtensionInspector\Tests\Support;

/** Builds throwaway ZIP archives for tests. */
final class Zips
{
    /** @param array<string, string> $entries name => contents */
    public static function make(array $entries): string
    {
        $path = tempnam(sys_get_temp_dir(), 'inspector-').'.zip';
        $zip = new \ZipArchive;
        $zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        foreach ($entries as $name => $contents) {
            $zip->addFromString($name, $contents);
        }
        $zip->close();

        return $path;
    }

    /** Every file of a fixture directory, optionally under one top-level directory. */
    public static function fromDirectory(string $root, string $prefix = ''): string
    {
        $entries = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            $entries[$prefix.substr($file->getPathname(), strlen($root) + 1)] = (string) file_get_contents($file->getPathname());
        }

        return self::make($entries);
    }
}
