<?php

namespace Tests\Support;

use RuntimeException;

final class FixtureCleanupCoordinator
{
    /**
     * @param  callable(): void  $verifyRuntimeIdentity
     * @param  callable(): void  $deleteOwnedFixtures
     */
    public static function clean(bool $workersStopped, callable $verifyRuntimeIdentity, callable $deleteOwnedFixtures): void
    {
        if (! $workersStopped) {
            throw new RuntimeException('Fixture cleanup is blocked until every worker has stopped.');
        }

        $verifyRuntimeIdentity();
        $deleteOwnedFixtures();
    }
}
