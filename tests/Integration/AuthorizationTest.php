<?php

declare(strict_types=1);

namespace Plugins\SchoolClasses\Tests\Integration;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Plugins\SchoolClasses\Tests\Support\CatalogueHarness;

/**
 * A teacher must not read a class they hold no grant on.
 *
 * One test per method for the WRONG caller. Each runs against the REAL
 * database, so a service that answered "yes" to everything fails here: the
 * fixture makes the right answer a specific subset, and the wrong caller
 * always has data that a missing check would leak.
 */
final class AuthorizationTest extends TestCase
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
    public function classes_of_teacher_shows_a_teacher_only_their_own_grants(): void
    {
        // T-9 holds SECONDARY only. T-1's PRIMARY must not appear for T-9.
        self::assertSame([CatalogueHarness::SECONDARY], $this->h->service->classesOfTeacher('T-9'));
    }

    #[Test]
    public function may_teach_class_is_false_for_a_teacher_who_holds_no_grant_on_it(): void
    {
        self::assertFalse($this->h->service->mayTeachClass('T-9', CatalogueHarness::PRIMARY));
        self::assertFalse($this->h->service->mayTeachClass('T-2', CatalogueHarness::PRIMARY), 'T-2 has the Géométrie assignment but no class grant');
    }

    #[Test]
    public function may_teach_class_is_false_for_an_empty_or_unknown_teacher_id(): void
    {
        self::assertFalse($this->h->service->mayTeachClass('', CatalogueHarness::PRIMARY));
        self::assertFalse($this->h->service->mayTeachClass('  ', CatalogueHarness::PRIMARY));
        self::assertFalse($this->h->service->mayTeachClass('ghost', CatalogueHarness::PRIMARY));
    }

    #[Test]
    public function the_class_list_refuses_a_wrong_teacher_even_though_the_assignment_exists(): void
    {
        // Géométrie (12) is assigned to T-2. T-2 holds no PRIMARY grant, so the
        // whole PRIMARY list is refused to them — Géométrie must not leak.
        self::assertSame([], $this->h->service->subjectsOfClass(CatalogueHarness::PRIMARY, 'T-2'));
    }

    #[Test]
    public function the_class_list_for_an_ungranted_teacher_is_empty_for_every_class(): void
    {
        self::assertSame([], $this->h->service->subjectsOfClass(CatalogueHarness::PRIMARY, 'T-9'));
        self::assertSame([], $this->h->service->subjectsOfClass(CatalogueHarness::MATERNELLE, 'T-9'));
    }

    #[Test]
    public function one_sub_subject_is_refused_to_a_teacher_without_the_class_grant(): void
    {
        // Calcul (11) is assigned to T-1, but the caller is T-9 with no grant.
        self::assertNull($this->h->service->subject(11, CatalogueHarness::PRIMARY, 'T-9'));
    }

    #[Test]
    public function one_sub_subject_is_refused_when_the_teacher_is_granted_the_class_but_not_assigned_it(): void
    {
        // T-1 holds PRIMARY, but Géométrie (12) is assigned to T-2.
        self::assertNull($this->h->service->subject(12, CatalogueHarness::PRIMARY, 'T-1'));
    }

    #[Test]
    public function one_sub_subject_is_refused_to_a_teacher_assigned_it_who_holds_no_class_grant(): void
    {
        // Géométrie (12) IS assigned to T-2, and T-2 holds MATERNELLE but no
        // PRIMARY grant. The assignment alone must not open it. This is the
        // case that isolates the class-grant check from the assignment check.
        self::assertNull($this->h->service->subject(12, CatalogueHarness::PRIMARY, 'T-2'));
    }

    #[Test]
    public function an_empty_teacher_id_is_refused_even_where_a_blank_grant_is_stored(): void
    {
        // A stored grant under '' must not open anything to an empty caller.
        $this->h->run("INSERT INTO class_access (teacher_id, class_level) VALUES ('', ?)", [CatalogueHarness::PRIMARY]);

        self::assertFalse($this->h->service->mayTeachClass('', CatalogueHarness::PRIMARY));
        self::assertSame([], $this->h->service->classesOfTeacher(''));
        self::assertSame([], $this->h->service->subjectsOfClass(CatalogueHarness::PRIMARY, ''));
    }

    #[Test]
    public function one_sub_subject_is_granted_to_its_own_teacher_and_only_then(): void
    {
        self::assertNotNull($this->h->service->subject(11, CatalogueHarness::PRIMARY, 'T-1'));
    }

    #[Test]
    public function a_granted_teacher_cannot_reach_a_sub_subject_of_another_class_through_their_grant(): void
    {
        // T-1 holds MATERNELLE. Lecture (21) is a PRIMARY sub-subject; asked
        // under MATERNELLE it is not found, even though T-1 is assigned it.
        self::assertNull($this->h->service->subject(21, CatalogueHarness::MATERNELLE, 'T-1'));
    }

    #[Test]
    public function an_ungranted_class_name_yields_nothing_for_anyone(): void
    {
        self::assertFalse($this->h->service->mayTeachClass('T-1', 'Électricité'));
        self::assertNull($this->h->service->subject(11, 'Électricité', 'T-1'));
        self::assertSame([], $this->h->service->subjectsOfClass('Électricité', 'T-1'));
    }

    #[Test]
    public function the_class_wide_list_is_not_gated_by_a_teacher_because_no_teacher_is_asked(): void
    {
        // The unauthenticated class-wide question is the grading guard's, and
        // it answers the curriculum, not a person's access. It must still work.
        self::assertCount(4, $this->h->service->subjectsOfClass(CatalogueHarness::PRIMARY, null));
    }
}
