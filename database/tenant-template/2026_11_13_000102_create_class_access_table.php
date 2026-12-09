<?php

declare(strict_types=1);

use AlfaCode\LetMigrate\Contract\MigrationInterface;
use AlfaCode\LetMigrate\Contract\SchemaBuilderInterface;

/**
 * TEACHER-TO-CLASS GRANTS — the authority for "may this teacher touch this
 * class", reconstructed from `class_access`, which has NO DDL in the legacy.
 *
 * ════════════════════════════════════════════════════════════════════════════
 * ONE ROW PER (TEACHER, CLASS) — NOT A JSON ARRAY IN `teacher_id`
 * ════════════════════════════════════════════════════════════════════════════
 *
 * The legacy stores `teacher_id` as a JSON array, or as a bare scalar on old
 * rows (`teacher/get_teacher_classes.php:20` handles both with
 * `IF(JSON_VALID(teacher_id) AND JSON_TYPE(teacher_id) = 'ARRAY', …)`). Its
 * ONLY writer, `save_access.php:131-133`, writes ONE teacher per row:
 *
 *     INSERT INTO class_access (teacher_id, class_level) VALUES (?, ?)
 *     … json_encode([$tid]) …
 *
 * So the array is a one-element array in every row the current code writes.
 * The shape that matches what is written is the normalised shape, and it lets
 * both "my classes" and "my teachers for this class" be plain equality
 * lookups — which is also why the repository never needs `JSON_CONTAINS`,
 * a function SQLite does not have and the tests could not exercise.
 *
 * ════════════════════════════════════════════════════════════════════════════
 * NO `school_id` — and S4 IS CLOSED BY THE DATABASE, NOT BY A COLUMN
 * ════════════════════════════════════════════════════════════════════════════
 *
 * `class_access` has no school column (PORT-PLAN.md S4), so two schools
 * sharing a class name share grants. In a database per school that cannot
 * happen: there is no other school's grant in the table to share.
 */
return new class implements MigrationInterface {
    public function up(SchemaBuilderInterface $schema): void
    {
        $schema->create('class_access', function ($table): void {
            $table->id();

            // The teacher's identifier, as `teachers.teacher_id` spells it.
            // Varchar(50) matches the legacy sibling (`teachers.teacher_id`).
            $table->string('teacher_id', 50);

            // Catalogue spelling, as `classes.class_level`.
            $table->string('class_level', 120);

            $table->timestamp('created_at')->nullable()->useCurrent();

            // A grant is either held or not. The unique pair makes a second
            // grant of the same class to the same teacher a no-op at the
            // database, where the legacy would insert a duplicate row.
            $table->unique(['teacher_id', 'class_level'], 'uq_access_pair');

            // "Who teaches this class" — the write-side read the legacy does
            // as a full scan of `class_access` on every page load.
            $table->index(['class_level'], 'idx_access_class');
        });
    }

    public function down(SchemaBuilderInterface $schema): void
    {
        $schema->dropIfExists('class_access');
    }
};
