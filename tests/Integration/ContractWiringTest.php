<?php

declare(strict_types=1);

namespace Plugins\SchoolClasses\Tests\Integration;

use AlfacodeTeam\PhpServicePlatform\Kernel\Container\CoreContainer;
use AlfacodeTeam\PhpServicePlatform\Kernel\Container\ModuleContainer;
use AlfacodeTeam\PhpServicePlatform\Kernel\Database\TransactionManager;
use AlfacodeTeam\PhpServicePlatform\Kernel\Ports\DatabasePort;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Plugins\SchoolClasses\API\Contracts\SchoolCatalogueContract;
use Plugins\SchoolClasses\API\Contracts\SchoolClassesContract;
use Plugins\SchoolClasses\Application\Services\SchoolCatalogueService;
use Plugins\SchoolClasses\Application\Services\SchoolClassesService;
use Plugins\SchoolClasses\Infrastructure\Persistence\RequestConnection;
use Plugins\SchoolClasses\Provider;
use Plugins\SchoolClasses\Tests\Support\DetachedPort;

/**
 * THE SEAMS: `module.json` against the Provider, and the Provider against a
 * real ModuleContainer whose DatabasePort binding is TRANSIENT, as the Database
 * plugin's is. A mismatch in the manifest is silent, so only a test catches it.
 */
final class ContractWiringTest extends TestCase
{
    /** @return array<string, mixed> */
    private function manifest(): array
    {
        return (array) json_decode(
            (string) file_get_contents(dirname(__DIR__, 2) . '/module.json'),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
    }

    /** A container shaped like production: a TRANSIENT port, a scoped module. */
    private function container(): ModuleContainer
    {
        $core = new CoreContainer();
        // The pure contract is NOT pre-bound on the core: a core instance would
        // answer for it even if Provider stopped binding it.
        $core->bind(DatabasePort::class, static fn (): DatabasePort => new DetachedPort());

        $container = new ModuleContainer($core);
        $container->setScope('school.classes');
        (new Provider())->register($container);

        return $container;
    }

    #[Test]
    public function the_provider_mirrors_the_manifest(): void
    {
        $manifest = $this->manifest();
        $provider = new Provider();

        self::assertSame($manifest['solves'], $provider->solves());
        self::assertSame($manifest['requires'], $provider->requires());
        self::assertSame($manifest['exposes'], $provider->exposes());
    }

    #[Test]
    public function the_manifest_exposes_the_pure_and_the_stored_contract(): void
    {
        self::assertSame(
            [SchoolClassesContract::class, SchoolCatalogueContract::class],
            $this->manifest()['exposes'],
        );
    }

    #[Test]
    public function the_pure_contract_still_resolves_to_the_pure_service(): void
    {
        // The existing consumers depend on this. Changing it would break them.
        self::assertInstanceOf(SchoolClassesService::class, $this->container()->make(SchoolClassesContract::class));
    }

    #[Test]
    public function the_stored_service_reads_through_the_request_connection(): void
    {
        // A repository on a fresh port would answer from a different handle than
        // the one the transaction manager brackets. Reached through reflection on
        // the two private properties, because the repository is internal.
        $container = $this->container();
        $service    = $container->make(SchoolCatalogueContract::class);
        $repository = (new \ReflectionProperty($service, 'repo'))->getValue($service);
        $db         = (new \ReflectionProperty($repository, 'db'))->getValue($repository);

        self::assertSame($container->make(RequestConnection::class)->db, $db);
    }

    #[Test]
    public function the_stored_contract_resolves_to_the_stored_service(): void
    {
        self::assertInstanceOf(SchoolCatalogueService::class, $this->container()->make(SchoolCatalogueContract::class));
    }

    #[Test]
    public function the_connection_is_SHARED_even_when_the_port_binding_is_transient(): void
    {
        // The port binding is transient: each make() is a NEW handle. With a
        // plain bind() the connection holder would be re-run per resolution and
        // every repository would get its own PDO. The test must fail if the
        // singleton() on RequestConnection is replaced by bind().
        $core = new CoreContainer();
        $core->bind(DatabasePort::class, static fn (): DatabasePort => new DetachedPort());
        self::assertNotSame(
            $core->make(DatabasePort::class),
            $core->make(DatabasePort::class),
            'the port binding under test is not transient, so this test proves nothing',
        );

        $container = $this->container();
        $first  = $container->make(RequestConnection::class);
        $second = $container->make(RequestConnection::class);

        self::assertSame($first, $second, 'RequestConnection is not shared');
        self::assertSame($first->db, $second->db, 'two repositories would hold different handles');
    }

    #[Test]
    public function the_transaction_manager_brackets_the_repository_connection(): void
    {
        // Without the rebind the kernel builds the manager on the CORE port
        // (OnDemandLoader:103), a different handle. begin() must reach the
        // connection the repository holds, or rollbacks are decorative.
        $container = $this->container();
        $connection = $container->make(RequestConnection::class);
        $manager = $container->make(TransactionManager::class);

        self::assertFalse($connection->db->inTransaction());
        $manager->begin();
        self::assertTrue($connection->db->inTransaction(), 'the manager brackets a different connection');
        $manager->rollback();
    }

    #[Test]
    public function the_transaction_manager_is_shared_within_a_request(): void
    {
        $container = $this->container();

        self::assertSame($container->make(TransactionManager::class), $container->make(TransactionManager::class));
    }

    #[Test]
    public function the_read_model_is_internal_to_this_module(): void
    {
        // The admin pages reach the read model through the owning scope, which
        // is how ExecuteStage calls a controller (makeInScope). Nothing else may.
        $container = $this->container();
        self::assertInstanceOf(
            \Plugins\SchoolClasses\Application\Services\ClassRegisterService::class,
            $container->makeInScope(\Plugins\SchoolClasses\Application\Services\ClassRegisterService::class, 'school.classes'),
        );

        $this->expectException(\AlfacodeTeam\PhpServicePlatform\Kernel\Exceptions\ScopeViolationException::class);
        $container->make(\Plugins\SchoolClasses\Application\Services\ClassRegisterService::class);
    }
}
