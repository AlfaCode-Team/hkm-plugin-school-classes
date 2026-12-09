<?php

declare(strict_types=1);

namespace Plugins\SchoolClasses\Application\Services;

use Plugins\SchoolClasses\API\Contracts\SchoolCatalogueContract;
use Plugins\SchoolClasses\API\DTO\ClassRecord;
use Plugins\SchoolClasses\API\DTO\SubjectOfClass;
use Plugins\SchoolClasses\Domain\Catalog\ClassCatalog;
use Plugins\SchoolClasses\Domain\Catalog\ClassSpelling;
use Plugins\SchoolClasses\Domain\Catalog\StoredTeacherIds;
use Plugins\SchoolClasses\Infrastructure\Persistence\CatalogueRepository;

/**
 * Fulfils {@see SchoolCatalogueContract}: the stored half of `school.classes`.
 *
 * READS ONLY. Nothing here writes a grant, a class or a subject. The marks are
 * `school.grading`'s; the grants and the curriculum are written by the legacy
 * admin screens, and porting those writers is a separate, later decision.
 *
 * AUTHORISATION ORDER. Every teacher-scoped method checks the CLASS grant
 * before it looks at anything else, and answers "no" (empty, false, null) when
 * the grant is missing. The sub-subject assignment is a narrower question and
 * is asked second, so a teacher holding no grant cannot learn from a non-empty
 * answer which sub-subjects exist.
 */
final class SchoolCatalogueService implements SchoolCatalogueContract
{
    public function __construct(private readonly CatalogueRepository $repo) {}

    public function canonicalClass(string $raw): ?string
    {
        return ClassSpelling::canonical($raw);
    }

    public function classesOfTeacher(string $teacherId): array
    {
        $teacherId = trim($teacherId);
        if ($teacherId === '') {
            return [];
        }

        // Only a grant already stored in its catalogue spelling is listed. The
        // authorization check (mayTeachClass) matches the canonical spelling
        // and nothing else, so listing a legacy-spelled grant here would show
        // a class the same teacher is then refused. Such a grant is reported by
        // nonCanonicalClassValues() and opened only once it is imported.
        $listed = [];
        foreach ($this->repo->grantedClassValues($teacherId) as $stored) {
            if (ClassSpelling::canonical($stored) === $stored && ! in_array($stored, $listed, true)) {
                $listed[] = $stored;
            }
        }

        return $this->inCatalogueOrder($listed);
    }

    public function mayTeachClass(string $teacherId, string $classLevel): bool
    {
        $teacherId = trim($teacherId);
        $canonical = ClassSpelling::canonical($classLevel);
        if ($teacherId === '' || $canonical === null) {
            return false;
        }

        return $this->repo->hasGrant($teacherId, $canonical);
    }

    public function subjectsOfClass(string $classLevel, ?string $teacherId): array
    {
        $canonical = ClassSpelling::canonical($classLevel);
        if ($canonical === null) {
            return [];
        }

        $teacherId = $teacherId === null ? null : trim($teacherId);
        if ($teacherId !== null && ! $this->mayTeachClass($teacherId, $canonical)) {
            return [];
        }

        $out = [];
        foreach ($this->repo->subjectRowsOfClass($canonical) as $row) {
            $subject = $this->toSubject($row);
            if ($teacherId !== null && ! in_array($teacherId, $subject->teacherIds, true)) {
                continue;
            }
            $out[] = $subject;
        }

        return $out;
    }

    public function subject(int $subSubjectId, string $classLevel, ?string $teacherId): ?SubjectOfClass
    {
        $canonical = ClassSpelling::canonical($classLevel);
        if ($canonical === null) {
            return null;
        }

        $teacherId = $teacherId === null ? null : trim($teacherId);
        if ($teacherId !== null && ! $this->mayTeachClass($teacherId, $canonical)) {
            return null;
        }

        $row = $this->repo->subSubjectRow($subSubjectId);
        // The class is part of the question, not a filter applied afterwards:
        // a sub-subject of another class is "not found", as the legacy's 404 says.
        if ($row === null || (string) $row['class_level'] !== $canonical) {
            return null;
        }

        $subject = $this->toSubject($row);
        if ($teacherId !== null && ! in_array($teacherId, $subject->teacherIds, true)) {
            return null;
        }

        return $subject;
    }

    public function subjectBelongsToClass(int $subSubjectId, string $classLevel): bool
    {
        $canonical = ClassSpelling::canonical($classLevel);
        if ($canonical === null) {
            return false;
        }

        $row = $this->repo->subSubjectRow($subSubjectId);

        return $row !== null && (string) $row['class_level'] === $canonical;
    }

    public function subSubjectName(int $subSubjectId): ?string
    {
        $row = $this->repo->subSubjectRow($subSubjectId);

        return $row === null ? null : (string) $row['sub_name'];
    }

    public function classRecords(): array
    {
        $records = [];
        foreach ($this->repo->classRows() as $row) {
            $ids = StoredTeacherIds::fromStored($row['teacher_id'] !== null ? (string) $row['teacher_id'] : null);
            $records[] = new ClassRecord(
                id: (int) $row['id'],
                classLevel: (string) $row['class_level'],
                section: $row['section'] !== null ? (string) $row['section'] : null,
                // One registered teacher, or none. Two is ambiguous and is
                // reported by the importer rather than resolved here.
                teacherId: count($ids) === 1 ? $ids[0] : null,
            );
        }

        usort($records, fn (ClassRecord $a, ClassRecord $b): int
            => $this->position($a->classLevel) <=> $this->position($b->classLevel)
                ?: strcmp((string) $a->section, (string) $b->section));

        return $records;
    }

    public function nonCanonicalClassValues(): array
    {
        $out  = [];
        $seen = [];
        foreach ($this->repo->storedClassValues() as $stored) {
            $key = $stored['table'] . "\0" . $stored['value'];
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;

            $canonical = ClassSpelling::canonical($stored['value']);
            if ($canonical === $stored['value']) {
                continue;
            }
            $out[] = ['table' => $stored['table'], 'value' => $stored['value'], 'canonical' => $canonical];
        }

        return $out;
    }

    /** @param array<string, mixed> $row */
    private function toSubject(array $row): SubjectOfClass
    {
        return new SubjectOfClass(
            subSubjectId: (int) $row['sub_id'],
            name: (string) $row['sub_name'],
            subjectId: (int) $row['subject_id'],
            groupTitle: (string) $row['group_title'],
            groupSubtitle: $row['group_subtitle'] !== null ? (string) $row['group_subtitle'] : null,
            classLevel: (string) $row['class_level'],
            teacherIds: StoredTeacherIds::fromStored($row['teacher_raw'] !== null ? (string) $row['teacher_raw'] : null),
        );
    }

    /**
     * @param  list<string> $values
     * @return list<string>
     */
    private function inCatalogueOrder(array $values): array
    {
        usort($values, fn (string $a, string $b): int => $this->position($a) <=> $this->position($b));

        return $values;
    }

    /** Catalogue position; a value the catalogue does not know sorts after all of them. */
    private function position(string $classLevel): int
    {
        $at = array_search($classLevel, ClassCatalog::order(), true);

        return $at === false ? PHP_INT_MAX : $at;
    }
}
