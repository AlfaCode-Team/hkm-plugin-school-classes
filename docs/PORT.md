# Port status — `school.classes`

**The class catalogue is ported and verified. The stored half is ported and
tested against a real migrated database. It is not yet exercised by a request,
and no legacy writer has been ported.**

What this document decides, in order: which four legacy tables exist and what
each is (§1); which source answers "may this teacher touch this class" (§2);
whether a class name can be canonicalised and what happens to rows already
written in two spellings (§3); whether `encode_primary_scores.php` is a view or
a fourth writer of marks (§4); which consumer interfaces the stored half
satisfies, with an adapter sample for each (§5); what the legacy gets wrong
(§6); what the port cannot fix (§7); what was and was not verified (§8).

Every `file.php:NN` below is read and asserted by `tests/Integration/LegacyClaimsTest.php`,
in both directions.

> **The finding this plugin exists for (F1, §6).** The three legacy mark writers —
> `teacher/save_average.php`, `teacher/save_average_maternelle.php` and
> `teacher/modify_score.php` — contain **no reference to `class_access` or
> `classes`**. Their only authorization is a session check
> (`teacher/save_average.php:31-34`). So **any logged-in teacher can file a mark
> against any class's sub-subject**, and the only relationship checked is that the
> sub-subject belongs to the named class (`teacher/save_average.php:101`). This is
> why `school.grading`'s `SubjectRecognition` could only ever answer "unverified":
> the guard it needs is the class-access question, and the legacy writers never
> ask it. The stored catalogue here answers that question
> (`mayTeachClass`, `subject(…, $teacherId)`); the writers still have to call it.

---

## 1. The tables, reconstructed

None of the four has DDL in the legacy tree (`PORT-PLAN.md` §0, §8). Each is
rebuilt from its INSERT lists and readers, and each migration's docblock
records the evidence. The reconstruction is an inference: production must
confirm lengths and defaults (`PORT-PLAN.md` §8, step 7).

| Table | What it is | Migration | Written by | Read by |
|---|---|---|---|---|
| `classes` | one row per (class level, section), with the registered teacher | `…000101` | `register_class.php:115`, `update_class.php:96`, `edit_class.php:16` | `teacher/encode_primary_scores.php:33` |
| `class_access` | teacher-to-class **grants** — the authority for "may this teacher touch this class" | `…000102` | `save_access.php:131-133` | `teacher/get_subjects_by_class.php:58`, `teacher/teacher_home_page.php:18`, `teacher/manuel_attendance/attendance_fetch_classes.php:16` |
| `subjects` | a subject **group** ("Mathématiques"), with a sub-title | `…000103` | `admin_dash/ajax/save_global_subject.php:111`, `admin_dash/ajax/update_subject_group.php:161`, `admin_dash/ajax/delete_subject_group.php:79` | `teacher/get_subjects_by_class.php` |
| `subject_subsubjects` | a **sub-subject** — the unit a mark is filed against, with its assigned teacher(s) | `…000104` | `admin_dash/ajax/save_global_subject.php:141`, `public/assign_teacher.php:84`, `public/update_subsubject_teacher.php:35`, `tools/update_3sc_curriculum.php:69` | `teacher/period_scores.php:64` (the mark identifier) |

Shape decisions, each with its reason in the migration:

- **No `school_id` anywhere.** One school per database. The legacy shares rows
  across schools (`register_class.php:96-103` appends a second school to an
  existing row). The database is now the scope.
- **`class_access` is one row per (teacher, class)**, not a JSON array. Its only
  writer, `save_access.php:131-133`, writes one teacher per row. The shape
  matches what is written, and lets the repository use no `JSON_CONTAINS`.
- **`classes.teacher_id` is ONE id**, not a JSON array. The legacy array exists
  only because of the cross-school append. The importer keeps a value only when
  the array holds exactly one teacher and reports the rest.
- **`subject_subsubjects.teacher_id` stays text.** It is a JSON array or a bare
  scalar (`assign_teacher.php` writes the array and says so in a comment), and
  is decoded in PHP by `Domain\Catalog\StoredTeacherIds`, applying the legacy's
  own `IF(JSON_VALID(…) AND JSON_TYPE(…) = 'ARRAY', …)` rule
  (`save_access.php:100-101`, `teacher/get_teacher_classes.php:20`). It is not
  normalised because it is written as a whole set from the admin editor, and a
  per-sub-subject teacher set is small.
