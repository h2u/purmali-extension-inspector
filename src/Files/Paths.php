<?php

declare(strict_types=1);

namespace Purmali\ExtensionInspector\Files;

/** Relative package paths: forward slashes, no leading slash, no `.` or `..` segments. */
final class Paths
{
    public static function safe(string $path): ?string
    {
        $path = trim(str_replace('\\', '/', $path), '/');
        if ($path === '') {
            return '';
        }
        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                return null;
            }
        }

        return $path;
    }
}
