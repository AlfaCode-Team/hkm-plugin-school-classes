<?php

declare(strict_types=1);

namespace Plugins\SchoolClasses\Tests\Support;

use AlfacodeTeam\PhpServicePlatform\Kernel\Ports\DatabasePort;

/**
 * A SECOND connection, standing in for the one the kernel builds the
 * TransactionManager on (`OnDemandLoader:103`).
 *
 * It tracks its own transaction state and touches no database, so a rollback
 * taken on it is provably decorative. Every query throws: nothing in this
 * plugin should read through the manager's handle, and if something does the
 * failure is loud rather than silently against the wrong connection.
 *
 * Copied from school.grading's test support (the ground fakes are shared; this
 * is a one-off double and is not worth a package).
 */
final class DetachedPort implements DatabasePort
{
    private bool $inTransaction = false;
    public int $begins = 0;

    public function query(string $sql, array $params = []): array
    {
        throw new \LogicException('DetachedPort must not be queried');
    }

    public function queryOne(string $sql, array $params = []): ?array
    {
        throw new \LogicException('DetachedPort must not be queried');
    }

    public function execute(string $sql, array $params = []): int
    {
        throw new \LogicException('DetachedPort must not be queried');
    }

    public function upsert(string $table, array $values, array $conflictColumns, ?array $updateColumns = null): int
    {
        throw new \LogicException('DetachedPort must not be queried');
    }

    public function lastInsertId(?string $sequence = null): string
    {
        throw new \LogicException('DetachedPort must not be queried');
    }

    public function beginTransaction(): void
    {
        $this->begins++;
        $this->inTransaction = true;
    }

    public function commit(): void
    {
        $this->inTransaction = false;
    }

    public function rollback(): void
    {
        $this->inTransaction = false;
    }

    public function inTransaction(): bool
    {
        return $this->inTransaction;
    }
}