- **`subject_subsubjects.id` is kept as the mark identifier.**
  `teacher/period_scores.php:64` says a mark's `subject_id` MUST be a sub-subject
  id. `school.grading` stores that id, so the import must not renumber it.
- **No foreign keys.** The legacy has none, and `PORT-PLAN.md` §8 step 5 says not
  to add constraints to a baseline. Uniqueness that matters IS a constraint:
  `class_access (teacher_id, class_level)` and `classes (class_level, section)`,
  which the legacy checks only in PHP (`register_class.php:66-72`).

### Named, but not one of these tables

| Name | What it actually is |
|---|---|
| `class_catalog` | **A PHP file**, `public/class_catalog.php`, not a table. A grep of the legacy finds no SQL statement against it. The catalogue is already ported as `Domain\Catalog\ClassCatalog`. |
| `arrival_times` | A real table, read by `public/api/get_classes.php:49-50` to attach arrival and departure times to each class. **No plugin owns it**, so the times are outside this port. See §5, `classesWithTimes`. |
| `teachers.teacher_level` | A column on `teachers`, which `school.people` would own. Outside this port. |
| `cotation`, `student_scores` | The maxima and the marks: `school.grading`. |

---

## 2. Decision — which source says "may this teacher touch this class"

**Decision: `class_access` is the authority. `classes.teacher_id` is the class's
registered teacher, and is not used for authorization.** This is the position
the port takes; it is not hidden behind a choice of default.

### The evidence

The two sources are read by different live code, and they disagree.

**Honours `class_access`** — every routed mark-entry and class-membership reader:

- `teacher/get_subjects_by_class.php:58` refuses with 403 unless the teacher has a
  `class_access` row for the class. This is the gate in front of the marks screen.
- `teacher/encode_primary_scores.php:19` builds the list of classes the primary
  mark-entry page shows from `class_access`.
- `routing/routes.php:184` routes the home page `enseignant/accueil` to
  `teacher/teacher_home_page.php`, which counts classes through `class_access`
  (`teacher/teacher_home_page.php:18` joins it to `classes`; `:53` filters it
  with the JSON rule).
- `teacher/manuel_attendance/attendance_fetch_classes.php:16` lists attendance
  classes from `class_access`.

**Honours `classes.teacher_id`** — the one routed student list:

- `routing/routes.php:481` routes `lire-eleves` to `get_students.php`, and
  `get_students.php:14-16` refuses with "Unauthorized access to class" unless
  `SELECT 1 FROM classes WHERE teacher_id = :tid AND class_level = :class` finds
  a row. Its comment calls the check "Optional", but the code throws.

**Where the two sources disagree, in practice:**

- A teacher granted a class in `class_access` but not registered on its `classes`
  row can open the subjects and enter marks, and is refused the student list.
- The equality test in `get_students.php:14` is also applied to a column that
  `register_class.php:118-122` writes as a JSON array (`json_encode([$teacher_id])`).
  Read as written, `teacher_id = 'T-1'` does not match `["T-1"]`. **This is a
  source-read conclusion, not an executed one** (§8). If it holds, the student
  list refuses the registered teacher of every class created through the form.

### Why `class_access` and not the other

1. Every ROUTED reader that decides what a teacher may SEE or ENTER gates on
   `class_access`. `classes.teacher_id` gates one routed endpoint, and that is
   the one that does not match what the rest of the system grants.
2. `save_access.php` is the only grant writer. The admin's access screen writes
   it, so an administrator's decision is recorded there and nowhere else.
3. `classes.teacher_id` is written when a class is registered or edited, by the
   person doing the registering. It records who created the class row, which is
   not the same question as who may teach it.

The consequence for the port is recorded in the contract. `classesOfTeacher`,
`mayTeachClass`, `subjectsOfClass` and `subject` all read `class_access`.
`ClassRecord::$teacherId` reports the registered teacher and says in its
docblock that it is not a grant.

**Open question for the owner:** if the school's intent is that the registered
teacher is always also granted, then `register_class` should write the grant
too, and the two sources become one. The port does not make that change,
because it would be a behaviour change on a write path that is not ported.

---

## 3. Canonical class names

### Can they be canonicalised? Yes, with a rule that refuses to guess.

`Domain\Catalog\ClassSpelling::canonical()`:

