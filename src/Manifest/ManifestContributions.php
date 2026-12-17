<?php

declare(strict_types=1);

namespace Purmali\ExtensionInspector\Manifest;

use Purmali\ExtensionInspector\Output\ManifestBuilder;

/** What `extension.json` states by itself: disks, permissions, extension points, settings and points used. */
final class ManifestContributions
{
    /** @param array<string, mixed> $manifest */
    public static function add(string $package, array $manifest, ManifestBuilder $out): void
    {
        foreach (self::list($manifest['disks'] ?? []) as $disk) {
            if (is_string($disk['name'] ?? null)) {
                $out->add('disk', $package.'/'.$disk['name'], ['label' => (string) ($disk['label'] ?? ''), 'public' => (bool) ($disk['public'] ?? false), 'show_in_files' => (bool) ($disk['show_in_files'] ?? false)]);
            }
        }
        foreach (self::list($manifest['permissions'] ?? []) as $permission) {
            if (is_string($permission['key'] ?? null)) {
                $out->add('permission', $permission['key'], ['label' => (string) ($permission['label'] ?? '')]);
            }
        }
        $provided = self::provided($manifest);
        foreach ($provided as $point) {
            $out->add('extension_point', $package.':'.$point['name'], ['label' => (string) ($point['label'] ?? ''), 'version' => (string) ($point['version'] ?? '')]);
        }
        $settings = $manifest['settings'] ?? [];
        $out->add('settings', $package, ['count' => is_array($settings) ? count($settings) : 0]);
        $out->points($provided, self::used($manifest));
    }

    /**
     * @param  array<string, mixed>  $manifest
     * @return list<array<string, mixed>>
     */
    private static function provided(array $manifest): array
    {
        $points = $manifest['extension_points'] ?? [];
        if (! is_array($points)) {
            return [];
        }
        $provided = [];
        foreach ($points as $name => $point) {
            if (is_string($name) && is_array($point)) {
                $provided[] = ['name' => $name, ...$point];
            }
        }

        return $provided;
    }

    /**
     * @param  array<string, mixed>  $manifest
     * @return list<array{point: string, range: mixed}>
     */
    private static function used(array $manifest): array
    {
        $uses = $manifest['uses_points'] ?? [];
        if (! is_array($uses)) {
            return [];
        }
        $used = [];
        foreach ($uses as $point => $range) {
            if (is_string($point)) {
                $used[] = ['point' => $point, 'range' => $range];
            }
        }

        return $used;
    }

    /** @return list<array<string, mixed>> */
    private static function list(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter($value, 'is_array')) : [];
    }
}
