# Purmali extension inspector

Reads a Purmali extension package, either a ZIP archive or a folder, and reports what it adds: pages, settings, permissions, tables and other contributions.

Purmali core and the Purmali extension registry both use it. They therefore report exactly the same list for the same package.

## It never runs package code

The inspector parses PHP source with `nikic/php-parser` and reads JSON. It never includes, requires, evals or autoloads a file from the package. It never extracts an archive to disk: entries are read straight from the ZIP.

Safety limits apply:

- An archive with more than 10,000 entries is refused.
- An archive with an entry whose path is absolute or contains `..` is refused.
- In a folder, symlinks are not followed.
- A file larger than 2 MiB is skipped with the note `file_too_large`.
- An inspection that would read more than 64 MiB in all is refused (`package_too_large`).
- Code nested more than 256 brackets deep is not parsed, and the walk stops after a fixed number of steps
  (cyclic `extends`, helpers or constants that multiply without end). Either way the package is treated as not read
  (`recording_failed` or `schema_incomplete`) instead of stalling.
- A ZIP's `__MACOSX/` folder is ignored, as in the CMS installer.

When a package cannot be read, `InspectionFailed` is thrown. Its reason is one of `package_unreadable`, `archive_unreadable`, `too_many_entries`, `unsafe_entry`, `manifest_missing`, `manifest_invalid` and `package_too_large`.

## Usage

```bash
composer require purmali/extension-inspector
```

```php
use Purmali\ExtensionInspector\InspectionFailed;
use Purmali\ExtensionInspector\Inspector;

try {
    $inspection = (new Inspector)->archive('/path/to/acme-blog-1.2.0.zip');
    // or: (new Inspector)->directory('/path/to/extensions/acme/blog');
} catch (InspectionFailed $e) {
    // Not a readable extension package: $e->getMessage() says why.
}

$inspection->package();         // "acme/blog"
$inspection->version();         // "1.2.0"
$inspection->manifest();        // contribution manifest, format 1
$inspection->texts();           // translation strings for the labels it reports
```

## What it detects

- **From `extension.json`:** disks, permissions, extension points and the points the package uses.
- **From the registrar class named by `entry`:** every call on the Purmali SDK registrars that the package makes in its `register` method. This includes calls made inside helper methods and helper classes, through builder variables, in fluent chains and in `foreach` loops over literal arrays. Examples: pages, routes, settings, forms, email, AI, Skynet panels and robots rules. The full list of contribution kinds is in `src/Output/Groups.php`.
- **Setup steps:** `$package->setup([...])` gives one `setup` entry per step, id `<package>/<step>`, with the facts `required`, `label` (the title key, left out without a title) and `fields` (comma-joined). A step is `Step::make('id')` with its fluent chain, or a package class implementing `SetupStep`, whose id is the snake-case class name without a trailing `Step` and whose `define()` calls are read the same way. A steps list that is not a literal array, or a step that cannot be read, adds `inspection_partial`.
- **Constant values:** arguments are resolved from literals, class and enum constants, and methods whose body is a single `return`.
- **From `migrations/`:** the names of tables created or changed in `up()` and the migration's own methods it calls through `$this`, through `Schema::create`, `Schema::table` and `Schema::connection(...)`.
- **From `lang/*.json`:** the package's own translation strings.

## What it does not detect

- Values that are only known at runtime, such as config, the database or environment variables. A contribution whose id cannot be resolved is left out and the note `inspection_partial` is added.
- Columns and indexes. Tables are reported by name only.
- Code reached through closures, dynamic method names or classes outside the package.

## Notes

`manifest()['notes']` lists anything that limits how complete the result is:

| Note                 | Meaning                                                                                                                                   |
| -------------------- | ----------------------------------------------------------------------------------------------------------------------------------------- |
| `recording_failed`   | The registrar could not be read. Only what `extension.json` declares is reported, and `error` holds the reason.                           |
| `inspection_partial` | Some contributions depend on runtime values and were left out.                                                                            |
| `schema_incomplete`  | A migration could not be read, or reaches tables the inspector cannot follow (an unresolved name, code through `$this` it cannot follow). |
| `file_too_large`     | A file over 2 MiB was skipped.                                                                                                            |

## Development

```bash
composer check        # pint --test, phpstan (level 8), phpunit
npm run format:check  # prettier for JSON and Markdown
```

The release archive contains only `src/`, `composer.json`, `LICENSE` and this file.

## License

MIT
