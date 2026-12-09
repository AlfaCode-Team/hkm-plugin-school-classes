<?php

declare(strict_types=1);

namespace Plugins\SchoolClasses\API\DTO;

/**
 * One sub-subject of a class, with its group — the unit a mark is filed against.
 *
 * `subSubjectId` is the id a mark carries (`subject_subsubjects.id`), the one
 * `school.grading` stores as `subject_id`. It is NOT `subjectId`.
 */
final readonly class SubjectOfClass
{
    /** @param list<string> $teacherIds the teachers assigned to this sub-subject */
    public function __construct(
        public int $subSubjectId,
        public string $name,
        public int $subjectId,
        public string $groupTitle,
        public ?string $groupSubtitle,
        public string $classLevel,
        public array $teacherIds,
    ) {}
}
