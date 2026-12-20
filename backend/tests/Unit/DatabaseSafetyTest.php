<?php

namespace Tests\Unit;

use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\DatabaseIndependentTest;
use Tests\RequiresRuntimeDatabase;
use Tests\Support\ConcurrentFixtureCleanupPlan;
use Tests\Support\ConcurrentWorkerResult;
use Tests\Support\DatabaseIdentityGuard;
use Tests\Support\DatabaseIdentityVerifier;
use Tests\Support\FixtureCleanupCoordinator;
use Tests\Support\GuardedTestMigrationLifecycle;
use Tests\Support\TestLifecycleGuard;

final class DatabaseSafetyTest extends TestCase
{
    public function test_local_runtime_identity_is_authorized(): void
    {
        DatabaseIdentityGuard::assertAuthorized('runtime', $this->policy('runtime'), $this->identity('runtime'));
        $this->assertTrue(true);
    }

    public function test_local_migration_identity_is_authorized_only_for_migration_context(): void
    {
        DatabaseIdentityGuard::assertAuthorized('migration', $this->policy('migration'), $this->identity('migration'));
        $this->assertThrows(fn () => DatabaseIdentityGuard::assertAuthorized('runtime', $this->policy('runtime'), $this->identity('migration')));
        $this->assertThrows(fn () => DatabaseIdentityGuard::assertAuthorized('migration', $this->policy('migration'), $this->identity('runtime')));
    }

    #[DataProvider('invalidIdentities')]
    public function test_unsafe_identity_is_rejected(array $changes, string $operation = 'runtime'): void
    {
        $expected = $this->policy($operation);
        $actual = array_replace($this->identity($operation), $changes);
        $this->assertThrows(fn () => DatabaseIdentityGuard::assertAuthorized($operation, $expected, $actual));
    }

    public static function invalidIdentities(): iterable
    {
        yield 'wrong database' => [['database' => 'riceflow_dev']];
        yield 'wrong role' => [['role' => 'riceflow_dev_app']];
        yield 'wrong server' => [['host' => '127.0.0.2']];
        yield 'wrong port' => [['port' => 5433]];
        yield 'wrong driver' => [['driver' => 'sqlite']];
        yield 'missing database' => [['database' => null]];
        yield 'malformed server' => [['host' => '127.0.0.1/32']];
        yield 'URL override' => [['url_override' => true]];
        yield 'alternate connection' => [['connection_override' => true]];
        yield 'role switched' => [['session_role' => 'riceflow_test_migrator']];
        yield 'superuser' => [['superuser' => true]];
        yield 'bypass RLS' => [['bypass_rls' => true]];
        yield 'runtime can create schema' => [['can_create_schema' => true]];
    }

    public function test_unknown_profile_and_operation_fail_closed(): void
    {
        $this->assertThrows(fn () => DatabaseIdentityGuard::expected('ci', 'runtime'));
        $this->assertThrows(fn () => DatabaseIdentityGuard::expected('local', 'anything'));
        $this->assertThrows(fn () => DatabaseIdentityGuard::assertAuthorized('anything', [], []));
    }

    public function test_guard_failure_prevents_protected_operation_and_error_is_sanitized(): void
    {
        $called = false;
        try {
            DatabaseIdentityGuard::assertAuthorized('runtime', $this->policy('runtime'), $this->identity('runtime', [
                'database' => 'wrong?password=do-not-print',
            ]));
            $called = true;
        } catch (RuntimeException $error) {
            $this->assertStringNotContainsString('password', $error->getMessage());
            $this->assertStringNotContainsString('do-not-print', $error->getMessage());
        }
        $this->assertFalse($called);
    }

    public function test_missing_expected_or_actual_identity_fails_closed(): void
    {
        $expected = $this->policy('runtime');
        unset($expected['database']);
        $this->assertThrows(fn () => DatabaseIdentityGuard::assertAuthorized('runtime', $expected, $this->identity('runtime')));
        $actual = $this->identity('runtime');
        unset($actual['host']);
        $this->assertThrows(fn () => DatabaseIdentityGuard::assertAuthorized('runtime', $this->policy('runtime'), $actual));
    }

    public function test_identity_verifier_uses_injected_identity_boundary_and_sanitizes_failures(): void
    {
        $configuration = $this->connectionConfig('runtime');
        $connection = new \stdClass;
        $retrieved = false;
        DatabaseIdentityVerifier::verify('pgsql', 'local', 'runtime', $configuration, $connection, function (object $given) use ($connection, &$retrieved): array {
            $this->assertSame($connection, $given);
            $retrieved = true;

            return $this->identity('runtime');
        });
        $this->assertTrue($retrieved);

        $this->assertThrows(fn () => DatabaseIdentityVerifier::verify(
            'pgsql', 'local', 'runtime', $configuration, $connection,
            static fn () => throw new RuntimeException('secret=never-exposed'),
        ));

        try {
            DatabaseIdentityVerifier::verify('pgsql', 'local', 'runtime', $configuration, $connection, static fn () => ['database' => null]);
            $this->fail('Incomplete identity should fail.');
        } catch (RuntimeException $error) {
            $this->assertStringNotContainsString('secret=', $error->getMessage());
        }

        foreach ([
            'driver' => 'sqlite',
            'database' => 'riceflow_dev',
            'host' => '127.0.0.2',
            'port' => 5433,
            'username' => 'riceflow_dev_app',
            'url' => 'postgres://secret@host/db',
        ] as $key => $value) {
            $this->assertThrows(fn () => DatabaseIdentityVerifier::verify(
                'pgsql', 'local', 'runtime', array_replace($configuration, [$key => $value]), $connection,
                fn () => $this->identity('runtime'),
            ));
        }
    }

