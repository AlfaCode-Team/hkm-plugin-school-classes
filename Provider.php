<?php

declare(strict_types=1);

namespace Plugins\SchoolClasses;

use AlfacodeTeam\PhpServicePlatform\Kernel\Contracts\ModuleContract;
use Plugins\SchoolClasses\API\Contracts\SchoolCatalogueContract;
use Plugins\SchoolClasses\API\Contracts\SchoolClassesContract;
use Plugins\SchoolClasses\Application\Services\ClassRegisterService;
use Plugins\SchoolClasses\Application\Services\SchoolCatalogueService;
use Plugins\SchoolClasses\Application\Services\SchoolClassesService;
use Plugins\SchoolClasses\Infrastructure\Persistence\CatalogueRepository;
use Plugins\SchoolClasses\Infrastructure\Persistence\RequestConnection;
use AlfacodeTeam\PhpServicePlatform\Kernel\Container\ModuleContainer;
use AlfacodeTeam\PhpServicePlatform\Kernel\Database\TransactionManager;
use AlfacodeTeam\PhpServicePlatform\Kernel\Ports\DatabasePort;
use AlfacodeTeam\PhpServicePlatform\Kernel\Events\EventBus;
use AlfacodeTeam\PhpServicePlatform\Kernel\Pipelines\Cli\CliPipeline;
use AlfacodeTeam\PhpServicePlatform\Kernel\Pipelines\Http\HttpPipeline;
use AlfacodeTeam\PhpServicePlatform\Kernel\Pipelines\Worker\WorkerPipeline;

/**
 * SchoolClasses — wires the 'school.classes' domain.
 *
 * The class catalog (12 sections), classes, subjects, sub-subjects and teacher-to-class grants.
 *
 * Keep this module focused on ONE business domain. Wire internal bindings with
 * $container->bindInternal(); publish cross-module contracts with $container->bind().
 */
final class Provider implements ModuleContract
{
    public function solves(): string
    {
        return 'school.classes';
    }

    /** @return list<string> module DOMAINS — mirrors module.json "requires" */
    public function requires(): array
    {
        return [
            'database.management',
            'school.directory',
        ];
    }

    /** @return list<class-string> */
    public function exposes(): array
    {
        return [SchoolClassesContract::class, SchoolCatalogueContract::class];
    }

    public function register(ModuleContainer $container): void
    {
        // Public — pure catalogue, no database. Unchanged by the stored half.
        $container->bind(
            SchoolClassesContract::class,
            static fn(): SchoolClassesContract => new SchoolClassesService(),
        );

        // ONE connection for the repository AND the transaction manager.
        //
        // `singleton()`, NOT `bind()`: `ModuleContainer::bind()` takes
        // `bool $shared = false`, so a plain `bind()` re-runs the factory on
        // every `make()`, and under the Database plugin's TRANSIENT
        // `DatabasePort` each run is a new PDO. See RequestConnection.
        $container->singleton(
            RequestConnection::class,
            static fn($c): RequestConnection => new RequestConnection($c->make(DatabasePort::class)),
        );

        // Rebound onto this connection. Without it the kernel builds the
        // manager from the CORE container's port (OnDemandLoader:103), which
        // under tenancy is the CENTRAL database. Shared for the same reason.
        $container->singleton(
            TransactionManager::class,
            static fn($c): TransactionManager
                => new TransactionManager($c->make(RequestConnection::class)->db),
        );

        $container->bindInternal(
            CatalogueRepository::class,
            static fn($c): CatalogueRepository
                => new CatalogueRepository($c->make(RequestConnection::class)->db),
        );

        // Public — the stored half. Resolves or the boot fails: there is no
        // default, because a default that answers "no grant" for everyone
        // would silently hide every class from every teacher.
        // Internal — the read model behind the two admin pages. Reached only from
        // this module's own controller, so it adds nothing to the published contracts.
        $container->bindInternal(
            ClassRegisterService::class,
            static fn($c): ClassRegisterService
                => new ClassRegisterService(
                    $c->make(CatalogueRepository::class),
                    $c->make(SchoolCatalogueContract::class),
                    $c->make(SchoolClassesContract::class),
                ),
        );

        $container->bind(
            SchoolCatalogueContract::class,
            static fn($c): SchoolCatalogueContract
                => new SchoolCatalogueService($c->make(CatalogueRepository::class)),
        );
    }

    public function boot(HttpPipeline $http, CliPipeline $cli, WorkerPipeline $worker, EventBus $events): void
    {
        // Register pipeline hooks / event subscriptions here.
    }
}
