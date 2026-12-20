# Agent guide — Purmali extension inspector

PHP library that reads a Purmali extension package (ZIP or folder) and reports what it adds. Purmali core and the extension registry both depend on it, so their reports must stay identical. This guide is for any contributor or coding agent working in this repository.

If `AGENTS.local.md` exists next to this file, read it too. It is personal, ignored by git and never part of the project. Personal agents, skills and notes live in the ignored `.agents/local/`. Explicit instructions from the person you work for take precedence over this guide.

## Always preserve

- Treat repository-visible files as public: never add real keys, tokens, user records, private exports, logs, screenshots with personal data, local IDE state or personal machine paths. Use example domains and placeholders.
- Keep changes focused. Do not reformat unrelated code, and never touch unrelated uncommitted work.
- Pre-release changes are full cutovers: update every consumer, fixture, test and document together and remove the replaced implementation. No compatibility shims.
- Personal agent instructions belong in the ignored `AGENTS.local.md` and `.agents/local/`, never in tracked files.

## Code principles

- Give modules, components, composables and classes one clear responsibility. Prefer small cohesive units, composition and explicit dependencies (SOLID).
- Reuse before writing again (DRY): extract genuinely shared behavior, avoid premature abstractions and speculative frameworks.
- Keep functions simple: guard clauses and early returns, well-named variables for non-trivial conditions, no deep nesting.
- Replace repeated runtime string values with named constants or enums kept with their owning domain.
- Fix lint and type failures at the source. Do not add suppression comments or relax thresholds to pass checks.
- Before framework or library decisions, check the installed version in its official documentation (Context7 when available) and prefer existing framework features to custom equivalents.

## Inspector rules

- Never run package code: no include, require, eval or autoload of package files, and never extract an archive to disk. Keep every safety limit in the README intact; changing one needs a test.
- Treat every package as hostile input. Validate and bound all reads; fail with `InspectionFailed` and a documented reason instead of stalling or guessing.
- The report format is a public contract consumed by core and the registry. Change it only together with the README and tests, and tell both consumers.
- Declare a type on every constant, property, parameter and return value. Write comparisons naturally (`$value === 1`). Use a blank line before a `return` that follows another statement. Pint and PHPStan (level 8) enforce this.
- Use concise PHPDoc for array shapes and generics. Keep dependencies minimal and MIT-compatible.

## Verification

- `composer lint` (Pint), `composer stan` (PHPStan) and `composer test` (PHPUnit); `composer check` runs all three. `npm run format:check` for Markdown/JSON formatting.

## Working on a change

1. Make the change on a topic branch, not on `main`. One coherent purpose per branch and commit.
2. Run only the checks the changed paths need. Report what ran, what did not and why.
3. Keep commit messages short (imperative subject). Stage explicit reviewed paths, inspect the staged diff and scan it for secrets before committing. Do not rewrite shared history.