- an exact catalogue value is its own canonical spelling;
- any other name is folded (trimmed, lower-cased with `mb_strtolower`, accents
  removed, whitespace collapsed) and looked up in an index of the catalogue's
  own folds;
- a name whose fold matches no catalogue value is **refused** (null), not
  matched against the legacy PATTERNS. A pattern answers "which track" and never
  "which class value", so it cannot name the row to write.

The fold is **injective over all 147 catalogue names**. `ClassSpellingTest`
asserts it, and `ClassSpelling::index()` throws at first use if a future catalogue
edit ever makes two values fold to one key. A guess between two classes is
therefore impossible by construction, not by care.

`"3eme année primaire"` and `"3ème année primaire"` both canonicalise to
`3ème année primaire`. This is the pair `school.grading`'s CHANGELOG records.

### What the port does with it

- **Requests are canonicalised.** Every `$classLevel` argument goes through
  `canonicalClass()` first, so a caller who types the old spelling asks the same
  question (`DataQualityTest::a_legacy_spelling_in_a_request…`).
- **Stored rows are NOT rewritten.** A stored row in a legacy spelling is not
  shown to any teacher and does not grant access. It is reported by
  `nonCanonicalClassValues()`. This is deliberate: the authorization check
  matches the canonical value only, and a listing that canonicalised legacy grants
  would show a class the same teacher is then refused (a defect found and fixed
  while writing `DataQualityTest`; see CHANGELOG).

### What happens to existing rows in two spellings — the import, not run

Rewriting `class_level` is **not** a single-table change. `school.grading` keys
its maxima and marks by the same string (`grade_scales.class_level`,
`student_marks.class_level`), and `students.class` is a free-text copy of the
class name (`PORT-PLAN.md` S9). An import that rewrites only `classes`,
`class_access` and `subjects` would orphan every mark filed under the old
spelling.

The import, in order, for each `(legacy, canonical)` pair from
`nonCanonicalClassValues()`:

1. Run the report first and read it. A value with `canonical: null` is a class
   the catalogue does not know; it is a human decision, not a rewrite.
2. Rewrite in **this** database, in one transaction: `classes`, `class_access`
   and `subjects`, then `grade_scales` and `student_marks` (school.grading, both
   carry `class_level`), then `students.class` in the central student table.
   `mark_corrections` is not rewritten: it refers to a mark by id and has no
   class column of its own.
3. Merge, do not overwrite, where a canonical row already exists:
   `class_access` unions its teacher ids (the unique pair makes a duplicate a
   conflict to resolve, not a silent insert), and `classes` with the same
   `(class_level, section)` keeps the first registered teacher and REPORTS a
   second one that differs.
4. Re-run the report. It must be empty.

Proposed SQL (**not run**, and nothing in this repository runs it), for one pair:

```sql
-- proposal only; review against the production schema before any use
START TRANSACTION;
UPDATE class_access SET class_level = '3ème année primaire'
 WHERE class_level = '3eme année primaire';           -- unique pair: duplicates fail here, by design
UPDATE classes SET class_level = '3ème année primaire'
 WHERE class_level = '3eme année primaire';
UPDATE subjects SET class_level = '3ème année primaire'
 WHERE class_level = '3eme année primaire';
-- school.grading tables, same pair:
UPDATE grade_scales SET class_level = '3ème année primaire' WHERE class_level = '3eme année primaire';
UPDATE student_marks SET class_level = '3ème année primaire' WHERE class_level = '3eme année primaire';
-- COMMIT only after the report comes back empty
COMMIT;
```

### The collation caveat

The production schema uses `utf8mb4_uca1400_ai_ci`, which is case- AND
accent-insensitive (`public/admin_archive.sql:32`, `PORT-PLAN.md` S5). In SQL,
`'3eme année primaire' = '3ème année primaire'` is therefore **true** on the
legacy, and the legacy's own grading guard (`teacher/save_average.php:101`) matches
across the two spellings. This port compares in PHP, where they differ. So the
port is stricter than the legacy on a stored row in the wrong spelling: the
legacy would have matched it, this port refuses it until imported. That is the
intended direction, and it is recorded as a deliberate change (CHANGELOG). The
claim that the legacy matches across spellings is source-read, not executed (§8).

---

## 4. `encode_primary_scores.php` — a view, not a fourth writer

