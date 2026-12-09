<?php

declare(strict_types=1);

namespace Plugins\SchoolClasses\Tests\Integration;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Plugins\SchoolClasses\Application\Services\ClassRegisterService;
use Plugins\SchoolClasses\Application\Services\SchoolClassesService;
use Plugins\SchoolClasses\Infrastructure\Persistence\CatalogueRepository;
use Plugins\SchoolClasses\Tests\Support\CatalogueHarness;

/**
 * The two admin pages' read model, against the REAL migrated schema.
 *
 * The rows are the harness's fixture plus the legacy spellings each test needs,
 * inserted explicitly so a test always says which spelling it is about. Every
 * assertion reads the same arrays the page is sent (`toArray()`), so a field
 * that the page reads and the server does not send fails here.
 */
final class ClassRegisterPagesTest extends TestCase
{
    private CatalogueHarness $h;
    private ClassRegisterService $register;

    protected function setUp(): void
    {
        $this->h = new CatalogueHarness();
        $this->register = new ClassRegisterService(
            new CatalogueRepository($this->h->db),
            $this->h->service,
            new SchoolClassesService(),
        );
    }

    protected function tearDown(): void
    {
        $this->h->discard();
    }

    /** @return list<array<string, mixed>> */
    private function rowsOf(array $page): array
    {
        $rows = [];
        foreach ($page['groups'] as $group) {
            foreach ($group['rows'] as $row) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    // ── the register ─────────────────────────────────────────────────────────

    #[Test]
    public function an_empty_school_renders_an_empty_register_not_an_error(): void
    {
        $page = $this->register->cataloguePage(null)->toArray();

        self::assertSame([], $page['groups']);
        self::assertSame([], $page['nonCanonical']);
        self::assertNull($page['selected']);
        self::assertSame(0, $page['catalogue']['registered']);
        self::assertSame(147, $page['catalogue']['total']);
    }

    #[Test]
    public function registered_classes_are_grouped_by_track_in_catalogue_order(): void
    {
        $this->h->seedFixture();
        $page = $this->register->cataloguePage(null)->toArray();

        $labels = array_column($page['groups'], 'label');
        // Maternelle sits before École Primaire in the catalogue, and the two
        // registered sections of one level are adjacent.
        self::assertSame(['Maternelle', 'École Primaire', 'SC (Sciences - Math-Physique / Bio-Chimie)'], $labels);
        self::assertSame(['Maternelle MS'], array_column($page['groups'][0]['rows'], 'classLevel'));
        self::assertSame(['3ème année primaire'], array_values(array_unique(array_column($page['groups'][1]['rows'], 'classLevel'))));
    }

    #[Test]
    public function a_legacy_spelling_is_shown_under_its_canonical_name_with_the_stored_value_beside_it(): void
    {
        $this->h->seedFixture();
        $this->h->run("INSERT INTO classes (class_level, section, teacher_id) VALUES (?, ?, ?)", ['3eme année primaire', 'C', 'T-5']);

        $rows = $this->rowsOf($this->register->cataloguePage(null)->toArray());
        $legacy = array_values(array_filter($rows, static fn (array $r): bool => $r['section'] === 'C'));

        self::assertCount(1, $legacy);
        self::assertSame('3ème année primaire', $legacy[0]['classLevel'], 'the canonical spelling is what the row is listed under');
        self::assertSame('3eme année primaire', $legacy[0]['storedAs'], 'the stored spelling stays visible');
    }

    #[Test]
    public function a_stored_value_outside_the_catalogue_is_listed_uncatalogued_and_reported(): void
    {
        $this->h->run("INSERT INTO classes (class_level, section, teacher_id) VALUES (?, ?, ?)", ['3eme année', 'A', null]);
        $page = $this->register->cataloguePage(null)->toArray();

        self::assertSame('Hors catalogue', $page['groups'][0]['label']);
        self::assertSame('3eme année', $page['groups'][0]['rows'][0]['classLevel']);
        self::assertSame([], $page['groups'][0]['rows'][0]['teacherIds']);
        self::assertContains(
            ['table' => 'classes', 'value' => '3eme année', 'canonical' => null],
            $page['nonCanonical'],
            'a value that matches no catalogue class is reported with no canonical spelling',
        );
    }

    #[Test]
    public function two_registered_teachers_are_both_shown_not_collapsed_to_one(): void
    {
        $this->h->run("INSERT INTO classes (class_level, section, teacher_id) VALUES (?, ?, ?)", ['5ème année primaire', 'A', '["T-1","T-2"]']);
        $rows = $this->rowsOf($this->register->cataloguePage(null)->toArray());

        self::assertSame(['T-1', 'T-2'], $rows[0]['teacherIds']);
    }

    #[Test]
    public function non_canonical_values_name_every_table_that_holds_one(): void
    {
        $this->h->seedFixture();
        $this->h->run("INSERT INTO class_access (teacher_id, class_level) VALUES (?, ?)", ['T-7', '3eme année primaire']);
        $this->h->run("INSERT INTO subjects (id, class_level, name) VALUES (9, ?, 'Histoire')", ['4eme année Electricité']);

        $page = $this->register->cataloguePage(null)->toArray();
        $tables = array_column($page['nonCanonical'], 'table', 'value');

        self::assertSame('class_access', $tables['3eme année primaire']);
        self::assertSame('subjects', $tables['4eme année Electricité']);
        self::assertSame('4ème année Électricité', array_column($page['nonCanonical'], 'canonical', 'value')['4eme année Electricité']);
    }

    // ── one class's subjects ─────────────────────────────────────────────────

    #[Test]
    public function a_requested_class_shows_its_subject_groups_and_each_sub_subjects_assignees(): void
    {
        $this->h->seedFixture();
        $selected = $this->register->cataloguePage('3ème année primaire')->toArray()['selected'];

        self::assertSame('3ème année primaire', $selected['classLevel']);
        $titles = array_column($selected['subjects'], 'title');
        self::assertSame(['Mathématiques', 'Français'], $titles, 'subject groups in the legacy order');

        $maths = $selected['subjects'][0];
        self::assertSame('Groupe A', $maths['subtitle']);
        self::assertSame(['Calcul', 'Géométrie'], array_column($maths['subSubjects'], 'name'));
        self::assertSame(['T-1'], $maths['subSubjects'][0]['teacherIds'], 'a JSON array is decoded to its ids');
        self::assertSame(['T-2'], $maths['subSubjects'][1]['teacherIds']);

        $french = $selected['subjects'][1];
        self::assertSame(['797803'], $french['subSubjects'][1]['teacherIds'], 'a numeric id stored as a JSON number reads as the string id');
    }

    #[Test]
    public function a_legacy_spelling_in_the_request_resolves_to_the_canonical_class(): void
    {
        $this->h->seedFixture();
        $selected = $this->register->cataloguePage('3eme année primaire')->toArray()['selected'];

        self::assertSame('3ème année primaire', $selected['classLevel']);
        self::assertSame('3eme année primaire', $selected['requested']);
        self::assertNotEmpty($selected['subjects']);
    }

    #[Test]
    public function an_unknown_class_in_the_request_shows_no_subjects_and_names_no_class(): void
    {
        $this->h->seedFixture();
        $selected = $this->register->cataloguePage('3ème année')->toArray()['selected'];

        self::assertNull($selected['classLevel']);
        self::assertSame([], $selected['subjects']);
    }

    // ── the grants page ──────────────────────────────────────────────────────

    #[Test]
    public function the_grants_list_names_each_class_with_its_teachers_in_catalogue_order(): void
    {
        $this->h->seedFixture();
        $page = $this->register->grantsPage()->toArray();

        $byClass = array_column($page['classes'], 'teacherIds', 'classLevel');
        self::assertSame(['T-1', 'T-2'], $byClass['Maternelle MS']);
        self::assertSame(['797803', 'T-1'], $byClass['3ème année primaire'], 'sorted naturally, not in insertion order');
        self::assertSame(['Maternelle MS', '3ème année primaire', '1ère année SC'], array_column($page['classes'], 'classLevel'));
    }

    #[Test]
    public function a_grant_to_a_class_nobody_registered_is_listed_as_unregistered(): void
    {
        $this->h->seedFixture();
        $this->h->run("INSERT INTO class_access (teacher_id, class_level) VALUES (?, ?)", ['T-3', '2ème année primaire']);

        $page = $this->register->grantsPage()->toArray();
        $row  = array_values(array_filter($page['classes'], static fn (array $c): bool => $c['classLevel'] === '2ème année primaire'))[0];

        self::assertFalse($row['registered']);
        self::assertSame('École Primaire', $row['track']);
    }

    #[Test]
    public function a_grant_in_a_legacy_spelling_is_listed_apart_and_is_invisible_to_the_authorisation_check(): void
    {
        $this->h->seedFixture();
        $this->h->run("INSERT INTO class_access (teacher_id, class_level) VALUES (?, ?)", ['T-7', '3eme année primaire']);

        $page = $this->register->grantsPage()->toArray();

        self::assertSame([
            ['teacherId' => 'T-7', 'stored' => '3eme année primaire', 'canonical' => '3ème année primaire'],
        ], $page['legacy']);

        // The page lists it as a grant nobody can use. Check that claim, rather
        // than trust it: the authorisation check must refuse this teacher.
        self::assertFalse($this->h->service->mayTeachClass('T-7', '3ème année primaire'));
        foreach ($page['classes'] as $class) {
            self::assertNotContains('T-7', $class['teacherIds']);
        }
    }

    #[Test]
    public function the_totals_count_canonical_grants_and_legacy_grants_separately(): void
    {
        $this->h->seedFixture();
        $this->h->run("INSERT INTO class_access (teacher_id, class_level) VALUES (?, ?)", ['T-7', '3eme année primaire']);

        self::assertSame(
            ['classes' => 3, 'grants' => 5, 'teachers' => 4, 'legacyGrants' => 1],
            $this->register->grantsPage()->toArray()['totals'],
        );
    }

    #[Test]
    public function the_grants_page_carries_no_column_the_row_holds_beyond_the_teacher_and_class(): void
    {
        $this->h->seedFixture();
        $page = $this->register->grantsPage()->toArray();

        foreach ($page['classes'] as $class) {
            self::assertSame(['classLevel', 'track', 'registered', 'teacherIds'], array_keys($class));
        }
    }
}
