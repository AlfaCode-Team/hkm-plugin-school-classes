<?php

declare(strict_types=1);

namespace Plugins\SchoolClasses\Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Every table here is school-private, so every table is created in the TENANT
 * database only. `database/migrations/` runs on the CENTRAL database, and a
 * per-school table placed there as well is created centrally, where no school's
 * rows belong. This test is the guard, and the reason is in docs/PORT.md.
 */
final class MigrationParityTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../database';

    /** Per-school: tenant-template only. */
    private const TENANT_TABLES = [
        '2026_11_13_000101_create_classes_table.php',
        '2026_11_13_000102_create_class_access_table.php',
        '2026_11_13_000103_create_subjects_table.php',
        '2026_11_13_000104_create_subject_subsubjects_table.php',
    ];

    /** Platform-wide: central only. None: every table here is school-private. */
    private const CENTRAL_ONLY = [];

    /** @return list<string> */
    private function names(string $dir): array
    {
        $names = array_map('basename', glob(self::ROOT . '/' . $dir . '/*.php') ?: []);
        sort($names);

        return $names;
    }

    #[Test]
    public function the_tenant_template_holds_exactly_the_per_school_tables(): void
    {
        self::assertSame(self::TENANT_TABLES, $this->names('tenant-template'));
    }

    #[Test]
    public function the_central_directory_holds_exactly_the_platform_tables(): void
    {
        self::assertSame(
            self::CENTRAL_ONLY,
            $this->names('migrations'),
            'a per-school table in the central database is the defect this test exists for',
        );
    }

    #[Test]
    public function no_tenant_migration_is_also_run_on_the_central_database(): void
    {
        foreach ($this->names('tenant-template') as $name) {
            self::assertFileDoesNotExist(
                self::ROOT . '/migrations/' . $name,
                $name . ' is per-school and must not be created in the central database',
            );
        }
    }

    #[Test]
    public function a_central_only_migration_is_not_in_the_tenant_template(): void
    {
        $copied = array_values(array_filter(
            self::CENTRAL_ONLY,
            static fn (string $name): bool => is_file(self::ROOT . '/tenant-template/' . $name),
        ));
        self::assertSame([], $copied, 'platform-wide migrations must NOT be copied into tenant-template');
    }
}
