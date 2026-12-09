<?php

declare(strict_types=1);

namespace Plugins\SchoolClasses\Infrastructure\Persistence;

use AlfacodeTeam\PhpServicePlatform\Kernel\Ports\DatabasePort;

/**
 * The ONE DatabasePort this request uses, held so everything shares it.
 *
 * The Database plugin binds `DatabasePort` TRANSIENTLY: each `make()` is a new
 * PDO handle. A provider that resolves the port twice gets two connections.
 * {@see \Plugins\SchoolClasses\Provider::register()} resolves it once, through
 * this holder, as a singleton. Request-scoped, never app-lifetime: a connection
 * held in the CoreContainer leaks one school's database into another's request
 * under OpenSwoole.
 */
final readonly class RequestConnection
{
    public function __construct(public DatabasePort $db) {}
}
