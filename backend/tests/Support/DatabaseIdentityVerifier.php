<?php

namespace Tests\Support;

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class DatabaseIdentityVerifier
{
    public static function verifyRuntimeConnection(): void
    {
        self::assertRuntimeDefaultConnection((string) Config::get('database.default', ''));
        $named = DB::connection('pgsql');
        if (DB::connection() !== $named) {
            throw new RuntimeException('Test database default connection is not authorized.');
        }

        self::verify(
            'pgsql', 'local', 'runtime',
            Config::get('database.connections.pgsql', []),
            $named,
            self::retrievePostgresIdentity(...),
        );
    }

    public static function verifyAuthConnection(): void
    {
        $configuration = Config::get('database.connections.riceflow_auth', []);
        self::assertAuthConnectionConfiguration('riceflow_auth', $configuration);
        $connection = DB::connection('riceflow_auth');
        $identity = self::retrievePostgresIdentity($connection);
        if ($identity['database'] !== 'riceflow_test' || $identity['role'] !== 'riceflow_test_auth'
            || $identity['session_role'] !== 'riceflow_test_auth' || $identity['host'] !== '127.0.0.1'
            || $identity['port'] !== 5432 || $identity['superuser'] !== false || $identity['bypass_rls'] !== false
            || $identity['createdb'] !== false || $identity['createrole'] !== false || $identity['replication'] !== false
            || $identity['can_create_schema'] !== false) {
            throw new RuntimeException('Authentication database identity is not authorized.');
        }
    }

    /** @param array<string, mixed> $configuration */
    public static function assertAuthConnectionConfiguration(string $connectionName, array $configuration): void
    {
        if ($connectionName !== 'riceflow_auth' || ($configuration['driver'] ?? null) !== 'pgsql'
            || ($configuration['database'] ?? null) !== 'riceflow_test' || ($configuration['host'] ?? null) !== '127.0.0.1'
            || ($configuration['port'] ?? null) != 5432 || ($configuration['username'] ?? null) !== 'riceflow_test_auth'
            || (($configuration['url'] ?? null) !== null && ($configuration['url'] ?? '') !== '')) {
            throw new RuntimeException('Authentication database configuration is not authorized.');
        }
    }

    public static function assertRuntimeDefaultConnection(string $name): void
    {
        if ($name !== 'pgsql') {
            throw new RuntimeException('Test database default connection is not authorized.');
        }
    }

    /**
     * Validate the supplied connection itself. Lifecycle callers must pass the
     * same connection instance that their protected operation will resolve.
     *
     * @param  array<string, mixed>  $configuration
     * @param  callable(object): array<string, mixed>  $retrieveIdentity
     */
    public static function verify(
        string $connectionName,
        string $profile,
        string $operation,
        array $configuration,
        object $connection,
        callable $retrieveIdentity,
    ): void {
        try {
            $expected = DatabaseIdentityGuard::expected($profile, $operation);
            if ($connectionName !== ($operation === 'runtime' ? 'pgsql' : 'riceflow_test_migrator')) {
                throw new RuntimeException('Database connection is not authorized.');
            }
            if (($configuration['driver'] ?? null) !== 'pgsql'
                || (($configuration['url'] ?? null) !== null && ($configuration['url'] ?? '') !== '')
                || (($configuration['database'] ?? null) != $expected['database'])
                || (($configuration['host'] ?? null) != $expected['host'])
                || (($configuration['port'] ?? null) != $expected['port'])
                || (($configuration['username'] ?? null) !== $expected['role'])) {
                throw new RuntimeException('Configured database identity is not authorized.');
            }

            $identity = $retrieveIdentity($connection);
            $identity['driver'] = 'pgsql';
            $identity['url_override'] = false;
            $identity['connection_override'] = false;
            DatabaseIdentityGuard::assertAuthorized($operation, $expected + [
                'session_role' => $expected['role'], 'superuser' => false, 'bypass_rls' => false,
                'createdb' => false, 'createrole' => false, 'replication' => false,
            ], $identity);
        } catch (RuntimeException $error) {
            throw $error;
        } catch (\Throwable) {
            throw new RuntimeException('Database identity verification failed.');
        }
    }

    /** @return array<string, mixed> */
    public static function retrievePostgresIdentity(object $connection): array
    {
        $actual = $connection->selectOne(<<<'SQL'
            SELECT current_database() AS database,
                   current_user AS role,
                   session_user AS session_role,
                   host(inet_server_addr()) AS host,
                   inet_server_port() AS port,
                   r.rolsuper AS superuser,
                   r.rolbypassrls AS bypass_rls,
                   r.rolcreatedb AS createdb,
                   r.rolcreaterole AS createrole,
                   r.rolreplication AS replication,
                   has_schema_privilege(current_user, 'public', 'CREATE') AS can_create_schema
            FROM pg_roles r
            WHERE r.rolname = current_user
            SQL);
        if ($actual === null) {
            throw new RuntimeException('Database identity could not be established.');
        }

        return [
            'database' => $actual->database,
            'role' => $actual->role,
            'session_role' => $actual->session_role,
            'host' => $actual->host,
            'port' => $actual->port === null ? null : (int) $actual->port,
            'superuser' => filter_var($actual->superuser, FILTER_VALIDATE_BOOL),
            'bypass_rls' => filter_var($actual->bypass_rls, FILTER_VALIDATE_BOOL),
            'createdb' => filter_var($actual->createdb, FILTER_VALIDATE_BOOL),
            'createrole' => filter_var($actual->createrole, FILTER_VALIDATE_BOOL),
            'replication' => filter_var($actual->replication, FILTER_VALIDATE_BOOL),
            'can_create_schema' => filter_var($actual->can_create_schema, FILTER_VALIDATE_BOOL),
        ];
    }
}
