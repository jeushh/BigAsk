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
use Tests\Support\GuardedMigrationFailure;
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

    public function test_auth_connection_guard_accepts_only_the_local_restricted_auth_identity(): void
    {
        $configuration = [
            'driver' => 'pgsql', 'url' => null, 'database' => 'riceflow_test',
            'host' => '127.0.0.1', 'port' => 5432, 'username' => 'riceflow_test_auth',
        ];
        DatabaseIdentityVerifier::assertAuthConnectionConfiguration('riceflow_auth', $configuration);

        foreach ([
            ['riceflow_auth', array_replace($configuration, ['database' => 'production'])],
            ['riceflow_auth', array_replace($configuration, ['host' => 'db.example.test'])],
            ['riceflow_auth', array_replace($configuration, ['username' => 'riceflow_test_app'])],
            ['riceflow_auth', array_replace($configuration, ['url' => 'pgsql://other'])],
            ['pgsql', $configuration],
        ] as [$connection, $invalid]) {
            $this->assertThrows(fn () => DatabaseIdentityVerifier::assertAuthConnectionConfiguration($connection, $invalid));
        }
    }

    public function test_rls_migration_uses_fixed_environment_profiles_and_no_shared_owner_name(): void
    {
        $source = file_get_contents(dirname(__DIR__, 2).'/database/migrations/tenant_rls/2026_12_22_000001_enable_trusted_tenant_rls.php');
        $this->assertIsString($source);
        $profileStart = strpos($source, '$profiles = [');
        $profileEnd = $profileStart === false ? false : strpos($source, "\n        ];", $profileStart);
        $this->assertNotFalse($profileStart);
        $this->assertNotFalse($profileEnd);
        $profileSource = substr($source, $profileStart, $profileEnd - $profileStart);
        preg_match_all("/'([^']+)' => \[/", $profileSource, $matches);
        $this->assertSame(['riceflow_dev', 'riceflow_test'], $matches[1]);

        $expectedRoles = [
            'riceflow_dev' => ['riceflow_dev_migrator', 'riceflow_dev_app', 'riceflow_dev_auth', 'riceflow_dev_rls_owner'],
            'riceflow_test' => ['riceflow_test_migrator', 'riceflow_test_app', 'riceflow_test_auth', 'riceflow_test_rls_owner'],
        ];
        foreach ($expectedRoles as $database => $roles) {
            foreach (['migrator', 'app', 'auth', 'owner'] as $index => $roleType) {
                $this->assertStringContainsString("'{$roleType}' => '{$roles[$index]}'", $profileSource);
            }
        }

        $sqlSource = substr($source, 0, $profileStart);
        foreach (['riceflow_rls_owner', 'riceflow_dev_migrator', 'riceflow_test_migrator', 'riceflow_dev_app', 'riceflow_test_app'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $sqlSource);
        }
    }

    public function test_user_permissions_are_prepared_before_strict_auth_assertion(): void
    {
        $source = file_get_contents(dirname(__DIR__, 2).'/database/migrations/tenant_rls/2026_12_22_000001_enable_trusted_tenant_rls.php');
        $this->assertIsString($source);
        $graph = strpos($source, '-- RF_RLS_STEP:precondition_role_graph');
        $prepare = strpos($source, '-- RF_RLS_STEP:prepare_user_access');
        $check = strpos($source, '-- RF_RLS_STEP:precondition_user_access');
        $this->assertNotFalse($graph);
        $this->assertNotFalse($prepare);
        $this->assertNotFalse($check);
        $this->assertGreaterThan($graph, $prepare);
        $this->assertGreaterThan($prepare, $check);
        $sql = substr($source, $prepare, $check - $prepare);
        $this->assertStringContainsString('REVOKE ALL PRIVILEGES ON TABLE public.users FROM __APP_ROLE__, __AUTH_ROLE__', $sql);
        $this->assertStringContainsString('REVOKE ALL PRIVILEGES (%s)', $sql);
        $this->assertStringContainsString('quote_ident(attname)', $sql);
        $this->assertStringContainsString('GRANT UPDATE (password, remember_token, updated_at) ON TABLE public.users TO __AUTH_ROLE__', $sql);
        $this->assertStringNotContainsString('TO __APP_ROLE__', $sql);
        $this->assertStringNotContainsString('CASCADE', $sql);
        $this->assertStringContainsString('Unexpected users table owner', $sql);
    }

    public function test_rls_migration_keeps_crypto_search_paths_qualified_and_temp_last(): void
    {
        $source = file_get_contents(dirname(__DIR__, 2).'/database/migrations/tenant_rls/2026_12_22_000001_enable_trusted_tenant_rls.php');
        $this->assertIsString($source);
        preg_match_all('/SET search_path = ([^\r\n]+)/', $source, $paths);
        $this->assertNotEmpty($paths[1]);
        foreach ($paths[1] as $path) {
            $this->assertSame('pg_catalog, riceflow_private, riceflow_crypto, pg_temp', trim($path));
        }
        $this->assertStringContainsString("riceflow_crypto.hmac(convert_to(pieces[1], 'UTF8'), verification_key, 'sha256')", $source);
        $this->assertStringNotContainsString('SELECT hmac(', $source);
    }

    public function test_restricted_migrator_checks_the_extension_function_by_oid_without_crypto_access(): void
    {
        $base = dirname(__DIR__, 2);
        foreach ([
            $base.'/database/migrations/tenant_rls/2026_12_22_000001_enable_trusted_tenant_rls.php',
            $base.'/bin/grant-ci-test-permissions.sh',
        ] as $file) {
            $source = file_get_contents($file);
            $this->assertIsString($source);
            $this->assertStringContainsString('SELECT p.oid INTO STRICT hmac_oid', $source);
            $this->assertStringContainsString("d.refclassid = 'pg_catalog.pg_extension'::pg_catalog.regclass", $source);
            $this->assertStringContainsString("d.refobjid = e.oid AND d.refobjsubid = 0 AND d.deptype = 'e'", $source);
            $this->assertStringContainsString("d.classid = 'pg_catalog.pg_proc'::pg_catalog.regclass", $source);
            $this->assertStringContainsString('p.oid = d.objid AND p.pronamespace = n.oid', $source);
            $this->assertStringContainsString("e.extname = 'pgcrypto' AND n.nspname = 'riceflow_crypto'", $source);
            $this->assertStringContainsString("p.proname = 'hmac' AND p.prokind = 'f' AND NOT p.proretset", $source);
            $this->assertStringContainsString('p.pronargs = 3 AND p.provariadic = 0', $source);
            foreach (['bytea', 'bytea', 'text'] as $index => $type) {
                $this->assertStringContainsString("p.proargtypes[{$index}] = 'pg_catalog.{$type}'::pg_catalog.regtype", $source);
            }
            $this->assertStringContainsString("p.prorettype = 'pg_catalog.bytea'::pg_catalog.regtype", $source);
            $this->assertStringContainsString("::pg_catalog.regrole::oid, hmac_oid, 'EXECUTE') IS NOT TRUE", $source);
            $this->assertStringNotContainsString("'riceflow_crypto.hmac(", $source);
            $this->assertDoesNotMatchRegularExpression('/GRANT[^;]+ON SCHEMA riceflow_crypto/i', $source);
        }
    }

    public function test_public_create_checks_only_exempt_the_actual_builtin_schema_owner(): void
    {
        $source = file_get_contents(dirname(__DIR__, 2).'/database/migrations/tenant_rls/2026_12_22_000001_enable_trusted_tenant_rls.php');
        $this->assertIsString($source);
        $this->assertStringContainsString('datdba FROM pg_database WHERE datname = current_database()) <> migrator_oid', $source);
        $this->assertSame(2, substr_count($source, "AND NOT (acl.grantee = n.nspowner AND n.nspowner = 'pg_database_owner'::pg_catalog.regrole)"));
        $this->assertSame(2, substr_count($source, "acl.grantee = 0 AND acl.privilege_type = 'CREATE'"));
        $this->assertSame(2, substr_count($source, 'aclexplode(a.attacl)'));
    }

    public function test_private_lookup_is_granted_by_the_new_owner_after_the_object_transfers(): void
    {
        $source = file_get_contents(dirname(__DIR__, 2).'/database/migrations/tenant_rls/2026_12_22_000001_enable_trusted_tenant_rls.php');
        $this->assertIsString($source);
        $position = 0;
        foreach ([
            'ALTER TABLE riceflow_private.tenant_context_keys OWNER TO __RLS_OWNER__;',
            'ALTER FUNCTION riceflow_private.context_allows(bigint,text) OWNER TO __RLS_OWNER__;',
            'ALTER SCHEMA riceflow_private OWNER TO __RLS_OWNER__;',
            'SET ROLE __RLS_OWNER__;',
            'GRANT USAGE ON SCHEMA riceflow_private TO __MIGRATOR__;',
            'RESET ROLE;',
            '-- RF_RLS_STEP:businesses_rls_setup',
        ] as $marker) {
            $next = strpos($source, $marker);
            $this->assertNotFalse($next);
            $this->assertGreaterThan($position, $next);
            $position = $next;
        }
        $this->assertSame(1, substr_count($source, 'GRANT USAGE ON SCHEMA riceflow_private TO __MIGRATOR__;'));
    }

    public function test_rls_migration_limits_temporary_create_and_checks_role_graph_recursively(): void
    {
        $source = file_get_contents(dirname(__DIR__, 2).'/database/migrations/tenant_rls/2026_12_22_000001_enable_trusted_tenant_rls.php');
        $this->assertIsString($source);
        $this->assertGreaterThanOrEqual(4, substr_count($source, 'NOT rolreplication'));
        $this->assertStringContainsString('GRANT CREATE ON DATABASE __DATABASE__ TO __RLS_OWNER__;', $source);
        $this->assertStringContainsString('GRANT CREATE ON SCHEMA public TO __RLS_OWNER__;', $source);
        $this->assertStringContainsString('REVOKE CREATE ON DATABASE __DATABASE__ FROM __RLS_OWNER__;', $source);
        $this->assertStringContainsString('REVOKE CREATE ON SCHEMA public FROM __RLS_OWNER__;', $source);
        $this->assertGreaterThanOrEqual(2, substr_count($source, 'WITH RECURSIVE role_path'));
        $this->assertStringContainsString('JOIN pg_auth_members m ON m.member = p.role_oid', $source);
        $this->assertStringContainsString('NOT rolinherit', $source);
        $this->assertStringContainsString('NOT inherit_option AND NOT admin_option', $source);
        $this->assertStringContainsString('member = migrator_oid AND roleid = owner_oid AND set_option AND NOT inherit_option AND NOT admin_option', $source);
        $this->assertStringContainsString('EXISTS (SELECT 1 FROM pg_auth_members WHERE member = owner_oid)', $source);
        $this->assertStringNotContainsString('member = owner_oid AND roleid = migrator_oid', $source);
        $this->assertStringContainsString("member = '__MIGRATOR__'::regrole AND roleid = '__RLS_OWNER__'::regrole AND set_option AND NOT inherit_option AND NOT admin_option", $source);
        $this->assertStringContainsString("EXISTS (SELECT 1 FROM pg_auth_members WHERE member = '__RLS_OWNER__'::regrole)", $source);
    }

    public function test_rls_migration_rejects_preexisting_verifier_create_and_orders_temporary_privileges(): void
    {
        $source = file_get_contents(dirname(__DIR__, 2).'/database/migrations/tenant_rls/2026_12_22_000001_enable_trusted_tenant_rls.php');
        $this->assertIsString($source);

        $preconditions = strpos($source, '-- RF_RLS_STEP:migration_preconditions');
        $preexistingDatabaseCreateCheck = strpos($source, "has_database_privilege('__RLS_OWNER__', current_database(), 'CREATE')", $preconditions ?: 0);
        $preexistingPublicCreateCheck = strpos($source, "has_schema_privilege('__RLS_OWNER__', 'public', 'CREATE')", $preconditions ?: 0);
        $temporaryGrantStep = strpos($source, '-- RF_RLS_STEP:verifier_temp_grants');
        $databaseGrant = strpos($source, 'GRANT CREATE ON DATABASE __DATABASE__ TO __RLS_OWNER__;');
        $publicGrant = strpos($source, 'GRANT CREATE ON SCHEMA public TO __RLS_OWNER__;');
        $ownershipTransfer = strpos($source, '-- RF_RLS_STEP:verifier_ownership_transfer');
        $roleSwitch = strpos($source, '-- RF_RLS_STEP:verifier_role_switch');
        $setOwnerRole = strpos($source, 'SET ROLE __RLS_OWNER__;', $roleSwitch ?: 0);
        $runtimeGrants = strpos($source, '-- RF_RLS_STEP:verifier_runtime_grants');
        $resetMigratorRole = strpos($source, 'RESET ROLE;', $setOwnerRole ?: 0);
        $cleanup = strpos($source, '-- RF_RLS_STEP:verifier_privilege_cleanup');
        $databaseRevoke = strpos($source, 'REVOKE CREATE ON DATABASE __DATABASE__ FROM __RLS_OWNER__;');
        $publicRevoke = strpos($source, 'REVOKE CREATE ON SCHEMA public FROM __RLS_OWNER__;');
        $businessRls = strpos($source, '-- RF_RLS_STEP:businesses_rls_setup');

        foreach ([
            $preconditions, $preexistingDatabaseCreateCheck, $preexistingPublicCreateCheck,
            $temporaryGrantStep, $databaseGrant, $publicGrant, $ownershipTransfer,
            $roleSwitch, $setOwnerRole, $runtimeGrants, $resetMigratorRole,
            $cleanup, $databaseRevoke, $publicRevoke, $businessRls,
        ] as $position) {
            $this->assertNotFalse($position);
        }

        $this->assertLessThan($databaseGrant, $preexistingDatabaseCreateCheck, 'Pre-existing verifier database CREATE must be rejected before a temporary grant.');
        $this->assertLessThan($publicGrant, $preexistingPublicCreateCheck, 'Pre-existing verifier public-schema CREATE must be rejected before a temporary grant.');
        $this->assertLessThan($databaseGrant, $temporaryGrantStep);
        $this->assertLessThan($publicGrant, $databaseGrant);
        $this->assertLessThan($ownershipTransfer, $publicGrant);
        $this->assertLessThan($setOwnerRole, $roleSwitch);
        $this->assertLessThan($runtimeGrants, $setOwnerRole);
        $this->assertLessThan($resetMigratorRole, $runtimeGrants);
        $this->assertLessThan($resetMigratorRole, $cleanup);
        $this->assertLessThan($databaseRevoke, $cleanup);
        $this->assertLessThan($databaseRevoke, $publicRevoke);
        $this->assertLessThan($businessRls, $publicRevoke);
        $this->assertStringNotContainsString('ALTER TABLE public.businesses OWNER TO __RLS_OWNER__', $source);
        $this->assertStringNotContainsString('ALTER TABLE public.personal_access_tokens OWNER TO __RLS_OWNER__', $source);
    }

    public function test_rls_migration_rejects_partial_preexisting_schema_and_policy_state(): void
    {
        $source = file_get_contents(dirname(__DIR__, 2).'/database/migrations/tenant_rls/2026_12_22_000001_enable_trusted_tenant_rls.php');
        $this->assertIsString($source);
        $this->assertStringContainsString("to_regnamespace('riceflow_private') IS NOT NULL", $source);
        $this->assertStringContainsString("to_regclass('public.business_memberships_authorization_idx') IS NOT NULL", $source);
        $this->assertStringContainsString("to_regclass('public.business_memberships_business_authorization_idx') IS NOT NULL", $source);
        $this->assertStringContainsString("to_regclass('riceflow_private.tenant_context_keys') IS NOT NULL", $source);
        $this->assertStringContainsString("n.nspname = 'riceflow_private'", $source);
        $this->assertStringContainsString('FROM pg_policy p', $source);
        $this->assertStringContainsString('(c.relrowsecurity OR c.relforcerowsecurity)', $source);
        $this->assertStringContainsString("RAISE EXCEPTION 'Partial or pre-existing tenant RLS state is not supported'", $source);
    }

    public function test_rls_migration_keeps_personal_tokens_migrator_owned_with_verifier_select_policy(): void
    {
        $source = file_get_contents(dirname(__DIR__, 2).'/database/migrations/tenant_rls/2026_12_22_000001_enable_trusted_tenant_rls.php');
        $this->assertIsString($source);
        $this->assertStringContainsString('ALTER TABLE public.personal_access_tokens ENABLE ROW LEVEL SECURITY;', $source);
        $this->assertStringNotContainsString('ALTER TABLE public.personal_access_tokens FORCE ROW LEVEL SECURITY;', $source);
        $this->assertStringContainsString("AND c.relrowsecurity AND NOT c.relforcerowsecurity AND c.relowner = '__MIGRATOR__'::regrole", $source);
        $this->assertStringContainsString('CREATE POLICY personal_tokens_select_verifier ON public.personal_access_tokens FOR SELECT TO __RLS_OWNER__ USING (true);', $source);
        $this->assertStringNotContainsString('ALTER TABLE public.personal_access_tokens OWNER TO __RLS_OWNER__', $source);
        $this->assertStringNotContainsString('ALTER TABLE public.personal_access_tokens OWNER TO __MIGRATOR__', $source);
    }

    public function test_migration_lifecycle_invokes_only_after_valid_identity_and_same_connection(): void
    {
        $connection = new \stdClass;
        $configuration = $this->connectionConfig('migration');
        $identity = fn () => $this->identity('migration');
        $called = false;
        $result = GuardedTestMigrationLifecycle::execute(
            'migrate-base', $configuration, $connection, $identity,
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
            'migrate-base', $configuration, $connection, fn () => $this->identity('runtime'),
            fn () => $connection,
            function () use (&$called): int {
                $called = true;

                return 0;
            },
        ));
        $this->assertFalse($called);

        $this->assertThrows(fn () => GuardedTestMigrationLifecycle::execute(
            'migrate-base', $configuration, $connection, $identity,
            static fn () => new \stdClass,
            function () use (&$called): int {
                $called = true;

                return 0;
            },
        ));
        $this->assertFalse($called);

        try {
            GuardedTestMigrationLifecycle::execute(
                'rollback-base', $configuration, $connection, $identity, fn () => $connection,
                static fn () => throw new RuntimeException('secret-bearing connection failure'),
            );
            $this->fail('Migration failure should propagate.');
        } catch (GuardedMigrationFailure $error) {
            $this->assertSame('Guarded test migration operation failed.', $error->getMessage());
            $this->assertSame('foundation_migration', $error->phase);
            $this->assertInstanceOf(RuntimeException::class, $error->getPrevious());
            $this->assertSame('secret-bearing connection failure', $error->getPrevious()?->getMessage());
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
        $paths = [
            'migrate-base' => 'database/migrations',
            'migrate-rls' => 'database/migrations/tenant_rls',
            'rollback-base' => 'database/migrations',
            'rollback-rls' => 'database/migrations/tenant_rls',
        ];
        foreach (['migrate-base' => 'migrate', 'migrate-rls' => 'migrate', 'rollback-base' => 'migrate:rollback', 'rollback-rls' => 'migrate:rollback'] as $operation => $expected) {
            $called = false;
            $result = GuardedTestMigrationLifecycle::execute(
                $operation, $this->connectionConfig('migration'), $connection,
                fn () => $this->identity('migration'), fn () => $connection,
                function (string $command, object $resolved, string $path) use ($expected, $paths, $operation, $connection, &$called): int {
                    $called = true;
                    $this->assertSame($expected, $command);
                    $this->assertSame($connection, $resolved);
                    $this->assertSame($paths[$operation], $path);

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

    public function test_guarded_lifecycle_preserves_nonzero_artisan_exit_status(): void
    {
        $connection = new \stdClass;
        $status = GuardedTestMigrationLifecycle::execute(
            'migrate-rls', $this->connectionConfig('migration'), $connection,
            fn () => $this->identity('migration'), fn () => $connection,
            static fn (): int => 17,
        );

        $this->assertSame(17, $status);
    }

    public function test_migration_scanner_checks_the_selected_directory_and_rejects_connection_overrides(): void
    {
        $root = sys_get_temp_dir().'/riceflow-migration-scan-'.bin2hex(random_bytes(8));
        $base = $root.'/database/migrations';
        $tenant = $base.'/tenant_rls';
        $this->assertTrue(mkdir($tenant, 0700, true));

        try {
            $baseMigration = $base.'/2026_12_21_000001_add_foundation.php';
            $rlsMigration = $tenant.'/2026_12_22_000001_enable_rls.php';
            $this->assertNotFalse(file_put_contents($baseMigration, "<?php\nreturn new class extends Migration { public function up(): void {} };\n"));
            $this->assertNotFalse(file_put_contents($rlsMigration, "<?php\nreturn new class extends Migration { public function up(): void { DB::connection('other'); } };\n"));

            GuardedTestMigrationLifecycle::assertSupportedMigrationFiles($base);
            $this->assertThrows(fn () => GuardedTestMigrationLifecycle::assertSupportedMigrationFiles($tenant));

            $this->assertNotFalse(file_put_contents($rlsMigration, "<?php\nreturn new class extends Migration { protected \$connection = 'other'; };\n"));
            $this->assertThrows(fn () => GuardedTestMigrationLifecycle::assertSupportedMigrationFiles($tenant));
        } finally {
            @unlink($baseMigration ?? '');
            @unlink($rlsMigration ?? '');
            @rmdir($tenant);
            @rmdir($base);
            @rmdir($root.'/database');
            @rmdir($root);
        }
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
