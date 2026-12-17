<?php

declare(strict_types=1);

namespace Purmali\ExtensionInspector;

use Purmali\ExtensionInspector\Output\ManifestBuilder;

/** The result of inspecting one package version. */
final class Inspection
{
    /** @param array<string, array<string, string>> $texts */
    public function __construct(private readonly ManifestBuilder $builder, private readonly string $package, private readonly string $version, private readonly array $texts = []) {}

    public function package(): string
    {
        return $this->package;
    }

    public function version(): string
    {
        return $this->version;
    }

    /**
     * The contribution manifest, format 1, for one database engine (`pgsql`, `mysql` or `mongodb`).
     *
     * @return array<string, mixed>
     */
    public function manifest(string $engine): array
    {
        return $this->builder->build($engine);
    }

    /**
     * Texts of the labels the manifest names, per locale: locale => key => text.
     *
     * @return array<string, array<string, string>>
     */
    public function texts(): array
    {
        return $this->texts;
    }
}
