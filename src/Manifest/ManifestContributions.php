<?php

declare(strict_types=1);

namespace Purmali\ExtensionInspector\Manifest;

use Purmali\ExtensionInspector\Code\ValueResolver;
use Purmali\ExtensionInspector\Output\ManifestBuilder;

/**
 * What `extension.json` states by itself. `declared()` is what the CMS keeps even when recording fails (disks,
 * permissions, extension points); `staged()` is what it adds while staging (settings, AI providers, field types and
 * attributes), whose ids may come from package classes.
 */
final class ManifestContributions
{
    /** @param array<string, mixed> $manifest */
    public static function declared(string $package, array $manifest, ManifestBuilder $out): void
    {
        foreach (self::list($manifest['disks'] ?? []) as $disk) {
            if (is_string($disk['name'] ?? null)) {
                $out->add('disk', $package.'/'.$disk['name'], ['label' => self::text($disk['label'] ?? null), 'public' => (bool) ($disk['public'] ?? false), 'show_in_files' => (bool) ($disk['show_in_files'] ?? false)]);
            }
        }
        foreach (self::list($manifest['permissions'] ?? []) as $permission) {
            if (is_string($permission['key'] ?? null)) {
                $out->add('permission', $permission['key'], ['label' => self::text($permission['label'] ?? null)]);
            }
        }
        $provided = self::provided($manifest);
        foreach ($provided as $point) {
            $out->add('extension_point', $package.':'.$point['name'], ['label' => self::text($point['label'] ?? null), 'version' => self::text($point['version'] ?? null)]);
        }
        $out->points($provided, self::used($manifest));
    }

    /** @param array<string, mixed> $manifest */
    public static function staged(string $package, array $manifest, ValueResolver $resolver, ManifestBuilder $out): void
    {
        $settings = $manifest['settings'] ?? [];
        $out->add('settings', $package, ['count' => is_array($settings) ? count($settings) : 0]);
        foreach (is_array($manifest['ai_providers'] ?? null) ? $manifest['ai_providers'] : [] as $class) {
            $owner = is_string($class) ? $resolver->methodReturn($class, 'owner')->string() : null;
            $name = is_string($class) ? $resolver->methodReturn($class, 'name')->string() : null;
            if ($owner === null || $name === null) {
                $out->note('inspection_partial');

                continue;
            }
            $label = $resolver->methodReturn($class, 'label')->string();
            $out->add('ai_provider', $owner === 'core' ? $name : $owner.'/'.$name, $label === null ? [] : ['label' => $label]);
        }
        foreach (self::list($manifest['field_types'] ?? []) as $type) {
            $key = is_string($type['class'] ?? null) ? $resolver->methodReturn($type['class'], 'key')->string() : null;
            $key === null ? $out->note('inspection_partial') : $out->add('field_type', $key);
        }
        foreach (self::list($manifest['attributes'] ?? []) as $attribute) {
            if (is_string($attribute['entity'] ?? null) && is_string($attribute['key'] ?? null)) {
                $out->add('attribute', $attribute['entity']."\n".$attribute['key']);
            }
        }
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

    /** A manifest text, or empty when the manifest holds something else there. */
    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }
}
