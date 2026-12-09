<?php

declare(strict_types=1);

namespace Plugins\SchoolClasses\Tests\Integration;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Plugins\SchoolClasses\Tests\Support\CatalogueHarness;

/**
 * Rows written in a spelling the catalogue does not use.
 *
 * The port does not rewrite a stored row (that is an import, and an import of
 * `class_level` must also rewrite the marks keyed by it in school.grading). It
 * does two things that this suite pins: it REPORTS every such row, and it
 * FAILS CLOSED on them, so an unimported spelling never grants access by
 * accident and never shows a teacher a class they cannot then open.
 */
final class DataQualityTest extends TestCase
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
    public function a_canonical_school_reports_no_non_canonical_rows(): void
    {
        self::assertSame([], $this->h->service->nonCanonicalClassValues());
    }

    #[Test]
    public function a_legacy_spelling_is_reported_in_every_table_that_carries_one(): void
    {
        $this->h->run("INSERT INTO classes (class_level, section, teacher_id) VALUES ('3eme année primaire', 'B', NULL)");
        $this->h->run("INSERT INTO class_access (teacher_id, class_level) VALUES ('T-7', '3eme année primaire')");
        $this->h->run("INSERT INTO subjects (id, class_level, name) VALUES (9, '3eme année primaire', 'Art')");

        $report = $this->h->service->nonCanonicalClassValues();

        self::assertSame(
            [
                ['table' => 'classes', 'value' => '3eme année primaire', 'canonical' => CatalogueHarness::PRIMARY],
                ['table' => 'class_access', 'value' => '3eme année primaire', 'canonical' => CatalogueHarness::PRIMARY],
                ['table' => 'subjects', 'value' => '3eme année primaire', 'canonical' => CatalogueHarness::PRIMARY],
            ],
            $report,
        );
    }

    #[Test]
    public function a_value_that_is_not_a_catalogue_class_is_reported_with_no_canonical(): void
    {
        $this->h->run("INSERT INTO subjects (id, class_level, name) VALUES (9, 'Électricité', 'Art')");

        $report = $this->h->service->nonCanonicalClassValues();

        self::assertSame([['table' => 'subjects', 'value' => 'Électricité', 'canonical' => null]], $report);
    }

    #[Test]
    public function a_legacy_spelled_grant_is_not_honoured_for_access(): void
    {
        $this->h->run("INSERT INTO class_access (teacher_id, class_level) VALUES ('T-7', '3eme année primaire')");

        // Fail closed until the row is imported: the grant names a spelling no
        // query asks for, so nothing is opened by it.
        self::assertFalse($this->h->service->mayTeachClass('T-7', CatalogueHarness::PRIMARY));
        self::assertSame([], $this->h->service->subjectsOfClass(CatalogueHarness::PRIMARY, 'T-7'));
    }

    #[Test]
    public function a_grant_shown_to_a_teacher_is_also_one_the_authorization_check_honours(): void
    {
        // THE CONSISTENCY PROPERTY. classesOfTeacher and mayTeachClass must
        // agree: a class listed to a teacher is a class they may open, and a
        // legacy-spelled grant is neither listed nor opened.
        $this->h->run("INSERT INTO class_access (teacher_id, class_level) VALUES ('T-7', '3eme année primaire')");

        self::assertSame([], $this->h->service->classesOfTeacher('T-7'), 'a legacy grant is not listed');
        self::assertFalse($this->h->service->mayTeachClass('T-7', CatalogueHarness::PRIMARY));

        // The non-vacuous half: a teacher who does hold canonical grants has a
        // non-empty list, and every entry in it passes the check.
        $listed = $this->h->service->classesOfTeacher('T-1');
        self::assertNotSame([], $listed);
        foreach ($listed as $class) {
            self::assertTrue($this->h->service->mayTeachClass('T-1', $class), $class);
        }
    }

    #[Test]
    public function a_legacy_spelling_in_a_request_asks_the_same_question_as_the_canonical_one(): void
    {
        // The request side is canonicalised, so a caller who types the old
        // spelling gets the answer for the catalogue class.
        // Compared by id: two calls return equal DTOs that are distinct objects,
        // and assertSame on objects is identity.
        $ids = static fn (array $list): array => array_map(static fn ($s): int => $s->subSubjectId, $list);

        self::assertSame(
            $ids($this->h->service->subjectsOfClass(CatalogueHarness::PRIMARY, 'T-1')),
            $ids($this->h->service->subjectsOfClass('3eme année primaire', 'T-1')),
        );
    }
}
