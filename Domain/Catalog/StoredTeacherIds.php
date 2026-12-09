<?php

declare(strict_types=1);

namespace Plugins\SchoolClasses\Domain\Catalog;

/**
 * Decode a stored teacher column into the teacher ids it names.
 *
 * The legacy writes a JSON array (`["T1","T2"]`) and reads a bare scalar on
 * old rows. Its readers apply one rule, written in SQL as
 *
 *     IF(JSON_VALID(teacher_id) AND JSON_TYPE(teacher_id) = 'ARRAY',
 *        teacher_id, JSON_ARRAY(teacher_id))
 *
 * (`teacher/get_teacher_classes.php:20`, `save_access.php:100-101`). This is that
 * rule in PHP, so the port reads a column the same way whatever the database
 * engine is. Two details matter and are tested:
 *
 *  - a NON-list value (a scalar, or a JSON object) is ONE id, the raw text as stored. A stored `"T1"` with
 *    its quotes is the literal id `"T1"`, because that is what the legacy's
 *    `JSON_ARRAY(teacher_id)` branch wraps;
 *  - array elements are compared as STRINGS. `save_access.php:103-115` exists
 *    because a numeric id written as `[797803]` must match `"797803"`.
 */
final class StoredTeacherIds
{
    /** @return list<string> */
    public static function fromStored(?string $raw): array
    {
        if ($raw === null || trim($raw) === '') {
            return [];
        }

        // JSON_TYPE = 'ARRAY' is a LIST. A JSON object is not one, so it is a
        // literal id exactly as a scalar is: `{"a":1}` names the teacher
        // `{"a":1}`, not a teacher called `1`.
        $decoded = json_decode($raw, true);
        if (! is_array($decoded) || ! array_is_list($decoded)) {
            return [trim($raw)];
        }

        $ids = [];
        foreach ($decoded as $value) {
            $id = trim((string) $value);
            if ($id !== '' && ! in_array($id, $ids, true)) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /** Does the stored column name this teacher? */
    public static function names(?string $raw, string $teacherId): bool
    {
        return in_array(trim($teacherId), self::fromStored($raw), true);
    }
}
