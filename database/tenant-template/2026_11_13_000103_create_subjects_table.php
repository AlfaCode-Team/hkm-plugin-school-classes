<?php

declare(strict_types=1);

use AlfaCode\LetMigrate\Contract\MigrationInterface;
use AlfaCode\LetMigrate\Contract\SchemaBuilderInterface;

/**
 * SUBJECT GROUPS — the first level of a class's curriculum, reconstructed from
 * `subjects`, which has NO DDL in the legacy tree.
 *
 * Columns, from the write path and the readers:
 *
 *   INSERT  admin_dash/ajax/save_global_subject.php:111   (name, class_level, sous_titre, created_at)
 *   UPDATE  admin_dash/ajax/update_subject_group.php:161  (name, sous_titre)
 *   DELETE  admin_dash/ajax/delete_subject_group.php:79
 *   SELECT  teacher/get_subjects_by_class.php             (id, name, sous_titre, class_level)
 *
 * A subject group is a TITLE ("Mathématiques") over one or more sub-subjects
 * ("Algèbre", "Géométrie"). The class relationship is on the GROUP, not the
 * sub-subject: `s.class_level = :cl` is the join every reader makes.
 *
 * `class_level` holds the canonical catalogue spelling. See the classes
 * migration, and {@see \Plugins\SchoolClasses\Domain\Catalog\ClassSpelling}.
 *
 * No `school_id`: one school per database (PORT-PLAN.md S3 is decided, not
 * inherited — the curriculum here is THIS school's, and the global-subject
 * editor writes into this database only).
 */
return new class implements MigrationInterface {
    public function up(SchemaBuilderInterface $schema): void
    {
        $schema->create('subjects', function ($table): void {
            $table->id();

            $table->string('class_level', 120);

            // The group title. varchar(190) is an assumption, not read from DDL;
            // PORT-PLAN.md §8 asks production to confirm the length.
            $table->string('name', 190);

            $table->string('sous_titre', 190)->nullable();

            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->timestamp('updated_at')->nullable();

            // "The subjects of this class" — every reader's first step.
            $table->index(['class_level'], 'idx_subjects_class');
        });
    }

    public function down(SchemaBuilderInterface $schema): void
    {
        $schema->dropIfExists('subjects');
    }
};
