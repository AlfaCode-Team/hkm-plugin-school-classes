<?php

declare(strict_types=1);

namespace Plugins\SchoolClasses\Tests\Integration;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Plugins\SchoolClasses\Tests\Support\PhpSource;

/**
 * Source-level rules the runtime cannot enforce by itself.
 *
 * Each sweep reads the CODE (comments removed) so a rule is measured against
 * what runs, not against prose that quotes the legacy.
 */
final class GuardrailsTest extends TestCase
{
    /**
     * The one import a Domain file may take from outside Domain/: the published
     * GradingSystem enum, which ClassCatalog returns as its value type. It is a
     * value of the catalogue's own answer, and nothing in it depends on a
     * vendor, a database or a request.
     */
    private const DOMAIN_IMPORT_ALLOW_LIST = [
        'Plugins\\SchoolClasses\\API\\Enums\\GradingSystem',
    ];

    /** @return iterable<string, array{string}> */
    public static function sources(): iterable
    {
        foreach (PhpSource::files() as $file) {
            yield basename($file) . ':' . md5($file) => [$file];
        }
    }

    #[Test]
    #[\PHPUnit\Framework\Attributes\DataProvider('sources')]
    public function no_source_reads_a_superglobal_or_the_environment_directly(string $file): void
    {
        $code = PhpSource::codeOf($file);

        self::assertDoesNotMatchRegularExpression(
            '/\$_(SESSION|GET|POST|SERVER|COOKIE|REQUEST|ENV|FILES)\b|\bgetenv\s*\(/',
            $code,
            basename($file) . ' reads request or environment state directly',
        );
    }

    #[Test]
    #[\PHPUnit\Framework\Attributes\DataProvider('sources')]
    public function no_source_uses_an_ascii_only_case_function_on_a_name(string $file): void
    {
        // strtolower() is ASCII-only since PHP 8.2 and broke a legacy status
        // check on DESACTIVÉ. Names are folded with mb_strtolower.
        self::assertDoesNotMatchRegularExpression(
            '/\b(strtolower|strtoupper|ucfirst|lcfirst)\s*\(/',
            PhpSource::codeOf($file),
            basename($file) . ' uses an ASCII-only case function',
        );
    }

    #[Test]
    #[\PHPUnit\Framework\Attributes\DataProvider('sources')]
    public function no_source_depends_on_a_json_function_the_tests_cannot_run(string $file): void
    {
        // The repository runs on SQLite in the suite, which has no JSON_CONTAINS
        // or JSON_VALID. A query that needs one would be unverified.
        self::assertDoesNotMatchRegularExpression(
            '/\bJSON_(CONTAINS|VALID|TYPE|OVERLAPS|QUOTE|ARRAY)\b/',
            PhpSource::codeOf($file),
            basename($file) . ' depends on a MariaDB-only JSON function',
        );
    }

    #[Test]
    public function the_domain_imports_nothing_outside_domain_except_the_allow_list(): void
    {
        $root = dirname(__DIR__, 2) . '/Domain';
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        $bad = [];

        /** @var \SplFileInfo $file */
        foreach ($iterator as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            preg_match_all('/^\s*use\s+([\w\\\\]+)\s*;/m', PhpSource::codeOf($file->getPathname()), $matches);
            foreach ($matches[1] as $import) {
                if (str_starts_with($import, 'Plugins\\SchoolClasses\\Domain\\')) {
                    continue;
                }
                if (in_array($import, self::DOMAIN_IMPORT_ALLOW_LIST, true)) {
                    continue;
                }
                $bad[] = $file->getFilename() . ' imports ' . $import;
            }
        }

        self::assertSame([], $bad);
    }

    #[Test]
    public function the_request_scoped_connection_and_manager_are_singletons(): void
    {
        // `bind()` with no shared flag re-runs the factory per make(), and with a
        // transient port that is a new PDO each time. Both must be shared.
        $code = PhpSource::codeOf(dirname(__DIR__, 2) . '/Provider.php');

        self::assertMatchesRegularExpression('/singleton\(\s*RequestConnection::class/', $code);
        self::assertMatchesRegularExpression('/singleton\(\s*TransactionManager::class/', $code);
        self::assertDoesNotMatchRegularExpression('/bind\(\s*RequestConnection::class/', $code);
    }

    #[Test]
    public function the_repository_is_internal_and_the_stored_contract_is_public(): void
    {
        $code = PhpSource::codeOf(dirname(__DIR__, 2) . '/Provider.php');

        self::assertMatchesRegularExpression('/bindInternal\(\s*CatalogueRepository::class/', $code);
        self::assertMatchesRegularExpression('/bind\(\s*SchoolCatalogueContract::class/', $code);
    }

    #[Test]
    public function the_plugin_declares_no_env_var_and_no_route(): void
    {
        $manifest = json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/module.json'), true, flags: JSON_THROW_ON_ERROR);

        self::assertSame([], $manifest['config'], 'a read-only catalogue has nothing to configure');
        self::assertSame([], $manifest['routes'], 'routes belong to the controllers, which are not in this port');
    }

    #[Test]
    public function the_stored_service_is_read_only(): void
    {
        // No write method exists on the repository, and the service writes nothing.
        $repo = PhpSource::codeOf(dirname(__DIR__, 2) . '/Infrastructure/Persistence/CatalogueRepository.php');
        self::assertDoesNotMatchRegularExpression('/->(execute|upsert|beginTransaction|commit)\s*\(/', $repo);
        self::assertDoesNotMatchRegularExpression('/\b(INSERT|UPDATE|DELETE)\s/i', $repo);
    }

    #[Test]
    public function the_only_routes_are_read_only_pages_behind_auth(): void
    {
        // The pages list and show; nothing on them writes, so no route may POST.
        $manifest = json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/module.json'), true, flags: JSON_THROW_ON_ERROR);

        self::assertNotEmpty($manifest['groups']);
        foreach ($manifest['groups'] as $group) {
            self::assertSame(['auth'], $group['filters'], $group['prefix'] . ' must sit behind auth');
            self::assertSame(['http.pageflow'], $group['requires'], $group['prefix'] . ' pulls Pageflow only for its pages');
            foreach ($group['routes'] as $route) {
                self::assertSame('GET', $route['method'], $route['name'] . ' must be a read');
            }
        }
    }

    #[Test]
    public function the_page_controller_and_read_model_contain_no_write_path(): void
    {
        foreach (['Infrastructure/Http/Controllers/ClassesFlowController.php', 'Application/Services/ClassRegisterService.php'] as $rel) {
            $code = PhpSource::codeOf(dirname(__DIR__, 2) . '/' . $rel);
            self::assertDoesNotMatchRegularExpression('/->(execute|upsert|beginTransaction|commit|rollback)\s*\(/', $code, $rel);
            self::assertDoesNotMatchRegularExpression('/\b(INSERT|UPDATE|DELETE)\s/i', $code, $rel);
        }
    }
}
