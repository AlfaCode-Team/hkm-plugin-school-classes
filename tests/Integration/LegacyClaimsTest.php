<?php

declare(strict_types=1);

namespace Plugins\SchoolClasses\Tests\Integration;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Every legacy citation in this plugin is READ and ASSERTED, in both directions.
 *
 *   forward:  every `file.php:NN[-MM]` written in the plugin's source or docs
 *             has an entry below, and the cited lines contain the quoted text;
 *   backward: every entry below is still cited somewhere in the plugin, so a
 *             citation removed from the docs does not leave a dead assertion.
 *
 * A citation is resolved against the legacy tree at `ElimuSystem/`, first as
 * written and then under `public/`. The suite SKIPS when that tree is absent, as
 * the catalogue's diff harness does; a checkout without the legacy tree still
 * runs everything else.
 */
final class LegacyClaimsTest extends TestCase
{
    private const LEGACY = '/Users/user/Documents/HKMCODE/PROJECTS/ElimuSystem';

    /**
     * citation as written in the plugin => a fragment its lines must contain.
     *
     * @var array<string, string>
     */
    private const CLAIMS = [
        'admin_dash/ajax/delete_subject_group.php:79'      => 'DELETE FROM `subjects`',
        'admin_dash/ajax/save_global_subject.php:111'      => 'INSERT INTO `subjects`',
        'admin_dash/ajax/save_global_subject.php:141'      => 'INSERT INTO `subject_subsubjects`',
        'admin_dash/ajax/update_subject_group.php:161'     => 'UPDATE `subjects` SET name',
        'admin_dash/ajax/update_subject_group.php:168'     => 'DELETE FROM `subject_subsubjects`',
        'assign_teacher.php:78-95'                         => 'JSON array of teacher IDs',
        'public/assign_teacher.php:84'                     => 'UPDATE subject_subsubjects SET teacher_id',
        'edit_class.php:16'                                => 'UPDATE classes SET class_level',
        'public/edit_class.php:16'                         => 'UPDATE classes SET class_level',
        'public/register_class.php:115'                    => 'INSERT INTO classes',
        'register_class.php:115'                           => 'INSERT INTO classes',
        'register_class.php:118-122'                       => 'json_encode([$teacher_id]',
        'register_class.php:43'                            => "\$_POST['class_level']",
        'register_class.php:51'                            => "['A','B','C','D','E']",
        'register_class.php:66-72'                         => 'FROM classes',
        'register_class.php:96-103'                        => '$tidArr[] = $teacher_id',
        'public/update_class.php:96'                       => 'UPDATE classes SET class_level',
        'update_class.php:96'                              => 'UPDATE classes SET class_level',
        'public/update_subsubject_teacher.php:35'          => 'UPDATE subject_subsubjects SET teacher_id',
        'tools/update_3sc_curriculum.php:69'               => 'UPDATE `subject_subsubjects` SET name',
        'public/api/get_classes.php:49-50'                 => 'FROM arrival_times',
        'public/teacher/encode_primary_scores.php:33'      => 'SELECT * FROM classes',
        'teacher/encode_primary_scores.php:19'             => 'JSON_CONTAINS(teacher_id, :tid)',
        'teacher/encode_primary_scores.php:25'             => "stripos(\$cl, 'primaire')",
        'teacher/encode_primary_scores.php:33'             => 'SELECT * FROM classes',
        'teacher/encode_primary_scores.php:1554'           => "fetch('enregistrer-moyenne'",
        'routing/routes.php:184'                           => "'enseignant/accueil'",
        'routing/routes.php:194'                           => "'enseignant/enregistrer-moyenne'",
        'routing/routes.php:481'                           => "'lire-eleves'",
        'save_access.php:98-99'                            => 'ATTR_EMULATE_PREPARES=false',
        'save_access.php:100-101'                          => 'IF(JSON_VALID(teacher_id)',
        'save_access.php:103-115'                          => '[797803]',
        'save_access.php:131-133'                          => 'INSERT INTO class_access (teacher_id, class_level)',
        'teacher/get_teacher_classes.php:20'               => 'IF(JSON_VALID(teacher_id)',
        'teacher/period_scores.php:64'                     => 'subject_subsubjects.id',
        'teacher/save_average.php:101'                     => 'JOIN subjects s ON s.id = ss.subject_id',
        'teacher/save_average.php:31-34'                   => "empty(\$_SESSION['teacher_id'])",
        'teacher/save_average.php:34'                      => "(int)\$_SESSION['teacher_id']",
        'teacher/get_subjects_by_class.php:58'             => 'cette classe."], 403',
        'teacher/manuel_attendance/attendance_fetch_classes.php:16' => 'FROM class_access',
        'teacher/teacher_home_page.php:18'                 => 'FROM class_access ca',
        'get_students.php:14'                              => 'WHERE teacher_id = :tid AND class_level = :class',
        'get_students.php:14-16'                           => 'Unauthorized access to class',
    ];

