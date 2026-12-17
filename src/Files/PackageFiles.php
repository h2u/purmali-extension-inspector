<?php

declare(strict_types=1);

namespace Purmali\ExtensionInspector\Files;

use Purmali\ExtensionInspector\InspectionFailed;

/** Read-only access to the files of a package, by path relative to the package root. */
interface PackageFiles
{
    /** Bytes reported as too large to read. */
    public const MAX_FILE_BYTES = 2 * 1024 * 1024;

    /** Bytes one inspection may read in all; past this the package is refused as `package_too_large`. */
    public const MAX_TOTAL_BYTES = 64 * 1024 * 1024;

    /**
     * The file's contents, or null when it is missing, outside the package or too large.
     *
     * @throws InspectionFailed package_too_large, once the inspection read too much
     */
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
