<?php

declare(strict_types=1);

use AlfaCode\LetMigrate\Contract\MigrationInterface;
use AlfaCode\LetMigrate\Contract\SchemaBuilderInterface;

/**
 * SUB-SUBJECTS — the unit a mark is filed against, reconstructed from
 * `subject_subsubjects`, which has NO DDL in the legacy tree.
 *
 *   INSERT  admin_dash/ajax/save_global_subject.php:141   (subject_id, name, teacher_id, created_at)
 *   UPDATE  public/assign_teacher.php:84                  (teacher_id)
 *   UPDATE  public/update_subsubject_teacher.php:35       (teacher_id)
 *   UPDATE  tools/update_3sc_curriculum.php:69            (name, teacher_id)
 *   DELETE  admin_dash/ajax/update_subject_group.php:168
 *
 * ════════════════════════════════════════════════════════════════════════════
 * THE IDENTIFIER ON A MARK IS THIS ID, NOT `subjects.id`
 * ════════════════════════════════════════════════════════════════════════════
 *
 * `teacher/period_scores.php:64` says so in its own comment: "subject_id here
 * MUST be subject_subsubjects.id". `grade_scales.subject_id` and
 * `student_marks.subject_id` in school.grading hold THIS id. The migration
 * keeps the legacy id space so an import does not renumber every mark.
 *
 * ════════════════════════════════════════════════════════════════════════════
 * `teacher_id` IS A JSON ARRAY OR A BARE SCALAR — KEPT AS TEXT, READ IN PHP
 * ════════════════════════════════════════════════════════════════════════════
 *
 * `assign_teacher.php:78-95` writes a JSON array of teacher ids and says so in
 * its own comment ("JSON array of teacher IDs, one per school"), and it also
 * reads legacy rows that hold a plain string. This is the ONE column the port
 * does not normalise into rows: it is written as a whole set from the admin
 * editor, and it is decoded in PHP by
 * {@see \Plugins\SchoolClasses\Domain\Catalog\StoredTeacherIds}. The legacy's
 * SQL-side `JSON_CONTAINS` is not portable to the SQLite the tests run on, and
 * a per-sub-subject teacher set is small enough that filtering in PHP costs
 * nothing measurable.
 *
 * `text`, not varchar: an array of several teachers outgrows 255 characters
 * long before a school has that many teachers on one sub-subject, and a
 * truncated JSON array is a silent loss of assignments.
 */
return new class implements MigrationInterface {
    public function up(SchemaBuilderInterface $schema): void
    {
        $schema->create('subject_subsubjects', function ($table): void {
            $table->id();

            // `subjects.id`. No foreign key: the legacy has none, and PORT-PLAN.md
            // §8 rule 5 says not to add one to a baseline. The index below is
            // the part that matters for the join every reader makes.
            $table->integer('subject_id');

            $table->string('name', 190);

            // JSON array of teacher ids, or a legacy bare scalar. See the docblock.
            $table->text('teacher_id')->nullable();

            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->timestamp('updated_at')->nullable();

            $table->index(['subject_id'], 'idx_subsub_subject');
        });
    }

    public function down(SchemaBuilderInterface $schema): void
    {
        $schema->dropIfExists('subject_subsubjects');
    }
};
