<?php

declare(strict_types=1);

namespace Plugins\SchoolClasses\API\Contracts;

use Plugins\SchoolClasses\API\DTO\ClassRecord;
use Plugins\SchoolClasses\API\DTO\SubjectOfClass;

/**
 * The STORED half of `school.classes`: which classes exist, which teacher may
 * touch which class, and which sub-subjects a class has.
 *
 * ════════════════════════════════════════════════════════════════════════════
 * A SEPARATE CONTRACT, DELIBERATELY
 * ════════════════════════════════════════════════════════════════════════════
 *
 * {@see SchoolClassesContract} is pure, declared data and is consumed as such
 * (school.grading builds `new SchoolClassesService()` in its own suites). It
 * stays exactly as it was. Everything that needs a database is here, so a
 * consumer that only needs the catalogue never acquires a database dependency
 * it does not use.
 *
 * ════════════════════════════════════════════════════════════════════════════
 * FAILS CLOSED
 * ════════════════════════════════════════════════════════════════════════════
 *
 * Every method that takes a teacher answers "no" for a teacher without a grant
 * on the class: an empty list, `false`, or `null`. None of them throws for a
 * missing grant, because the caller's correct response is to render nothing,
 * not to fail the page. None answers "yes" by default.
 *
 * ════════════════════════════════════════════════════════════════════════════
 * CLASS NAMES ARE CANONICALISED ON THE WAY IN
 * ════════════════════════════════════════════════════════════════════════════
 *
 * Every `$classLevel` argument is canonicalised first ({@see canonicalClass()}),
 * so `"3eme année primaire"` and `"3ème année primaire"` ask the same question.
 * A name that is not a catalogue class answers "no" everywhere.
 */
interface SchoolCatalogueContract
{
    /** The catalogue spelling of a class name, or null if it is not one class. */
    public function canonicalClass(string $raw): ?string;

    /**
     * Every class this teacher holds a grant for, canonical, in catalogue order.
     *
     * @return list<string>
     */
    public function classesOfTeacher(string $teacherId): array;

    /** Does this teacher hold a grant for this class? */
    public function mayTeachClass(string $teacherId, string $classLevel): bool;

    /**
     * The sub-subjects of a class, grouped and ordered as the legacy orders them.
     *
     * `$teacherId` null is the class-wide list. Non-null narrows it to the
     * sub-subjects assigned to that teacher, and returns `[]` unless the teacher
     * holds the class grant — the grant is checked before the assignment.
     *
     * @return list<SubjectOfClass>
     */
    public function subjectsOfClass(string $classLevel, ?string $teacherId): array;

    /**
     * One sub-subject, only if it belongs to THIS class.
     *
     * With `$teacherId`, the teacher must also hold the class grant AND be
     * assigned to the sub-subject, or the answer is null.
     */
    public function subject(int $subSubjectId, string $classLevel, ?string $teacherId): ?SubjectOfClass;

    /**
     * Is this sub-subject taught in this class?
     *
     * The question `school.grading`'s SubjectRecognition asks, and the one the
     * legacy answers with a 404 at `teacher/save_average.php:101`.
     */
    public function subjectBelongsToClass(int $subSubjectId, string $classLevel): bool;

    /** The sub-subject's name, or null if there is no such sub-subject. */
    public function subSubjectName(int $subSubjectId): ?string;

    /**
     * Every registered class, in catalogue order (unknown values last, by name).
     *
     * @return list<ClassRecord>
     */
    public function classRecords(): array;

    /**
     * Stored class values that are NOT the catalogue spelling — the rows an
     * import must rewrite, and the rows a reader silently misses.
     *
     * @return list<array{table: string, value: string, canonical: string|null}>
     */
    public function nonCanonicalClassValues(): array;
}