    public function test_runtime_guard_rejects_an_overridden_default_connection(): void
    {
        DatabaseIdentityVerifier::assertRuntimeDefaultConnection('pgsql');
        foreach (['sqlite', 'mysql', 'riceflow_test_migrator', ''] as $connectionName) {
            $this->assertThrows(fn () => DatabaseIdentityVerifier::assertRuntimeDefaultConnection($connectionName));
        }
    }

    public function test_migration_lifecycle_invokes_only_after_valid_identity_and_same_connection(): void
    {
        $connection = new \stdClass;
        $configuration = $this->connectionConfig('migration');
        $identity = fn () => $this->identity('migration');
        $called = false;
        $result = GuardedTestMigrationLifecycle::execute(
            'migrate', $configuration, $connection, $identity,
            fn () => $connection,
            function (string $operation, object $resolved) use ($connection, &$called): int {
                $this->assertSame('migrate', $operation);
                $this->assertSame($connection, $resolved);
                $called = true;

                return 0;
            },
        );
        $this->assertSame(0, $result);
        $this->assertTrue($called);

        $called = false;
        $this->assertThrows(fn () => GuardedTestMigrationLifecycle::execute(
            'migrate', $configuration, $connection, fn () => $this->identity('runtime'),
            fn () => $connection,
            function () use (&$called): int {
                $called = true;

                return 0;
            },
        ));
        $this->assertFalse($called);

        $this->assertThrows(fn () => GuardedTestMigrationLifecycle::execute(
            'migrate', $configuration, $connection, $identity,
            static fn () => new \stdClass,
            function () use (&$called): int {
                $called = true;

                return 0;
            },
        ));
        $this->assertFalse($called);

        try {
            GuardedTestMigrationLifecycle::execute(
                'rollback', $configuration, $connection, $identity, fn () => $connection,
                static fn () => throw new RuntimeException('secret-bearing connection failure'),
            );
            $this->fail('Migration failure should propagate.');
        } catch (RuntimeException $error) {
            $this->assertSame('Guarded test migration operation failed.', $error->getMessage());
        }
    }

    public function test_runtime_role_cannot_start_migration_lifecycle(): void
    {
        $connection = new \stdClass;
        $called = false;
        $this->assertThrows(fn () => GuardedTestMigrationLifecycle::execute(
            'rollback', $this->connectionConfig('migration'), $connection,
            fn () => $this->identity('runtime'), fn () => $connection,
            function () use (&$called): int {
                $called = true;

                return 0;
            },
        ));
        $this->assertFalse($called);
        $this->assertThrows(fn () => GuardedTestMigrationLifecycle::execute(
            'migrate:fresh', $this->connectionConfig('migration'), $connection,
            fn () => $this->identity('migration'), fn () => $connection,
            static fn () => 0,
        ));
    }

    public function test_guarded_lifecycle_maps_only_supported_operations_to_artisan_commands(): void
    {
        $connection = new \stdClass;
        foreach (['migrate' => 'migrate', 'rollback' => 'migrate:rollback'] as $operation => $expected) {
            $called = false;
            $result = GuardedTestMigrationLifecycle::execute(
                $operation, $this->connectionConfig('migration'), $connection,
                fn () => $this->identity('migration'), fn () => $connection,
                function (string $command, object $resolved) use ($expected, $connection, &$called): int {
                    $called = true;
                    $this->assertSame($expected, $command);
                    $this->assertSame($connection, $resolved);

                    return 0;
                },
            );
            $this->assertTrue($called);
            $this->assertSame(0, $result);
        }

        $called = false;
        $this->assertThrows(fn () => GuardedTestMigrationLifecycle::execute(
            'migrate:rollback', $this->connectionConfig('migration'), $connection,
            fn () => $this->identity('migration'), fn () => $connection,
            function () use (&$called): int {
                $called = true;

                return 0;
            },
        ));
        $this->assertFalse($called);
    }

