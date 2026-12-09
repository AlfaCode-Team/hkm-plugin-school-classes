# Changelog

All notable changes to `hkm-plugin-school-classes`.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [0.1.0] — 2026-12-09
### Added

- **The stored catalogue.** `SchoolCatalogueContract`, served by
  `SchoolCatalogueService` over four reconstructed tables:
  - `classes` (`…000101`) — one row per (class level, section), with ONE
    registered teacher;
  - `class_access` (`…000102`) — teacher-to-class grants, one row per
    (teacher, class), unique at the database;
  - `subjects` (`…000103`) — subject groups;
  - `subject_subsubjects` (`…000104`) — sub-subjects, the unit a mark is filed
    against, keeping the legacy id space.
- **Reads:** `canonicalClass()`, `classesOfTeacher()`, `mayTeachClass()`,
  `subjectsOfClass()`, `subject()`, `subjectBelongsToClass()`,
  `subSubjectName()`, `classRecords()`, `nonCanonicalClassValues()`.
- **Canonical class names.** `Domain\Catalog\ClassSpelling` folds a name to its
  one catalogue value, or refuses it. Injective over the 147 catalogue names.
- **Stored teacher columns, read as the legacy reads them.**
  `Domain\Catalog\StoredTeacherIds` applies the legacy's JSON-array-or-scalar rule.
- **DTOs:** `API\DTO\SubjectOfClass`, `API\DTO\ClassRecord`.
- `RequestConnection` (singleton) and a `TransactionManager` rebound onto it, in
  `Provider::register()`.
- `docs/PORT.md`: the table reconstruction, the access decision, the import
  procedure, the primary-page verdict, the consumer map with adapter samples.

### Changed — behaviour that differs from the legacy, deliberately

- **A teacher's classes are the `class_access` grants.** `classes.teacher_id` is
  the registered teacher and grants nothing. The legacy student list
  (`get_students.php:14`) gates on `classes.teacher_id` instead; see PORT §2.
- **A class name is one spelling.** A name is canonicalised on the way in and
  refused if it is not a catalogue class. The legacy stores whatever was typed.
- **A legacy-spelled stored row grants nothing and shows nothing** until imported.
  The legacy's accent-insensitive collation (`utf8mb4_uca1400_ai_ci`) would match
  `3eme` against `3ème` in SQL; this port compares in PHP and does not.
- **`classes` is unique by (class level, section)** in the database. The legacy
  checks this in PHP only (`register_class.php:66-72`).
- **`class_access` is unique by (teacher, class).** The legacy writes a duplicate
  row if it is asked to.
- **A class has one registered teacher.** `classes.teacher_id` is a single id.
  A legacy JSON array of several is reported by the import, not kept.
- **A JSON object in a teacher column is one literal id**, as the legacy's
  `JSON_TYPE = 'ARRAY'` rule makes it. A JSON array is a list of ids.

### Not reproduced

- **The legacy's cross-school sharing of a class row.** `school_id` as a JSON
  array, and the append in `register_class.php:96-103`. One school per database.
- **The mark writers.** `save_average.php`, `save_average_maternelle.php` and
  `modify_score.php` are `school.grading`'s. They are not ported here, and this
  plugin does not authorise them. Their missing class-access check (PORT §6, F1)
  is recorded for the port that owns them.
- **`classesWithTimes`.** The arrival and departure times come from
  `arrival_times`, which no plugin owns. The class rows are served by
  `classRecords()`.
- **Teacher level, pupils, marks and maxima.** Other ports own them. See
  PORT §5.
- **Writes of any kind.** Grants, classes and curriculum are written by the
  legacy admin screens. Porting those writers is a later decision.

### Known limitations

- **Mutation M26 is not decidable on SQLite.** Removing `ORDER BY` from the
  class-wide sub-subject read is not detected, because the engine's own plan
  already returns legacy order (`docs/PORT.md` §8). A MariaDB plan may differ.
- **M36 is pinned by source, not by behaviour.** SQLite cannot distinguish
  `varchar(255)` from `text`; the declaration is checked in the migration file.
- **Not run against MariaDB.** The suite runs on SQLite. The JSON-equality and
  collation claims in PORT §2 and §3 are read from the SQL, not executed.
- **Not served through a request.** Nothing here has been reached through a
  `Request`. The adapters in PORT §5b are syntax-checked only.
- **Column lengths and defaults are inferred** (PORT §1). Production confirms them.
- **A legacy-spelled row is invisible until imported.** The import is written up
  in PORT §3, and is not run.
- **The grant-versus-registration question is open** for the school's owner
  (PORT §2).

### Verification

- **Unit (`tests/Unit`):** the 170 catalogue tests, unchanged, plus the spelling
  fold, the teacher-column decoder and the migration parity test.
- **Integration (`tests/Integration`):** schema fidelity, the catalogue reads,
  the authorization matrix, the data-quality consistency property, the container
  wiring (including the transient-port shared-connection test), the source
  guardrails and the legacy citations.
- **345 tests, 1162 assertions**: 202 unit, 143 integration (of which 47
  `LegacyClaimsTest` citations and 13 `AuthorizationTest` wrong-caller cases).
- **Falsifiability:** 39 mutations injected one at a time; 37 killed, 1 equivalent
  (M23, proved in `docs/PORT.md` §8b), 1 undecidable on SQLite (M26, §8). Each
  restore was checksum-verified. The runner is not in this repository.