    private static function legacyRoot(): ?string
    {
        return is_dir(self::LEGACY) ? self::LEGACY : null;
    }

    /** @return list<string> every citation written in the plugin's own source and docs */
    private static function citationsWritten(): array
    {
        $root = dirname(__DIR__, 2);
        $files = [$root . '/Provider.php', $root . '/README.md', $root . '/CLAUDE.md', $root . '/CHANGELOG.md'];
        foreach (['Domain', 'Application', 'Infrastructure', 'API', 'database', 'docs'] as $dir) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/' . $dir, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) {
                if (in_array($f->getExtension(), ['php', 'md'], true)) {
                    $files[] = $f->getPathname();
                }
            }
        }

        $found = [];
        foreach ($files as $file) {
            preg_match_all('/[A-Za-z0-9_.\/-]+\.php:\d+(?:-\d+)?/', (string) file_get_contents($file), $m);
            array_push($found, ...$m[0]);
        }
        $found = array_values(array_unique($found));
        sort($found);

        return $found;
    }

    /** @return array{string, int, int}|null the file, its first and last line */
    private static function resolve(string $citation): ?array
    {
        $legacy = self::legacyRoot();
        if ($legacy === null) {
            return null;
        }
        if (! preg_match('/^(.+?):(\d+)(?:-(\d+))?$/', $citation, $m)) {
            throw new \LogicException("unparseable citation {$citation}");
        }
        $path  = $m[1];
        $first = (int) $m[2];
        $last  = isset($m[3]) && $m[3] !== '' ? (int) $m[3] : $first;

        foreach ([$legacy . '/' . $path, $legacy . '/public/' . $path] as $candidate) {
            if (is_file($candidate)) {
                return [$candidate, $first, $last];
            }
        }
        throw new \RuntimeException("cited file does not exist in the legacy tree: {$path}");
    }

    #[Test]
    public function every_citation_written_in_the_plugin_has_an_assertion(): void
    {
        $unasserted = array_values(array_diff(self::citationsWritten(), array_keys(self::CLAIMS)));

        self::assertSame([], $unasserted, 'a citation written without an assertion is the defect this test exists for');
    }

    #[Test]
    public function every_assertion_is_still_cited_by_the_plugin(): void
    {
        $stale = array_values(array_diff(array_keys(self::CLAIMS), self::citationsWritten()));

        self::assertSame([], $stale, 'an assertion for a citation the plugin no longer writes is dead');
    }

    #[Test]
    #[\PHPUnit\Framework\Attributes\DataProvider('claims')]
    public function the_cited_lines_say_what_the_plugin_says_they_say(string $citation, string $fragment): void
    {
        if (self::legacyRoot() === null) {
            self::markTestSkipped('the legacy tree is not beside this workspace');
        }

        [$file, $first, $last] = self::resolve($citation);
        $lines = file($file, FILE_IGNORE_NEW_LINES);
        self::assertIsArray($lines);
        self::assertLessThanOrEqual(count($lines), $last, "{$citation} is past the end of the file");

        $text = implode("\n", array_slice($lines, $first - 1, $last - $first + 1));
        self::assertStringContainsString(
            $fragment,
            $text,
            "{$citation} no longer contains {$fragment}",
        );
    }

    /** @return iterable<string, array{string, string}> */
    public static function claims(): iterable
    {
        foreach (self::CLAIMS as $citation => $fragment) {
            yield $citation => [$citation, $fragment];
        }
    }

    #[Test]
    public function the_legacy_writer_of_class_access_checks_no_class_grant(): void
    {
        // The NEGATIVE claim behind PORT §6 F1. The three mark writers never
        // mention class_access. If one starts to, this test must be revisited.
        if (self::legacyRoot() === null) {
            self::markTestSkipped('the legacy tree is not beside this workspace');
        }

        foreach (['teacher/save_average.php', 'teacher/save_average_maternelle.php', 'teacher/modify_score.php'] as $writer) {
            $source = (string) file_get_contents(self::legacyRoot() . '/public/' . $writer);
            self::assertSame(0, substr_count($source, 'class_access'), "{$writer} now mentions class_access");
        }
    }

    #[Test]
    public function the_collation_the_legacy_schema_uses_is_as_cited(): void
    {
        if (self::legacyRoot() === null) {
            self::markTestSkipped('the legacy tree is not beside this workspace');
        }

        $lines = file(self::legacyRoot() . '/public/admin_archive.sql', FILE_IGNORE_NEW_LINES);
        self::assertIsArray($lines);
        self::assertStringContainsString('utf8mb4_uca1400_ai_ci', $lines[31], 'public/admin_archive.sql:32');
    }
}
