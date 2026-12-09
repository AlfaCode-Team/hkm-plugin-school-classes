<?php

declare(strict_types=1);

namespace Plugins\SchoolClasses\Application\Services;

use Plugins\SchoolClasses\API\Contracts\SchoolCatalogueContract;
use Plugins\SchoolClasses\API\Contracts\SchoolClassesContract;
use Plugins\SchoolClasses\API\DTO\ClassCataloguePage;
use Plugins\SchoolClasses\API\DTO\ClassGrantsPage;
use Plugins\SchoolClasses\API\DTO\SubjectOfClass;
use Plugins\SchoolClasses\Domain\Catalog\ClassSpelling;
use Plugins\SchoolClasses\Domain\Catalog\StoredTeacherIds;
use Plugins\SchoolClasses\Infrastructure\Persistence\CatalogueRepository;

/**
 * The read model behind the two admin pages: the class register and the
 * teacher-to-class grants.
 *
 * INTERNAL. It is bound with `bindInternal` and reached only by this module's
 * own controller ({@see \Plugins\SchoolClasses\Infrastructure\Http\Controllers\ClassesFlowController}),
 * so it adds nothing to the published contracts. A sibling's test double of
 * {@see SchoolCatalogueContract} is not affected by anything here.
 *
 * READS ONLY. Nothing on these pages writes a class or a grant.
 *
 * SPELLINGS ARE SHOWN, NOT HIDDEN. Every row carries the catalogue spelling it
 * is listed under, and where the stored value differs, the stored value too. A
 * grant stored in a legacy spelling is listed separately, because
 * `mayTeachClass()` cannot see it: a grant nobody can see is worse than one
 * the page reports as broken.
 */
final class ClassRegisterService
{
    private const UNCATALOGUED = 'Hors catalogue';

    public function __construct(
        private readonly CatalogueRepository $repo,
        private readonly SchoolCatalogueContract $catalogue,
        private readonly SchoolClassesContract $rules,
    ) {}

    /**
     * The class register: registered classes grouped by track, the stored
     * spellings that are not canonical, and — when a class is asked for — its
     * subject tree.
     */
    public function cataloguePage(?string $requested): ClassCataloguePage
    {
        $requested = $requested === null ? null : trim($requested);
        $rows      = $this->registrations();

        $levels = array_values(array_unique(array_map(
            static fn (array $r): string => $r['classLevel'],
            $rows,
        )));
        $trackOf = $this->trackOf($levels);
        $position = array_flip($this->rules->classOrder());

        $groups = [];
        foreach ($rows as $row) {
            $label = $trackOf[$row['classLevel']] ?? self::UNCATALOGUED;
            $groups[$label][] = $row;
        }

        $ordered = [];
        foreach ($this->rules->groupClasses($levels)['groups'] as $group) {
            if (isset($groups[$group['label']])) {
                $ordered[] = $this->section($group['label'], $groups[$group['label']], $position);
            }
        }
        if (isset($groups[self::UNCATALOGUED])) {
            $ordered[] = $this->section(self::UNCATALOGUED, $groups[self::UNCATALOGUED], $position);
        }

        $registeredCatalogue = array_values(array_filter(
            $levels,
            fn (string $level): bool => isset($position[$level]),
        ));

        $selected = null;
        if ($requested !== null && $requested !== '') {
            $canonical = $this->catalogue->canonicalClass($requested);
            $selected  = [
                'requested'  => $requested,
                'classLevel' => $canonical,
                'subjects'   => $canonical === null
                    ? []
                    : $this->subjectGroups($this->catalogue->subjectsOfClass($canonical, null)),
            ];
        }

        return new ClassCataloguePage(
            catalogueTotal: count($position),
            registeredLevels: count($registeredCatalogue),
            groups: $ordered,
            nonCanonical: array_map(
                static fn (array $v): array => [
                    'table'     => $v['table'],
                    'value'     => $v['value'],
                    'canonical' => $v['canonical'],
                ],
                $this->catalogue->nonCanonicalClassValues(),
            ),
            selected: $selected,
        );
    }

