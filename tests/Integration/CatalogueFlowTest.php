<?php

declare(strict_types=1);

namespace Plugins\SchoolClasses\Tests\Integration;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Plugins\SchoolClasses\Tests\Support\CatalogueHarness;

/**
 * The stored reads, end to end, on the fixture. The authorization rules are in
 * AuthorizationTest; this suite is what the answers ARE when access is granted.
 */
final class CatalogueFlowTest extends TestCase
{
    private CatalogueHarness $h;

    protected function setUp(): void
    {
        $this->h = new CatalogueHarness();
        $this->h->seedFixture();
    }

    protected function tearDown(): void
    {
        $this->h->discard();
    }

    #[Test]
    public function a_teacher_sees_their_classes_in_catalogue_order_not_insertion_order(): void
    {
        // Inserted PRIMARY then MATERNELLE; the catalogue puts Maternelle first.
        self::assertSame(
            [CatalogueHarness::MATERNELLE, CatalogueHarness::PRIMARY],
            $this->h->service->classesOfTeacher('T-1'),
        );
    }

    #[Test]
    public function may_teach_is_true_for_a_grant_and_false_without_one(): void
    {
        self::assertTrue($this->h->service->mayTeachClass('T-1', CatalogueHarness::PRIMARY));
        self::assertFalse($this->h->service->mayTeachClass('T-1', CatalogueHarness::SECONDARY));
    }

    #[Test]
    public function the_class_wide_list_is_every_sub_subject_in_legacy_order(): void
    {
        $names = array_map(
            static fn ($s): string => $s->name,
            $this->h->service->subjectsOfClass(CatalogueHarness::PRIMARY, null),
        );

        // Subject 1 before subject 2; within each, sub-subject id order.
        self::assertSame(['Calcul', 'Géométrie', 'Lecture', 'Dictée'], $names);
    }

    #[Test]
    public function the_class_wide_list_is_ordered_by_group_then_sub_subject_even_when_ids_interleave(): void
    {
        // Sub-subject ids interleave across groups: group 1 holds 11, 12 and 25,
        // group 2 holds 15, 21 and 22. Legacy order is (group id, sub-subject id),
        // which is NOT sub-subject id order (that would put 15 before 25).
        $this->h->run("INSERT INTO subject_subsubjects (id, subject_id, name, teacher_id) VALUES (25, 1, 'Probabilités', NULL)");
        $this->h->run("INSERT INTO subject_subsubjects (id, subject_id, name, teacher_id) VALUES (15, 2, 'Orthographe', NULL)");

        $names = array_map(
            static fn ($s): string => $s->name,
            $this->h->service->subjectsOfClass(CatalogueHarness::PRIMARY, null),
        );

        self::assertSame(
            ['Calcul', 'Géométrie', 'Probabilités', 'Orthographe', 'Lecture', 'Dictée'],
            $names,
        );
    }

    #[Test]
    public function a_teacher_list_is_narrowed_to_their_own_assignments_and_reads_a_json_array_and_a_bare_scalar(): void
    {
        // T-1 is assigned Calcul (JSON array) and Lecture (bare scalar).
        $names = array_map(
            static fn ($s): string => $s->name,
            $this->h->service->subjectsOfClass(CatalogueHarness::PRIMARY, 'T-1'),
        );

        self::assertSame(['Calcul', 'Lecture'], $names);
    }

    #[Test]
    public function a_numeric_teacher_id_stored_as_a_json_number_is_still_found(): void
    {
        $names = array_map(
            static fn ($s): string => $s->name,
            $this->h->service->subjectsOfClass(CatalogueHarness::PRIMARY, '797803'),
        );

        self::assertSame(['Dictée'], $names);
    }

    #[Test]
    public function one_sub_subject_resolves_with_its_group_and_its_teachers(): void
    {
        $s = $this->h->service->subject(11, CatalogueHarness::PRIMARY, null);

        self::assertNotNull($s);
        self::assertSame(11, $s->subSubjectId);
        self::assertSame(1, $s->subjectId, 'the group id is not the mark id');
        self::assertSame('Mathématiques', $s->groupTitle);
        self::assertSame('Groupe A', $s->groupSubtitle);
        self::assertSame(['T-1'], $s->teacherIds);
    }

    #[Test]
    public function a_sub_subject_is_not_found_under_a_class_it_does_not_belong_to(): void
    {
        // Calcul is a PRIMARY sub-subject; asked under MATERNELLE it is absent.
        self::assertNull($this->h->service->subject(11, CatalogueHarness::MATERNELLE, null));
        self::assertFalse($this->h->service->subjectBelongsToClass(11, CatalogueHarness::MATERNELLE));
        self::assertTrue($this->h->service->subjectBelongsToClass(11, CatalogueHarness::PRIMARY));
    }

    #[Test]
    public function the_belongs_check_canonicalises_a_legacy_spelling_in_the_request(): void
    {
        self::assertTrue($this->h->service->subjectBelongsToClass(11, '3eme année primaire'));
        self::assertFalse($this->h->service->subjectBelongsToClass(11, '3eme année maternelle'));
    }

    #[Test]
    public function an_unknown_sub_subject_is_absent_not_an_error(): void
    {
        self::assertNull($this->h->service->subject(9999, CatalogueHarness::PRIMARY, null));
        self::assertFalse($this->h->service->subjectBelongsToClass(9999, CatalogueHarness::PRIMARY));
        self::assertNull($this->h->service->subSubjectName(9999));
    }

    #[Test]
    public function the_sub_subject_name_is_the_stored_name(): void
    {
        self::assertSame('Géométrie', $this->h->service->subSubjectName(12));
    }

    #[Test]
    public function registered_classes_come_back_in_catalogue_order_with_one_teacher_or_none(): void
    {
        $records = $this->h->service->classRecords();

        self::assertSame(
            [CatalogueHarness::MATERNELLE, CatalogueHarness::PRIMARY, CatalogueHarness::SECONDARY],
            array_map(static fn ($r): string => $r->classLevel, $records),
        );
        self::assertSame('T-2', $records[0]->teacherId);
        self::assertSame('T-1', $records[1]->teacherId);
        self::assertNull($records[0]->section, 'a class may have no section');
    }

    #[Test]
    public function a_class_with_two_registered_teachers_reports_no_single_teacher(): void
    {
        $this->h->run("INSERT INTO classes (class_level, section, teacher_id) VALUES ('2ème année primaire', 'A', '[\"T-1\",\"T-2\"]')");

        $records = array_values(array_filter(
            $this->h->service->classRecords(),
            static fn ($r): bool => $r->classLevel === '2ème année primaire',
        ));

        self::assertNull($records[0]->teacherId, 'two teachers is ambiguous and is not resolved by guessing');
    }

    #[Test]
    public function a_teacher_with_no_grants_has_no_classes(): void
    {
        self::assertSame([], $this->h->service->classesOfTeacher('nobody'));
        self::assertSame([], $this->h->service->classesOfTeacher('   '));
    }

    #[Test]
    public function the_class_wide_list_of_an_unknown_class_is_empty(): void
    {
        self::assertSame([], $this->h->service->subjectsOfClass('Électricité', null));
    }
}
