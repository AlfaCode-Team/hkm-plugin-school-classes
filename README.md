# hkm-plugin-school-classes

> Solves **`school.classes`** · namespace **`Plugins\SchoolClasses\`** · on-demand GDA module
> Family: Elimu / school domain

The class catalog (12 sections), classes, subjects, sub-subjects and teacher-to-class grants.

## Status

> Full detail, decisions and evidence: [`docs/PORT.md`](docs/PORT.md).

Two contracts, one plugin:

| Contract | Half | State |
|---|---|---|
| `SchoolClassesContract` | The catalogue: 12 sections, 38 tracks, 147 classes, labels, promotion, grading system, grouping | **Done and verified.** Pure declared data; no database. Unchanged by this work. |
| `SchoolCatalogueContract` | The stored catalogue: `classes`, `class_access` grants, `subjects`, `subject_subsubjects` | **Ported, tested on a migrated SQLite database.** Reads only. Not yet served through a request. |

The stored half's four tables are reconstructed from legacy queries, because the
legacy tree has no DDL for them. They are in `database/tenant-template/` only:
per-school, created by `tenant:migrate`. `database/migrations/` is empty.

Which source decides "may this teacher touch this class" is `class_access`. The
reasoning, and the disagreement with `classes.teacher_id` it resolves, is in
`docs/PORT.md` §2.

### How the catalogue was verified

The legacy Elimu app cannot be run — its database was built by hand on
production and there is no dump — so there is normally no oracle to check a port
against. `class_catalog.php` and `teacher/period_helpers.php` are the exception:
they are **pure functions with no database**, so both implementations were run
side by side and compared.

```bash
php tools/diff-against-legacy.php   # needs the legacy tree; prints IDENTICAL or the mismatches
php tools/regenerate-fixture.php    # re-records tests/fixtures/legacy-class-catalog.json
vendor/bin/phpunit --testsuite unit         # 202 tests; runs WITHOUT the kernel or the legacy tree
vendor/bin/phpunit --testsuite integration  # 143 tests; needs the kernel autoloader beside the workspace
```

`tests/fixtures/legacy-class-catalog.json` is a **golden file** recorded from the
legacy source: 147 classes, 38 tracks, every known legacy misspelling and the
blank/unknown edge cases. A test failure means the port drifted — do not
regenerate the fixture to make one pass.

That comparison found two real bugs in the first draft of this port, which is
why it exists:

- `group()` sorts each bucket `SORT_NATURAL | SORT_FLAG_CASE`, so `Maternelle`
  comes back **GS, MS, PS** — reading order, not progression order — and it keeps
  every track including the empty ones, plus an `ungrouped` bucket.
- `labelFor()` does **not** trim its input. It returned `''` where the legacy
  function returns `'   '`. Harmless alone, but the label is printed onto a
  bulletin, so it may not quietly rewrite what it was given.

### The one deliberate behaviour change

`gradingSystemFor()` replaces `isPrimaryLevel()`, which decided a class's entire
academic calendar by regex on its **display name**:

```php
stripos($cl, 'maternelle') !== false || preg_match('/\bprimaire\b/ui', $cl)
```

The answer now comes from the catalogue, so renaming a class in the UI cannot
move its marks onto a different calendar. The outcome is identical for all 147
known classes and every legacy misspelling — the fixture proves it — but the
mechanism is no longer a string match on a label.

## Where it comes from

| | |
|---|---|
| Legacy source | `public/class_catalog.php` (513 lines), `register_class.php`, `save_access.php`, `assign_teacher.php`, `admin_dash/ajax/save_global_subject.php` and the teacher readers |
| Legacy tables | `classes`, `class_access`, `subjects`, `subject_subsubjects`. `class_catalog` is a PHP file, not a table. |

The port plan, the reconstructed domain model and the per-plugin recipe live in
the **ElimuSystem** repository: `PORT-PLAN.md` and `PLUGIN-PLAN.md`.

## Requires

- `database.management`
- `school.directory`

Declared as module **domains**, never port or contract class names. An unknown
domain fails the boot.

## Using it

```jsonc
// the consumer's module.json / proj.json
{ "requires": ["school.classes"] }
```

```php
// pure catalogue
$svc = $container->make(\Plugins\SchoolClasses\API\Contracts\SchoolClassesContract::class);

// stored catalogue: every teacher-scoped method answers "no" without a class grant
$cat = $container->make(\Plugins\SchoolClasses\API\Contracts\SchoolCatalogueContract::class);
$cat->mayTeachClass($teacherId, '3ème année primaire');
```

## Installing

```bash
hkm plugins enable SchoolClasses <project>
```