    public function test_test_lifecycle_rejects_missing_runtime_marker_and_migration_traits(): void
    {
        $this->assertThrows(fn () => TestLifecycleGuard::assertAuthorized('Tests\\Feature\\UnguardedTest', [
            DatabaseTransactions::class => DatabaseTransactions::class,
        ]));
        $this->assertThrows(fn () => TestLifecycleGuard::assertAuthorized('Tests\\Feature\\UnsafeMigrationTest', [
            DatabaseMigrations::class => DatabaseMigrations::class,
            RequiresRuntimeDatabase::class => RequiresRuntimeDatabase::class,
        ]));
        $this->assertTrue(TestLifecycleGuard::assertAuthorized('Tests\\Feature\\SafeDatabaseTest', [
            RequiresRuntimeDatabase::class => RequiresRuntimeDatabase::class,
        ]));
        $this->assertFalse(TestLifecycleGuard::assertAuthorized('Tests\\Feature\\SafeUnitTest', [
            DatabaseIndependentTest::class => DatabaseIndependentTest::class,
        ]));
    }

    public function test_worker_identity_failure_is_not_accepted_as_a_successful_race(): void
    {
        $this->assertThrows(fn () => ConcurrentWorkerResult::assertExpected([0, 3], [0, 2]));
        $this->assertThrows(fn () => ConcurrentWorkerResult::assertExpected([0], [0, 2]));
        ConcurrentWorkerResult::assertExpected([2, 0], [0, 2]);
    }

    public function test_fixture_cleanup_requires_stopped_workers_and_verified_identity(): void
    {
        $events = [];
        $this->assertThrows(fn () => FixtureCleanupCoordinator::clean(
            false,
            function () use (&$events): void {
                $events[] = 'verify';
            },
            function () use (&$events): void {
                $events[] = 'delete';
            },
        ));
        $this->assertSame([], $events);

        $this->assertThrows(fn () => FixtureCleanupCoordinator::clean(
            true,
            static fn () => throw new RuntimeException('identity denied'),
            function () use (&$events): void {
                $events[] = 'delete';
            },
        ));
        $this->assertSame([], $events);

        FixtureCleanupCoordinator::clean(
            true,
            function () use (&$events): void {
                $events[] = 'verify';
            },
            function () use (&$events): void {
                $events[] = 'delete-owned';
            },
        );
        $this->assertSame(['verify', 'delete-owned'], $events);
        $this->assertThrows(fn () => FixtureCleanupCoordinator::clean(true, static fn () => null, static fn () => throw new RuntimeException('cleanup failed')));
    }

    public function test_fixture_cleanup_plan_is_scoped_and_foreign_key_ordered_for_partial_fixtures(): void
    {
        $fixture = [
            'business_id' => 41, 'business_name' => 'unique test business',
            'owner_id' => 73, 'owner_email' => 'unique@example.test',
            'product_id' => 92, 'supplier_id' => 84,
            'receipt_key' => 'receipt-key', 'sale_keys' => ['sale-key-a', 'sale-key-b'],
        ];
        $plan = ConcurrentFixtureCleanupPlan::forFixture($fixture);
        $this->assertSame(['stock_movements', 'business_memberships', 'suppliers', 'products', 'businesses', 'users'], array_column($plan, 'table'));
        $this->assertSame(['business_id' => 41], $plan[0]['equals']);
        $this->assertSame(['receipt-key', 'sale-key-a', 'sale-key-b'], $plan[0]['in']['idempotency_key']);
        $this->assertSame(['business_id' => 41, 'id' => 92], $plan[3]['equals']);

        $partial = ConcurrentFixtureCleanupPlan::forFixture([
            'owner_id' => 73, 'owner_email' => 'unique@example.test', 'business_id' => null,
        ]);
        $this->assertSame([['table' => 'users', 'equals' => ['id' => 73, 'email' => 'unique@example.test']]], $partial);
    }

    private function connectionConfig(string $operation): array
    {
        return [
            'driver' => 'pgsql', 'url' => null, 'database' => 'riceflow_test',
            'host' => '127.0.0.1', 'port' => 5432,
            'username' => $operation === 'runtime' ? 'riceflow_test_app' : 'riceflow_test_migrator',
        ];
    }

    private function assertThrows(callable $callback): void
    {
        try {
            $callback();
            $this->fail('Expected identity validation to fail.');
        } catch (RuntimeException) {
            $this->assertTrue(true);
        }
    }

    private function policy(string $operation): array
    {
        return DatabaseIdentityGuard::expected('local', $operation) + [
            'session_role' => $operation === 'runtime' ? 'riceflow_test_app' : 'riceflow_test_migrator',
            'superuser' => false, 'bypass_rls' => false, 'createdb' => false,
            'createrole' => false, 'replication' => false, 'url_override' => false,
            'connection_override' => false,
        ];
    }

    private function identity(string $operation, array $changes = []): array
    {
        return array_replace($this->policy($operation), [
            'database' => 'riceflow_test',
            'role' => $operation === 'runtime' ? 'riceflow_test_app' : 'riceflow_test_migrator',
            'host' => '127.0.0.1', 'port' => 5432, 'driver' => 'pgsql',
            'can_create_schema' => $operation === 'migration',
            'session_role' => $operation === 'runtime' ? 'riceflow_test_app' : 'riceflow_test_migrator',
            'superuser' => false, 'bypass_rls' => false, 'createdb' => false,
            'createrole' => false, 'replication' => false, 'url_override' => false, 'connection_override' => false,
        ], $changes);
    }
}