**Verdict: a view.** It is the primary mark-entry screen, and it is cited by no
plugin. It issues no write itself.

Evidence, measured over the 1,621-line file:

- It contains **no** `INSERT`, `UPDATE`, `DELETE` or `REPLACE` against any table.
  Its only `student_scores` reference is a `SELECT` inside `getClassPercentage()`
  (a progress bar).
- Its single write path is one `fetch` at `teacher/encode_primary_scores.php:1554`:
  `fetch('enregistrer-moyenne', { method: 'POST', … })`. That relative URL is
  `enseignant/enregistrer-moyenne` (the page is `enseignant/saisir-primaire-notes`),
  and `routing/routes.php:194` maps it to `teacher/save_average.php`.
- Every other `fetch` in the file is a read helper, mapped in `routing/routes.php`
  to a read-only file (`lire-periode-max`, `lire-prof-restant`,
  `lire-utilise-evaluation-types-jour`, `verif-cotation`, `lire-matieres-par-classe`,
  `lire-eleves-par-classe`).

So the primary screen is a CLIENT of `save_average.php`, which `school.grading`
already ports. Grading's finding stands: there are three implementations of one
ruleset (`save_average`, `save_average_maternelle`, `modify_score`), and this page
adds no fourth. It is still worth recording what the page does on its own:

- It selects its screen by **display name**: `stripos($cl, 'primaire')` at
  `teacher/encode_primary_scores.php:25` and `:396`. That is the regex
  `school.classes` exists to replace (`ClassCatalog::gradingSystemFor`). A class
  renamed in the UI would drop off this screen silently.
- It reads `class_access` with an **unguarded** `JSON_CONTAINS(teacher_id, :tid)`
  at `teacher/encode_primary_scores.php:19`, with no `JSON_VALID` guard. The
  guarded form is at `teacher/get_teacher_classes.php:20`. Whether an unguarded
  call errors on a bare-scalar row is **not verified** (§8).

---

## 5. Consumers — what the stored half satisfies

Each interface below was opened and read before this table was written. The
adapter samples are in §5b. The samples are untested in their own plugins: they
are written for the next engineer to paste, and each was checked only for
syntax (§8).

