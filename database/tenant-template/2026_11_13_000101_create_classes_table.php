<?php

declare(strict_types=1);

use AlfaCode\LetMigrate\Contract\MigrationInterface;
use AlfaCode\LetMigrate\Contract\SchemaBuilderInterface;

/**
 * THE CLASSES — one row per (class level, section), reconstructed.
 *
 * `classes` has NO DDL anywhere in the legacy tree (PORT-PLAN.md §0, §8). The
 * columns below are read from the write path and every reader:
 *
 *   INSERT  public/register_class.php:115   (school_id, class_level, section, teacher_id)
 *   UPDATE  public/update_class.php:96      (class_level, section, teacher_id)
 *   UPDATE  public/edit_class.php:16        (class_level, section, teacher_id)
 *   SELECT  public/teacher/encode_primary_scores.php:33   SELECT * … class_level
 *
 * ════════════════════════════════════════════════════════════════════════════
 * `school_id` IS NOT REPRODUCED. ONE SCHOOL PER DATABASE.
 * ════════════════════════════════════════════════════════════════════════════
 *
 * The legacy row is shared by every school that has the class: `school_id` is
 * a JSON array and `register_class.php:96-103` APPENDS a second school to an
 * existing row. That is what makes `teacher_id` a JSON array too. In a
 * database that holds one school, neither array is needed: the column that
 * scoped a class to its school is the database itself.
 *
 * ════════════════════════════════════════════════════════════════════════════
 * `teacher_id` IS ONE TEACHER, NOT A JSON ARRAY — and the import says so.
 * ════════════════════════════════════════════════════════════════════════════
 *
 * In the legacy it is a JSON array because of the cross-school append above.
 * Within a single school the importer keeps the value only when the array
 * holds exactly one teacher; a multi-teacher row is reported, not guessed at.
 * This column is the class's REGISTERED teacher. It is not an access grant —
 * that is `class_access`, and the two disagree in the legacy (see PORT.md §3).
 *
 * ════════════════════════════════════════════════════════════════════════════
 * `class_level` HOLDS THE CANONICAL CATALOGUE VALUE
 * ════════════════════════════════════════════════════════════════════════════
 *
 * The legacy stores whatever spelling was typed. A row written as
 * "3eme année primaire" and one written as "3ème année primaire" are two
 * classes to every reader. The port stores the catalogue spelling only; see
 * {@see \Plugins\SchoolClasses\Domain\Catalog\ClassSpelling}.
 */
return new class implements MigrationInterface {
    public function up(SchemaBuilderInterface $schema): void
    {
        $schema->create('classes', function ($table): void {
            $table->id();

            // Catalogue spelling. varchar(120): the longest catalogue value is
            // well under that. A value outside the catalogue is refused on write.
            $table->string('class_level', 120);

            // A, B, C, D, E — register_class.php:51 is the only writer and it
            // refuses anything else. Nullable because the legacy column is.
            $table->string('section', 10)->nullable();

            // The registered teacher, ONE id. See the docblock.
            $table->string('teacher_id', 50)->nullable();

            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->timestamp('updated_at')->nullable();

            // The legacy writer checks (class_level, section) for an existing
            // row in its own code (register_class.php:66-72), which is a check
            // and not a constraint, so two concurrent requests could both pass
            // it. The constraint makes the question answerable by the database.
            $table->unique(['class_level', 'section'], 'uq_class_section');
        });
    }

    public function down(SchemaBuilderInterface $schema): void
    {
        $schema->dropIfExists('classes');
    }
};
