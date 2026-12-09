<?php

declare(strict_types=1);

namespace Plugins\SchoolClasses\Tests\Integration;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Plugins\SchoolClasses\Tests\Support\CatalogueHarness;

/**
 * The reconstructed schema, measured on a real migrated database: the columns
 * the repository reads exist, the uniqueness the port relies on is enforced
 * by the DATABASE and not only by the legacy's own check, and the constraints
 * that would silently lose data are present.
 */
final class SchemaFidelityTest extends TestCase
{
    private CatalogueHarness $h;

    protected function setUp(): void
    {
        $this->h = new CatalogueHarness();
    }

    protected function tearDown(): void
    {
        $this->h->discard();
    }

    /** @return array<string, array{type: string, notnull: int}> */
    private function columns(string $table): array
    {
        $out = [];
        foreach ($this->h->db->query("PRAGMA table_info({$table})", []) as $row) {
            $out[$row['name']] = ['type' => strtolower((string) $row['type']), 'notnull' => (int) $row['notnull']];
        }

        return $out;
    }

    /** @return list<string> the column names of a UNIQUE index, one list per index */
    private function uniqueIndexes(string $table): array
    {
        $out = [];
        foreach ($this->h->db->query("PRAGMA index_list({$table})", []) as $idx) {
            if ((int) $idx['unique'] !== 1) {
                continue;
            }
            $cols = array_map(
                static fn (array $c): string => (string) $c['name'],
                $this->h->db->query("PRAGMA index_info({$idx['name']})", []),
            );
            $out[] = implode(',', $cols);
        }
        sort($out);

        return $out;
    }

    #[Test]
    public function classes_has_the_columns_the_legacy_writes_and_no_school_column(): void
    {
        $cols = $this->columns('classes');

        foreach (['id', 'class_level', 'section', 'teacher_id', 'created_at', 'updated_at'] as $name) {
            self::assertArrayHasKey($name, $cols, $name);
        }
        self::assertArrayNotHasKey('school_id', $cols, 'one school per database: no school column');
        self::assertSame(1, $cols['class_level']['notnull'], 'a class must have a name');
    }

    #[Test]
    public function class_access_has_no_school_column_and_a_grant_is_one_row(): void
    {
        $cols = $this->columns('class_access');

        self::assertArrayNotHasKey('school_id', $cols);
        self::assertSame(1, $cols['teacher_id']['notnull']);
        self::assertSame(1, $cols['class_level']['notnull']);
        self::assertContains('teacher_id,class_level', $this->uniqueIndexes('class_access'));
    }

    #[Test]
    public function the_grant_pair_is_unique_at_the_database_not_only_in_the_legacy_check(): void
    {
        $this->h->run("INSERT INTO class_access (teacher_id, class_level) VALUES ('T-1', ?)", [CatalogueHarness::PRIMARY]);

        $this->expectException(\Throwable::class);
        $this->h->run("INSERT INTO class_access (teacher_id, class_level) VALUES ('T-1', ?)", [CatalogueHarness::PRIMARY]);
    }

    #[Test]
    public function a_class_is_unique_by_level_and_section(): void
    {
        self::assertContains('class_level,section', $this->uniqueIndexes('classes'));

        $this->h->run("INSERT INTO classes (class_level, section) VALUES (?, 'A')", [CatalogueHarness::PRIMARY]);
        $this->expectException(\Throwable::class);
        $this->h->run("INSERT INTO classes (class_level, section) VALUES (?, 'A')", [CatalogueHarness::PRIMARY]);
    }

    #[Test]
    public function the_sub_subject_teacher_column_is_text_so_a_long_array_is_not_truncated(): void
    {
        $cols = $this->columns('subject_subsubjects');

        self::assertSame('text', $cols['teacher_id']['type']);
        self::assertSame(0, $cols['teacher_id']['notnull'], 'an unassigned sub-subject is NULL, as the legacy has it');
    }

    #[Test]
    public function the_sub_subject_teacher_column_is_declared_text_in_the_migration(): void
    {
        // SQLite stores varchar(255) and text both as TEXT, so the type test
        // above cannot tell them apart. MariaDB can, and a 255-character limit
        // silently truncates a long JSON array. The declaration is what is pinned.
        $source = (string) file_get_contents(
            dirname(__DIR__, 2) . '/database/tenant-template/2026_11_13_000104_create_subject_subsubjects_table.php',
        );

        self::assertStringContainsString("\$table->text('teacher_id')", $source);
        self::assertStringNotContainsString("'teacher_id', 255", $source);
    }

    #[Test]
    public function the_sub_subject_id_is_the_mark_identifier_and_is_not_renumbered(): void
    {
        // A mark carries subject_subsubjects.id (period_scores.php:64). The id
        // space must be preserved by the import, so an explicit id must stick.
        $this->h->seedFixture();

        $rows = $this->h->db->query('SELECT id FROM subject_subsubjects ORDER BY id', []);
        self::assertSame([11, 12, 21, 22, 31], array_map(static fn (array $r): int => (int) $r['id'], $rows));
    }
}
