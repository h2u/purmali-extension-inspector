<?php

declare(strict_types=1);

namespace Purmali\ExtensionInspector\Files;

/** Read-only access to the files of a package, by path relative to the package root. */
interface PackageFiles
{
    /** Bytes reported as too large to read. */
    public const MAX_FILE_BYTES = 2 * 1024 * 1024;

    /** The file's contents, or null when it is missing, outside the package or too large. */
    public function read(string $path): ?string;

    /**
     * Files directly inside a directory, as paths relative to the package root, sorted.
     *
     * @return list<string>
     */
    public function files(string $directory): array;

    /**
     * Notes about files that could not be read, such as `file_too_large`.
     *
     * @return list<string>
     */
    public function notes(): array;
}
