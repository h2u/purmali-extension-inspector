<?php

declare(strict_types=1);

namespace Purmali\ExtensionInspector\Output;

/**
 * Collects what a package adds and shapes it as a contribution manifest, format 1, exactly as the CMS
 * ContributionManifest::build() does: contributions sorted by kind and id, object keys sorted recursively, notes
 * sorted and unique.
 */
final class ManifestBuilder
{
    public const FORMAT = 1;

    /** What core deletes for every removed package besides its own tables and uninstall callback. */
    public const CORE_PURGE = ['settings', 'key_value', 'attribute_values', 'mounts', 'route_overrides', 'handler_states'];

    private const MAX_ERROR = 500;

    /** @var array<string, array{kind: string, group: string, id: string, facts: array<string, mixed>}> */
    private array $contributions = [];

    /** @var list<string> */
    private array $notes = [];

    /** @var array<string, bool> table name => owned */
    private array $tables = [];

    private bool $schemaComplete = true;

    private bool $uninstall = false;

    private ?string $error = null;

    /** @var list<array<string, mixed>> */
    private array $extensionPoints = [];

    /** @var list<array<string, mixed>> */
    private array $usesPoints = [];

    public function __construct(private readonly string $package, private readonly string $version, private readonly ?int $sdk) {}

    /** @param array<string, mixed> $facts */
    public function add(string $kind, string $id, array $facts = []): void
    {
        $this->contributions[$kind."\n".$id] ??= ['kind' => $kind, 'group' => Groups::of($kind), 'id' => $id, 'facts' => $facts];
    }

    public function has(string $kind): bool
    {
        foreach ($this->contributions as $entry) {
            if ($entry['kind'] === $kind) {
                return true;
            }
        }

        return false;
    }

    /** Forgets every entry, note and flag gathered so far: the entry class could not be walked. */
    public function discardAll(): void
    {
        $this->contributions = [];
        $this->notes = [];
        $this->tables = [];
        $this->schemaComplete = true;
        $this->uninstall = false;
    }

    /** @return list<string> every string `label` fact gathered so far */
    public function labels(): array
    {
        return array_values(array_filter(array_map(fn (array $entry) => $entry['facts']['label'] ?? null, $this->contributions), 'is_string'));
    }

    public function note(string $note): void
    {
        $this->notes[] = $note;
    }

    public function table(string $name): void
    {
        $this->tables[$name] = str_starts_with($name, str_replace(['/', '-'], '_', $this->package).'_');
    }

    public function schemaIncomplete(): void
    {
        $this->schemaComplete = false;
    }

    public function uninstall(): void
    {
        $this->uninstall = true;
    }

    public function error(string $message): void
    {
        $this->error = mb_strimwidth($message, 0, self::MAX_ERROR, '…');
    }

    /**
     * @param  list<array<string, mixed>>  $provided
     * @param  list<array<string, mixed>>  $used
     */
    public function points(array $provided, array $used): void
    {
        $this->extensionPoints = $provided;
        $this->usesPoints = $used;
    }

    /** @return array<string, mixed> */
    public function build(string $engine): array
    {
        $contributions = array_values($this->contributions);
        foreach ($this->tables as $name => $owned) {
            $contributions[] = ['kind' => 'table', 'group' => Groups::of('table'), 'id' => $name, 'facts' => ['owned' => $owned]];
        }
        usort($contributions, fn (array $a, array $b) => [$a['kind'], $a['id']] <=> [$b['kind'], $b['id']]);
        $notes = $this->notes;
        if (! $this->schemaComplete) {
            $notes[] = 'schema_incomplete';
        }
        $notes = array_values(array_unique($notes));
        sort($notes, SORT_STRING);
        $tables = [];
        foreach ($this->tables as $name => $owned) {
            $tables[] = ['name' => $name, 'owned' => $owned, 'indexes' => []];
        }
        $schemaNotes = $this->schemaComplete ? [] : ['schema_incomplete'];

        return [
            'format' => self::FORMAT, 'package' => $this->package, 'version' => $this->version, 'sdk' => $this->sdk,
            'contributions' => array_map(fn (array $entry) => [...$entry, 'facts' => self::sorted($entry['facts'])], $contributions),
            'extension_points' => array_map(self::sorted(...), $this->extensionPoints),
            'uses_points' => array_map(self::sorted(...), $this->usesPoints),
            'schema' => self::sorted(['engine' => $engine, 'tables' => $tables, 'statements' => 0, 'complete' => $this->schemaComplete, 'notes' => $schemaNotes]),
            'removes' => self::sorted(['core' => self::CORE_PURGE, 'tables' => array_keys(array_filter($this->tables)), 'uninstall_callback' => $this->uninstall]),
            'notes' => $notes,
            ...($this->error === null ? [] : ['error' => $this->error]),
        ];
    }

    /**
     * Object keys sorted recursively; lists keep their order.
     *
     * @param  array<mixed>  $value
     * @return array<mixed>
     */
    private static function sorted(array $value): array
    {
        foreach ($value as $key => $item) {
            if (is_array($item)) {
                $value[$key] = self::sorted($item);
            }
        }
        if (! array_is_list($value)) {
            ksort($value, SORT_STRING);
        }

        return $value;
    }
}
