<?php

declare(strict_types=1);

namespace Plugins\SchoolClasses\Tests\Support;

/**
 * This plugin's own source, for a guardrail sweep, with comments removed.
 *
 * Every docblock here quotes the legacy it replaces: column names, SQL, file
 * paths. A sweep over the raw bytes fails on the documentation it exists to
 * encourage, so the sweep measures the CODE the parser sees.
 */
final class PhpSource
{
    /** @return list<string> absolute paths to every source file */
    public static function files(): array
    {
        $root = dirname(__DIR__, 2);
        $out  = [];
        foreach (['Domain', 'Application', 'Infrastructure', 'API'] as $dir) {
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($root . '/' . $dir, \FilesystemIterator::SKIP_DOTS),
            );
            /** @var \SplFileInfo $file */
            foreach ($iterator as $file) {
                if ($file->getExtension() === 'php') {
                    $out[] = $file->getPathname();
                }
            }
        }
        $out[] = $root . '/Provider.php';
        sort($out);

        return $out;
    }

    /** The file's code, with every comment and docblock removed. */
    public static function codeOf(string $path): string
    {
        $out = '';
        foreach (token_get_all((string) file_get_contents($path)) as $token) {
            if (is_array($token)) {
                if (in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                    $out .= ' ';
                    continue;
                }
                $out .= $token[1];
                continue;
            }
            $out .= $token;
        }

        return $out;
    }
}
