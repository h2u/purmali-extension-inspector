<?php

declare(strict_types=1);

namespace Purmali\ExtensionInspector;

use Purmali\ExtensionInspector\Code\Budget;
use Purmali\ExtensionInspector\Code\ClassLocator;
use Purmali\ExtensionInspector\Code\MigrationTables;
use Purmali\ExtensionInspector\Code\RegistrarWalker;
use Purmali\ExtensionInspector\Code\ValueResolver;
use Purmali\ExtensionInspector\Files\ArchiveFiles;
use Purmali\ExtensionInspector\Files\DirectoryFiles;
use Purmali\ExtensionInspector\Files\PackageFiles;
use Purmali\ExtensionInspector\Files\Translations;
use Purmali\ExtensionInspector\Manifest\ManifestContributions;
use Purmali\ExtensionInspector\Output\ManifestBuilder;

/**
 * Reads an extension package statically and reports what it adds, in the Purmali contribution manifest format.
 * Package code is never included, required or evaluated, and archives are never extracted.
 */
final class Inspector
{
    private const MANIFEST = 'extension.json';

    public function directory(string $root): Inspection
    {
        if (! is_dir($root)) {
            throw new InspectionFailed('package_unreadable', basename($root));
        }

        return $this->inspect(new DirectoryFiles($root));
    }

    public function archive(string $path): Inspection
    {
        $files = ArchiveFiles::open($path);
        $files->noteOversizedPhp();

        return $this->inspect($files);
    }

    private function inspect(PackageFiles $files): Inspection
    {
        $manifest = $this->manifest($files);
        $package = $manifest['id'];
        $out = new ManifestBuilder($package, $manifest['version'], is_int($manifest['skynet_sdk'] ?? null) ? $manifest['skynet_sdk'] : null);
        ManifestContributions::declared($package, $manifest, $out);
        $classes = new ClassLocator($files, is_array($manifest['autoload'] ?? null) ? $manifest['autoload'] : []);
        $budget = new Budget;
        $resolver = new ValueResolver($classes, Vocabulary::ENUMS, $budget);
        $translations = new Translations($files, $package);
        // Anything the package's code makes the walk throw ends the walk; only what the manifest itself states stays.
        try {
            $failure = is_string($manifest['entry'] ?? null) ? (new RegistrarWalker($classes, $resolver, $budget))->walk($manifest['entry'], $package, $manifest, $out) : null;
            if ($failure === null) {
                ManifestContributions::staged($package, $manifest, $resolver, $out);
            }
        } catch (InspectionFailed $error) {
            throw $error;
        } catch (\Throwable $error) {
            $failure = $error->getMessage();
        }
        if ($failure === null) {
            foreach ($translations->keys() as $key) {
                $out->add('translation', $key);
            }
        } else {
            $out->discardAll();
            ManifestContributions::declared($package, $manifest, $out);
            $out->note('recording_failed');
            $out->error($failure);
        }
        $budget->refill();
        try {
            $tables = (new MigrationTables($resolver))->tables($files);
        } catch (InspectionFailed $error) {
            throw $error;
        } catch (\Throwable) {
            $tables = ['names' => [], 'complete' => false];
        }
        foreach ($tables['names'] as $table) {
            $out->table($table);
        }
        if (! $tables['complete']) {
            $out->schemaIncomplete();
        }
        foreach ($files->notes() as $note) {
            $out->note($note);
        }
        $labels = [...$out->labels(), ...(is_string($manifest['label'] ?? null) ? [$manifest['label']] : [])];

        return new Inspection($out, $package, $manifest['version'], $translations->texts($labels));
    }

    /** @return array<string, mixed> with string `id` and `version` */
    private function manifest(PackageFiles $files): array
    {
        $json = $files->read(self::MANIFEST) ?? throw new InspectionFailed('manifest_missing');
        $data = json_decode($json, true);
        if (! is_array($data) || array_is_list($data) || ! is_string($data['id'] ?? null) || preg_match('#^[a-z0-9]([a-z0-9-]*[a-z0-9])?/[a-z0-9]([a-z0-9-]*[a-z0-9])?$#', $data['id']) !== 1) {
            throw new InspectionFailed('manifest_invalid', 'extension.json must be an object with id vendor/name');
        }
        if (! is_string($data['version'] ?? null) || $data['version'] === '') {
            throw new InspectionFailed('manifest_invalid', 'extension.json must have a version');
        }

        return $data;
    }
}