| Consumer interface | Status | Why |
|---|---|---|
| `school.grading` `SubjectRecognition::belongsToClass()` | **SERVED** | `subjectBelongsToClass()` answers the question the legacy's 404 answers (`teacher/save_average.php:101`). |
| `school.grading` `SubjectRecognition::nameOf()` | **SERVED** | `subSubjectName()`. |
| `school.grading` `ClassRecognition` | **Already served** | `CatalogueClassRecognition` (grading's own adapter) over the pure `SchoolClassesContract`. Nothing new is needed here. |
| `school.bulletin` `ClassRecognition::isKnownClass()` | **Already served** | `SchoolClassesContract::isKnownClass()`, pure. |
| `school.bulletin` `SubjectMaximum` | **PARTIAL** | `subjectId` and `subjectName` are served by `subjectsOfClass()`. The `figures` (the six stored maxima) are `cotation`, which is `school.grading`'s. The adapter sample leaves `figures` empty and says so. |
| `school.bulletin` `PupilInClass` | **NOT SERVED** | Pupils are `students`, which no port owns. |
| `school.bulletin` `MarkSheet` | **NOT SERVED** | Marks and maxima are `school.grading`'s. Its published contract declared no read methods at the time, as the bulletin's own `MarkSheet` docblock records. |
| `school.bulletin` `RawSubjectMark` | **NOT SERVED** | `student_scores` is `school.grading`'s. |
| `school.ai-planner` `TeachingCatalogue::mayTeachClass()` | **SERVED** | Direct. |
| `school.ai-planner` `TeachingCatalogue::subject()` | **SERVED** | Maps to the planner's `CatalogueSubject`. Pinned to the teacher's own assignment, as the planner asks. |
| `school.ai-planner` `TeachingCatalogue::subjectsOfClass()` | **SERVED** | Same mapping. |
| `school.ai-planner` `TeachingCatalogue::teacherLevel()` | **NOT SERVED** | `teachers.teacher_level` is on the `teachers` table, which no port here owns. The adapter must answer from `school.people`. |
| `school.api-v1` `SchoolRecords::classesWithTimes()` | **NOT SERVED** | Times come from `arrival_times`, which no plugin owns. `classRecords()` serves the class rows; the times must be joined from the table's owner. |

**Score: 6 served outright, 2 already served by existing contracts, 1 partial, 4
not served.** The four not served are not classes questions, and forcing them
into this contract would make `school.classes` a second owner of marks, students
and teachers.

### 5b. Adapter samples

These are for the next engineer. They are written against the contracts as they
are in this repository. The namespaces are those of the consumer plugins.

**`school.grading` — `SubjectRecognition` (closes the guard)**

```php
final readonly class CatalogueSubjectRecognition implements SubjectRecognition
{
    public function __construct(private SchoolCatalogueContract $catalogue) {}

    // false, not null: an unknown class or sub-subject is a refusal, as the legacy's 404 is.
    public function belongsToClass(int $subjectId, string $classLevel): ?bool
        { return $this->catalogue->subjectBelongsToClass($subjectId, $classLevel); }

    public function nameOf(int $subjectId): ?string
        { return $this->catalogue->subSubjectName($subjectId); }
}
// Provider::register() of the project:  $container->bind(SubjectRecognition::class,
//   static fn($c) => new CatalogueSubjectRecognition($c->make(SchoolCatalogueContract::class)));
```

With this bound, `UnverifiedSubjects` is no longer the one that answers. The
data-quality count then stops being "every mark" and becomes "marks the guard
could not check", which is zero for new marks by construction. A count for the
marks ALREADY stored needs the guard run over them, not the adapter alone:

```sql
-- every stored mark whose sub-subject does not belong to its class (proposal, run against the tenant DB)
SELECT m.id, m.class_level, m.subject_id
  FROM student_marks m
  LEFT JOIN subject_subsubjects ss ON ss.id = m.subject_id
  LEFT JOIN subjects s ON s.id = ss.subject_id
 WHERE s.class_level IS NULL OR s.class_level <> m.class_level;
```

**`school.bulletin` — `ClassRecognition` (served by the pure contract)**

```php
final readonly class CatalogueClassRecognition implements ClassRecognition
{
    public function __construct(private SchoolClassesContract $classes) {}
    public function isKnownClass(string $className): bool { return $this->classes->isKnownClass($className); }
}
```

**`school.bulletin` — `SubjectMaximum` (partial: the figures are grading's)**

```php
// $figures stays empty here. The six stored maxima are school.grading's cotation.
$maxima = array_map(
    static fn (SubjectOfClass $s): SubjectMaximum => new SubjectMaximum(
        subjectId: $s->subSubjectId,
        subjectName: $s->name,
        figures: [],
    ),
    $catalogue->subjectsOfClass($className, null),
);
```

**`school.ai-planner` — `TeachingCatalogue` (three of four methods)**

```php
final readonly class CatalogueTeachingCatalogue implements TeachingCatalogue
{
    public function __construct(private SchoolCatalogueContract $catalogue, private PeopleTeacherLevel $people) {}

    public function teacherLevel(string $teacherId): ?string { return $this->people->levelOf($teacherId); } // school.people, not served here
    public function mayTeachClass(string $teacherId, string $classLabel): bool { return $this->catalogue->mayTeachClass($teacherId, $classLabel); }
    public function subject(int $subjectId, string $classLabel, ?string $teacherId): ?CatalogueSubject
    {
        $s = $this->catalogue->subject($subjectId, $classLabel, $teacherId);
        return $s === null ? null : new CatalogueSubject($s->subSubjectId, $s->name, $s->groupTitle, $s->teacherIds);
    }
    public function subjectsOfClass(string $classLabel, ?string $teacherId): array
    {
        return array_map(
            static fn ($s): CatalogueSubject => new CatalogueSubject($s->subSubjectId, $s->name, $s->groupTitle, $s->teacherIds),
            $this->catalogue->subjectsOfClass($classLabel, $teacherId),
        );
    }
}
```

`PeopleTeacherLevel` is a placeholder for whatever `school.people` publishes;
the planner's `UnwiredTeachingCatalogue` default is the fail-closed behaviour
for it until then.

**`school.api-v1` — `SchoolRecords::classesWithTimes()` (rows only; times are not served)**

```php
// The class rows are served. The arrival and departure times are NOT: join them from
// arrival_times, which has no owner in this workspace. Until one exists, do not
// fabricate times — return the rows without them and let the caller decide.
$rows = array_map(
    static fn (ClassRecord $c): array => [
        'id' => $c->id, 'class_level' => $c->classLevel, 'section' => $c->section, 'teacher_id' => $c->teacherId,
        'arrival_time' => null, 'departure_time' => null,
    ],
    $catalogue->classRecords(),
);
```

---

## 6. Legacy findings

Each is read from source and cited. None has been observed running.

### F1 — The mark writers do not check class access (security)

`teacher/save_average.php`, `teacher/save_average_maternelle.php` and
`teacher/modify_score.php` contain **no reference to `class_access` or `classes`**.
Their only authorization is that a session exists (`teacher/save_average.php:31-34`). A
logged-in teacher can file a mark, through the write path and not the screen,
against any class's sub-subject. The one relationship checked is that the
sub-subject belongs to the named class (`teacher/save_average.php:101`), and not that
the teacher may teach that class, or was assigned that sub-subject.

The read paths DO check (`teacher/get_subjects_by_class.php:58`). The write paths do
not. This port cannot close it, because the writers are `school.grading`'s; it
exposes what the writer must ask (`mayTeachClass`, `subject(…, $teacherId)`).

### F2 — The grant the writer checks is an integer

`teacher/save_average.php:34` casts the session teacher id with `(int)`. Teacher ids are
`varchar(50)` (`PORT-PLAN.md` S6). A string id that is not numeric becomes `0`,
and `0` is what the write is then filed under. The port keeps teacher ids as strings.

### F3 — Two sources of "my classes", and they disagree

§2. `get_students.php:14-16` refuses a teacher the marks screen accepts.

### F4 — A class renamed in the UI moves its calendar

`teacher/encode_primary_scores.php:25` and `:396` select by `stripos($cl, 'primaire')`.
`school.classes` answers by catalogue section (`ClassCatalog::gradingSystemFor`).

### F5 — Class names are spelled freely on write

`register_class.php:43` takes `class_level` as typed, with no check against the
catalogue. Only `section` is checked (`register_class.php:51`). Two spellings of
one class can be stored. §3.

### F6 — Uniqueness exists only in PHP

`register_class.php:66-72` checks `(class_level, section)` before inserting. Two
concurrent requests can both pass the check. The port adds the unique constraint
(`classes`, `class_access`).

### F7 — A student's class is a free-text copy

`students.class` is not a key to `classes` (`PORT-PLAN.md` S9). Renaming a class
does not move its students. An import must rewrite it (§3).

### F8 — A missing grant is indistinguishable from an empty class

`save_access.php:131-133` writes one row per teacher. A teacher who has been
removed from a class has no row, and `teacher/get_subjects_by_class.php:58` returns the
same 403 whether the class does not exist or the teacher is not granted it. The
port's `subjectsOfClass` returns the same `[]` for both, which is the fail-closed
choice, but it means the port cannot tell an operator WHICH.

---

## 7. What the port cannot fix

- **The mark writers' authorization (F1).** They are `school.grading`'s, and the
  fix is a call to `mayTeachClass` and `subject(…, $teacherId)` in each writer.
- **Teacher level, pupils, marks, maxima, arrival times.** Other ports own them.
- **The historical marks filed in a legacy spelling.** The port can report them
  and cannot rewrite them without the cross-plugin import in §3.
- **The `classes.teacher_id` versus `class_access` question.** The port decides
  for `class_access`; the owner must confirm it (§2).
- **Production's real column lengths and defaults.** Inferred (§1).

---

## 8. What was verified, and what was not

**Verified by execution:**

- The catalogue is unchanged: the pure contract and `ClassCatalogTest`'s golden
  fixture still pass (`tests/Unit`).
- The fold is injective over the 147 catalogue names (`ClassSpellingTest`).
- The four migrations build on a real SQLite database through `MigratedSqlite`,
  and the uniqueness the port relies on is enforced there (`SchemaFidelityTest`).
- The authorization rules hold against that database, one wrong-caller test per
  teacher-scoped method (`AuthorizationTest`).
- The `RequestConnection` and `TransactionManager` are shared through a real
  `ModuleContainer` with a transient port binding (`ContractWiringTest`).
- Every `file.php:NN` citation in this plugin is read from the legacy tree and the
  line contains the quoted text (`LegacyClaimsTest`).

**Limitations the suite cannot decide (SQLite):**

- **M36 — `varchar(255)` vs `text` on `subject_subsubjects.teacher_id`.** SQLite
  stores both as `TEXT`, so the type test cannot tell them apart. The declaration
  is pinned by reading the migration source (`SchemaFidelityTest`). MariaDB would
  truncate a long JSON array at 255 characters; that is not executed here.
- **M26 — `ORDER BY` removed from `CatalogueRepository::subjectRowsOfClass`.**
  Not decidable on SQLite. The query plan drives from `subjects` through
  `idx_subjects_class` and then `subject_subsubjects` through `idx_subsub_subject`
  (checked with `EXPLAIN QUERY PLAN`). Both indexes order by rowid, and rowid is
  the legacy sort key, so the unordered result equals the ordered one on this
  engine. `CatalogueFlowTest::the_class_wide_list_is_ordered_by_group_then_sub_subject_even_when_ids_interleave`
  pins the contract with interleaved ids, but it passes with the mutant in place.
  A MariaDB plan may differ; that is not verified.

**NOT verified:**

- **Against MariaDB at all.** The suite runs on SQLite. Every statement the
  legacy runs against `JSON_CONTAINS`, `JSON_VALID` and `JSON_TYPE` is
  source-read. A scratch MariaDB was attempted and aborted: its socket path under
  the scratchpad exceeds the 103-character limit. The user's own development
  server was not used, and nothing was run against it.
- **The MariaDB behaviour claims:** that `teacher_id = 'T-1'` does not match a
  stored `["T-1"]` (§2); that the utf8mb4 collation makes the two spellings equal
  (§3); that an unguarded `JSON_CONTAINS` errors on a bare scalar (§4). All three
  are conclusions from the SQL, not from a run.
- **Any request.** Nothing here has been served through a `Request`. The consumer
  adapters in §5b are syntax-checked only, in the scratchpad, and have not been
  wired into their plugins, which were not changed.
- **Production's column lengths, defaults and indexes** (§1).

---

## 8b. Falsifiability — mutation totals

39 mutations were injected, one at a time, into the code, each reverting one
decision. The full suite ran against each, and the original bytes were restored
and their checksum verified after every one (the runner is not part of this
repository).

| Outcome | Count | Which |
|---|---|---|
| Killed (red, for the reason injected) | **37** | every mutant except M23 and M26 |
| Equivalent | **1** | M23 — the exact-catalogue-value short-circuit in `ClassSpelling::canonical()` |
| Survived, decidable only on another engine | **1** | M26 — `ORDER BY` removed from `subjectRowsOfClass` (§8) |

**M23 is equivalent, and the proof is this.** `ClassSpelling::index()` maps
`fold(v) => v` for every catalogue value `v`, and `indexOf()` refuses any two
values that fold to the same key, so the index is injective. Therefore for a
catalogue value the fold lookup returns that value itself, which is what the
exact-value branch returns. For a string that is not a catalogue value, the
exact branch does not fire in either version. The branch is redundant, so
removing it changes no output.

**M36 is counted as killed**, by a source-level pin, because it is decidable that way
(§8). It is a limitation of the engine, not a survivor.

## 9. Defects found in this port's own work

Recorded here because they are the kind a clean suite does not show.

- A `DataQualityTest` assertion compared two arrays of objects with `assertSame`,
  which compares identity. It failed for a reason in the test, not the code.
- The grant listing canonicalised a legacy-spelled grant for display, but the
  authorization check matched only the canonical spelling. A teacher was shown a
  class they were then refused. Found by the consistency test, and fixed by listing
  only canonical grants.
- A consistency test that became vacuous after that fix (no teacher left a
  non-empty list to check) was caught by PHPUnit's risky-test report and made
  non-vacuous.
- The JSON decoder treated a JSON object as a list. The legacy's rule is
  `JSON_TYPE = 'ARRAY'`, so `{"a":1}` is one literal id. Caught by a unit test.
- Two citations were wrong: one pointed at the wrong range of the registration
  writer, and one at the comment block above a teacher-column query rather than the
  query itself. Caught by reading the cited lines.

---

## 10. Kernel note

`TransactionManager::commit()` decrements `$depth` before `$this->db->commit()`,
so a throwing commit leaves the PDO transaction open (the note in the brief). This
port is read-only and does not commit, so it does not reach this plugin today. The
future mark-writer port must work around it or it will be wrong at the first failed commit.
