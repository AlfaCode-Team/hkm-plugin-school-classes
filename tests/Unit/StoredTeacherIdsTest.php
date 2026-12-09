<?php

declare(strict_types=1);

namespace Plugins\SchoolClasses\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Plugins\SchoolClasses\Domain\Catalog\StoredTeacherIds;

/**
 * The legacy's own rule, `IF(JSON_VALID(x) AND JSON_TYPE(x)='ARRAY', x, JSON_ARRAY(x))`,
 * read the same way in PHP.
 */
final class StoredTeacherIdsTest extends TestCase
{
    /** @return iterable<string, array{?string, list<string>}> */
    public static function stored(): iterable
    {
        yield 'null'                     => [null, []];
        yield 'empty string'             => ['', []];
        yield 'blank'                    => ['   ', []];
        yield 'bare scalar'              => ['T-1', ['T-1']];
        yield 'json array'               => ['["T-1"]', ['T-1']];
        yield 'two teachers'             => ['["T-1","T-2"]', ['T-1', 'T-2']];
        yield 'numeric element in array' => ['[797803]', ['797803']];
        yield 'quoted scalar is literal' => ['"T-1"', ['"T-1"']];
        yield 'duplicates collapse'      => ['["T-1","T-1"]', ['T-1']];
        yield 'empty array'              => ['[]', []];
        yield 'json object is one id'    => ['{"a":1}', ['{"a":1}']];
    }

    /** @param list<string> $expected */
    #[Test]
    #[DataProvider('stored')]
    public function it_reads_a_stored_teacher_column_as_the_legacy_does(?string $raw, array $expected): void
    {
        self::assertSame($expected, StoredTeacherIds::fromStored($raw));
    }

    #[Test]
    public function a_numeric_id_matches_whether_it_was_stored_as_a_string_or_a_number(): void
    {
        self::assertTrue(StoredTeacherIds::names('[797803]', '797803'));
        self::assertTrue(StoredTeacherIds::names('["797803"]', '797803'));
        self::assertTrue(StoredTeacherIds::names('797803', '797803'));
    }

    #[Test]
    public function a_teacher_is_not_named_by_a_longer_id_that_contains_it(): void
    {
        self::assertFalse(StoredTeacherIds::names('["T-12"]', 'T-1'));
        self::assertFalse(StoredTeacherIds::names('T-12', 'T-1'));
    }
}