    /**
     * Who may teach which class. Lists only grants stored in the catalogue
     * spelling, which is exactly the set `mayTeachClass()` answers "yes" for,
     * and lists every other grant under `legacy`.
     */
    public function grantsPage(): ClassGrantsPage
    {
        $registered = [];
        foreach ($this->repo->classRows() as $row) {
            $stored = (string) $row['class_level'];
            $registered[$this->catalogue->canonicalClass($stored) ?? $stored] = true;
        }

        $byClass = [];
        $legacy  = [];
        foreach ($this->repo->allGrantRows() as $grant) {
            $stored    = $grant['class_level'];
            $canonical = ClassSpelling::canonical($stored);

            if ($canonical !== $stored) {
                $legacy[] = [
                    'teacherId' => $grant['teacher_id'],
                    'stored'    => $stored,
                    'canonical' => $canonical,
                ];
                continue;
            }

            $byClass[$stored][] = $grant['teacher_id'];
        }

        $levels = array_keys($byClass);
        $trackOf = $this->trackOf($levels);
        $position = array_flip($this->rules->classOrder());

        $classes = [];
        foreach ($byClass as $level => $teachers) {
            $teachers = array_values(array_unique($teachers));
            sort($teachers, SORT_NATURAL | SORT_FLAG_CASE);
            $classes[] = [
                'classLevel' => (string) $level,
                'track'      => $trackOf[$level] ?? self::UNCATALOGUED,
                'registered' => isset($registered[$level]),
                'teacherIds' => $teachers,
            ];
        }
        usort($classes, static fn (array $a, array $b): int
            => ($position[$a['classLevel']] ?? PHP_INT_MAX) <=> ($position[$b['classLevel']] ?? PHP_INT_MAX));

        $teachers = [];
        $grants   = 0;
        foreach ($classes as $class) {
            $grants += count($class['teacherIds']);
            foreach ($class['teacherIds'] as $id) {
                $teachers[$id] = true;
            }
        }

        return new ClassGrantsPage(
            classes: $classes,
            legacy: $legacy,
            totals: [
                'classes'      => count($classes),
                'grants'       => $grants,
                'teachers'     => count($teachers),
                'legacyGrants' => count($legacy),
            ],
        );
    }

    /**
     * One row per stored (class, section). A row with a legacy spelling keeps
     * the stored value visible beside the canonical one.
     *
     * @return list<array{id:int, classLevel:string, storedAs:?string, section:?string, teacherIds:list<string>}>
     */
    private function registrations(): array
    {
        $out = [];
        foreach ($this->repo->classRows() as $row) {
            $stored    = (string) $row['class_level'];
            $canonical = $this->catalogue->canonicalClass($stored);
            $out[] = [
                'id'         => (int) $row['id'],
                'classLevel' => $canonical ?? $stored,
                'storedAs'   => $canonical === $stored ? null : $stored,
                'section'    => $row['section'] !== null ? (string) $row['section'] : null,
                // The registered teacher(s) as stored. Two or more are shown as
                // two, not collapsed to one: a class with two registered teachers
                // is an import defect, and the page must not hide it.
                'teacherIds' => StoredTeacherIds::fromStored(
                    $row['teacher_id'] !== null ? (string) $row['teacher_id'] : null,
                ),
            ];
        }

        return $out;
    }

    /**
     * @param  list<array{id:int, classLevel:string, storedAs:?string, section:?string, teacherIds:list<string>}> $rows
     * @param  array<string, int> $position
     * @return array{label:string, rows:list<array<string, mixed>>}
     */
    private function section(string $label, array $rows, array $position): array
    {
        usort($rows, static fn (array $a, array $b): int
            => ($position[$a['classLevel']] ?? PHP_INT_MAX) <=> ($position[$b['classLevel']] ?? PHP_INT_MAX)
                ?: strcmp((string) $a['section'], (string) $b['section']));

        return ['label' => $label, 'rows' => $rows];
    }

    /**
     * Class level => track label, for the catalogue values among $levels.
     *
     * @param  list<string> $levels
     * @return array<string, string>
     */
    private function trackOf(array $levels): array
    {
        $out = [];
        foreach ($this->rules->groupClasses($levels)['groups'] as $group) {
            foreach ($group['classes'] as $class) {
                $out[$class] = $group['label'];
            }
        }

        return $out;
    }

    /**
     * Subject groups in the order the legacy lists them: each group title with
     * its sub-subjects, and the teachers assigned to each sub-subject.
     *
     * @param  list<SubjectOfClass> $subjects
     * @return list<array{subjectId:int, title:string, subtitle:?string, subSubjects:list<array{id:int, name:string, teacherIds:list<string>}>}>
     */
    private function subjectGroups(array $subjects): array
    {
        $out = [];
        foreach ($subjects as $s) {
            $out[$s->subjectId] ??= [
                'subjectId'   => $s->subjectId,
                'title'       => $s->groupTitle,
                'subtitle'    => $s->groupSubtitle,
                'subSubjects' => [],
            ];
            $out[$s->subjectId]['subSubjects'][] = [
                'id'         => $s->subSubjectId,
                'name'       => $s->name,
                'teacherIds' => $s->teacherIds,
            ];
        }

        return array_values($out);
    }
}
