<?php

declare(strict_types=1);

namespace Plugins\SchoolClasses\Tests\Support;

use AlfacodeTeam\Ground\Fakes\MigratedSqlite;
use Plugins\SchoolClasses\Application\Services\SchoolCatalogueService;
use Plugins\SchoolClasses\Infrastructure\Persistence\CatalogueRepository;

/**
 * The stored catalogue over a REAL, migrated SQLite database, built from this
 * plugin's own tenant-template migrations.
 *
 * {@see seedFixture()} writes one small school. Every name in it is canonical,
 * and the cases that need a legacy spelling insert one explicitly, so a test
 * always says which spelling it is about.
 */
final class CatalogueHarness
{
    public const PRIMARY = '3ème année primaire';
    public const MATERNELLE = 'Maternelle MS';
    public const SECONDARY = '1ère année SC';

    public readonly MigratedSqlite $db;
    public readonly SchoolCatalogueService $service;

    public function __construct()
    {
        $this->db = MigratedSqlite::migrated(
            dirname(__DIR__, 2) . '/database/tenant-template',
            'classes',
        );
        $this->service = new SchoolCatalogueService(new CatalogueRepository($this->db));
    }

    public function discard(): void
    {
        $this->db->discard();
    }

    /** @param array<int, mixed> $params */
    public function run(string $sql, array $params = []): void
    {
        $this->db->execute($sql, $params);
    }

    /**
     * Teacher ids in the fixture:
     *   T-1     holds PRIMARY and MATERNELLE; assigned Calcul (JSON) and Lecture (bare)
     *   T-2     holds MATERNELLE only; assigned Géométrie, which is PRIMARY
     *   T-9     holds SECONDARY only
     *   797803  holds PRIMARY; assigned Dictée stored as [797803] (a NUMBER in JSON)
     */
    public function seedFixture(): void
    {
        $this->run("INSERT INTO classes (class_level, section, teacher_id) VALUES (?, ?, ?)", [self::PRIMARY, 'A', 'T-1']);
        $this->run("INSERT INTO classes (class_level, section, teacher_id) VALUES (?, ?, ?)", [self::MATERNELLE, null, 'T-2']);
        $this->run("INSERT INTO classes (class_level, section, teacher_id) VALUES (?, ?, ?)", [self::SECONDARY, 'B', '["T-9"]']);

        foreach ([['T-1', self::PRIMARY], ['T-1', self::MATERNELLE], ['T-2', self::MATERNELLE],
                  ['T-9', self::SECONDARY], ['797803', self::PRIMARY]] as [$tid, $cl]) {
            $this->run("INSERT INTO class_access (teacher_id, class_level) VALUES (?, ?)", [$tid, $cl]);
        }

        // Inserted OUT of id order on purpose: a reader that returns insertion
        // order, rather than sorting by the legacy's ORDER BY, is then wrong.
        $this->run("INSERT INTO subjects (id, class_level, name, sous_titre) VALUES (3, ?, 'Éveil', NULL)", [self::MATERNELLE]);
        $this->run("INSERT INTO subjects (id, class_level, name, sous_titre) VALUES (2, ?, 'Français', NULL)", [self::PRIMARY]);
        $this->run("INSERT INTO subjects (id, class_level, name, sous_titre) VALUES (1, ?, 'Mathématiques', 'Groupe A')", [self::PRIMARY]);

        $this->run("INSERT INTO subject_subsubjects (id, subject_id, name, teacher_id) VALUES (31, 3, 'Éveil', NULL)");
        $this->run("INSERT INTO subject_subsubjects (id, subject_id, name, teacher_id) VALUES (22, 2, 'Dictée', '[797803]')");
        $this->run("INSERT INTO subject_subsubjects (id, subject_id, name, teacher_id) VALUES (21, 2, 'Lecture', 'T-1')");
        $this->run("INSERT INTO subject_subsubjects (id, subject_id, name, teacher_id) VALUES (12, 1, 'Géométrie', '[\"T-2\"]')");
        $this->run("INSERT INTO subject_subsubjects (id, subject_id, name, teacher_id) VALUES (11, 1, 'Calcul', '[\"T-1\"]')");
    }
}
