<?php

declare(strict_types=1);

namespace Plugins\SchoolClasses\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Plugins\SchoolClasses\Domain\Catalog\ClassSpelling;

/**
 * One spelling per class. The fold is verified injective over the 147 names of
 * the golden fixture, so a canonicalisation can never be a guess between two.
 */
final class ClassSpellingTest extends TestCase
{
    /** @return list<string> */
    private static function catalogue(): array
    {
        $fixture = json_decode(
            (string) file_get_contents(__DIR__ . '/../fixtures/legacy-class-catalog.json'),
            true,
            flags: JSON_THROW_ON_ERROR,
        );

        return $fixture['order'];
    }

    #[Test]
    public function the_fixture_holds_the_147_catalogue_classes(): void
    {
        self::assertCount(147, self::catalogue());
    }

    #[Test]
    public function every_catalogue_value_is_its_own_canonical_spelling(): void
    {
        foreach (self::catalogue() as $value) {
            self::assertSame($value, ClassSpelling::canonical($value), $value);
        }
    }

    #[Test]
    public function the_fold_is_injective_over_the_catalogue(): void
    {
        $keys = array_map([ClassSpelling::class, 'fold'], self::catalogue());

        self::assertCount(count(array_unique($keys)), $keys, 'two catalogue values fold to one key');
    }

    #[Test]
    public function the_grading_changelog_pair_resolves_to_the_one_catalogue_spelling(): void
    {
        // school-grading's CHANGELOG: both spellings were accepted by the form.
        self::assertSame('3ème année primaire', ClassSpelling::canonical('3eme année primaire'));
        self::assertSame('3ème année primaire', ClassSpelling::canonical('3ème année primaire'));
    }

    #[Test]
    public function case_accents_and_whitespace_do_not_change_the_class(): void
    {
        self::assertSame('3ème année primaire', ClassSpelling::canonical('3EME ANNEE   PRIMAIRE'));
        self::assertSame('Maternelle MS', ClassSpelling::canonical("  maternelle  ms\t"));
    }

    #[Test]
    public function canonicalising_is_idempotent(): void
    {
        foreach (['3eme année primaire', 'MATERNELLE ms', 'Maternelle MS'] as $raw) {
            $once = ClassSpelling::canonical($raw);
            self::assertSame($once, ClassSpelling::canonical((string) $once), $raw);
        }
    }

    #[Test]
    #[DataProvider('notAClassName')]
    public function a_name_that_is_not_one_class_is_refused_not_guessed(string $raw): void
    {
        self::assertNull(ClassSpelling::canonical($raw));
    }

    /** @return iterable<string, array{string}> */
    public static function notAClassName(): iterable
    {
        yield 'empty'                  => [''];
        yield 'whitespace only'        => ["   "];
        yield 'a track label, not a class' => ['École Primaire'];
        yield 'a legacy-pattern word alone' => ['Électricité'];
        yield 'an unknown grade'       => ['9ème année primaire'];
    }

    #[Test]
    public function surrounding_whitespace_is_not_part_of_the_name(): void
    {
        // The exact-value branch must return the catalogue value, not the
        // padded input that happened to pass the trimmed lookup.
        self::assertSame('Maternelle MS', ClassSpelling::canonical('  Maternelle MS  '));
        self::assertSame('3ème année primaire', ClassSpelling::canonical("\t3ème année primaire\n"));
    }

    #[Test]
    public function uppercase_accented_names_fold_to_the_catalogue_value(): void
    {
        // strtolower() would leave the É and the È alone and miss this.
        self::assertSame('3ème année primaire', ClassSpelling::canonical('3ÈME ANNÉE PRIMAIRE'));
    }

    #[Test]
    public function an_ambiguous_catalogue_refuses_to_build_an_index(): void
    {
        // The catalogue is injective today, so the guard is tested on a list
        // that is not: two values that fold to the same key must throw.
        $this->expectException(\LogicException::class);
        ClassSpelling::indexOf(['3ème année primaire', '3EME ANNEE PRIMAIRE']);
    }

    #[Test]
    public function the_fold_never_collapses_two_different_grades(): void
    {
        // A 3 and a 4 must never meet on the same key however they are spelled.
        self::assertNotSame(ClassSpelling::fold('3ème année primaire'), ClassSpelling::fold('4ème année primaire'));
    }
}
