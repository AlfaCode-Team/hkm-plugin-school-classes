<?php

declare(strict_types=1);

namespace Plugins\SchoolClasses\Infrastructure\Persistence;

use AlfacodeTeam\PhpServicePlatform\Kernel\Ports\DatabasePort;

/**
 * Every read of the stored catalogue. Returns rows, never objects: the service
 * decides what they mean.
 *
 * PORTABLE SQL ONLY. No `JSON_CONTAINS`, no `JSON_VALID`, no `LOWER()` on a
 * value that must match a catalogue spelling. The tests run this on SQLite,
 * where those functions do not exist, so a query that needs them would be
 * untested. Teacher columns are decoded in PHP by
 * {@see \Plugins\SchoolClasses\Domain\Catalog\StoredTeacherIds}.
 *
 * Positional `?` placeholders only, because the production connection runs with
 * `ATTR_EMULATE_PREPARES = false` and a repeated named placeholder is an error
 * there (`save_access.php:98-99`).
 */
final class CatalogueRepository
{
    public function __construct(private readonly DatabasePort $db) {}

    /** @return list<string> the class values a teacher holds a grant for */
    public function grantedClassValues(string $teacherId): array
    {
        $rows = $this->db->query(
            'SELECT class_level FROM class_access WHERE teacher_id = ? ORDER BY class_level ASC',
            [$teacherId],
        );

        return array_values(array_map(static fn (array $r): string => (string) $r['class_level'], $rows));
    }

    public function hasGrant(string $teacherId, string $classLevel): bool
    {
        return $this->db->queryOne(
            'SELECT 1 AS granted FROM class_access WHERE teacher_id = ? AND class_level = ? LIMIT 1',
            [$teacherId, $classLevel],
        ) !== null;
    }

    /**
     * Every sub-subject of a class with its group, in the legacy's order.
     *
     * @return list<array<string, mixed>>
     */
    public function subjectRowsOfClass(string $classLevel): array
    {
        return $this->db->query(
            'SELECT s.id AS subject_id, s.name AS group_title, s.sous_titre AS group_subtitle,
                    s.class_level AS class_level,
                    ss.id AS sub_id, ss.name AS sub_name, ss.teacher_id AS teacher_raw
               FROM subjects s
               INNER JOIN subject_subsubjects ss ON ss.subject_id = s.id
              WHERE s.class_level = ?
              ORDER BY s.id ASC, ss.id ASC',
            [$classLevel],
        );
    }

    /** @return array<string, mixed>|null */
    public function subSubjectRow(int $subSubjectId): ?array
    {
        return $this->db->queryOne(
            'SELECT ss.id AS sub_id, ss.name AS sub_name, ss.teacher_id AS teacher_raw,
                    s.id AS subject_id, s.name AS group_title, s.sous_titre AS group_subtitle,
                    s.class_level AS class_level
               FROM subject_subsubjects ss
               INNER JOIN subjects s ON s.id = ss.subject_id
              WHERE ss.id = ?',
            [$subSubjectId],
        );
    }

    /** @return list<array<string, mixed>> */
    public function classRows(): array
    {
        return $this->db->query(
            'SELECT id, class_level, section, teacher_id FROM classes ORDER BY class_level ASC, section ASC',
            [],
        );
    }

    /**
     * Every distinct class value stored in the three tables that carry one,
     * tagged with the table it came from.
     *
     * @return list<array{table: string, value: string}>
     */
    public function storedClassValues(): array
    {
        $out = [];
        foreach ([
            'classes'     => 'SELECT DISTINCT class_level AS v FROM classes',
            'class_access' => 'SELECT DISTINCT class_level AS v FROM class_access',
            'subjects'    => 'SELECT DISTINCT class_level AS v FROM subjects',
        ] as $table => $sql) {
            foreach ($this->db->query($sql, []) as $row) {
                $out[] = ['table' => $table, 'value' => (string) $row['v']];
            }
        }

        return $out;
    }

    /**
     * Every grant row, canonical and legacy spellings alike, in a fixed order.
     * The caller decides which rows it lists: the same rule
     * {@see \Plugins\SchoolClasses\Application\Services\SchoolCatalogueService::classesOfTeacher()}
     * applies, so a page and the authorisation check cannot disagree.
     *
     * @return list<array{teacher_id: string, class_level: string}>
     */
    public function allGrantRows(): array
    {
        $rows = $this->db->query(
            'SELECT teacher_id, class_level FROM class_access ORDER BY class_level ASC, teacher_id ASC',
            [],
        );

        return array_values(array_map(
            static fn (array $r): array => [
                'teacher_id'  => (string) $r['teacher_id'],
                'class_level' => (string) $r['class_level'],
            ],
            $rows,
        ));
    }
}
