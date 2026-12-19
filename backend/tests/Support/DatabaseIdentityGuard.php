<?php

namespace Tests\Support;

use RuntimeException;

/**
 * Fail-closed policy for explicitly authorized test database identities.
 * Expected profiles are source-controlled policy, never inferred from the
 * effective connection configuration under inspection.
 */
final class DatabaseIdentityGuard
{
    private const PROFILES = [
        'local' => [
            'runtime' => [
                'driver' => 'pgsql', 'database' => 'riceflow_test', 'role' => 'riceflow_test_app',
                'host' => '127.0.0.1', 'port' => 5432, 'can_create_schema' => false,
            ],
            'migration' => [
                'driver' => 'pgsql', 'database' => 'riceflow_test', 'role' => 'riceflow_test_migrator',
                'host' => '127.0.0.1', 'port' => 5432, 'can_create_schema' => true,
            ],
        ],
    ];

    public static function expected(string $profile, string $operation): array
    {
        if (! isset(self::PROFILES[$profile][$operation])) {
            throw new RuntimeException('Database identity policy is not authorized.');
        }

        return self::PROFILES[$profile][$operation];
    }

    /** @param array<string, mixed> $expected @param array<string, mixed> $actual */
    public static function assertAuthorized(string $operation, array $expected, array $actual): void
    {
        if (! in_array($operation, ['runtime', 'migration'], true)) {
            throw new RuntimeException('Database operation context is not authorized.');
        }

        $required = ['driver', 'database', 'role', 'session_role', 'host', 'port', 'superuser', 'bypass_rls', 'createdb', 'createrole', 'replication', 'can_create_schema', 'url_override', 'connection_override'];
        foreach ($required as $key) {
            if (! array_key_exists($key, $expected) && ! in_array($key, ['session_role', 'superuser', 'bypass_rls', 'createdb', 'createrole', 'replication', 'url_override', 'connection_override'], true)) {
                throw new RuntimeException('Expected database identity is incomplete.');
            }
            if (! array_key_exists($key, $actual) || $actual[$key] === null) {
                throw new RuntimeException('Actual database identity is incomplete.');
            }
        }

        foreach (['driver', 'database', 'role', 'host', 'port', 'can_create_schema'] as $key) {
            if (! array_key_exists($key, $expected) || $actual[$key] !== $expected[$key]) {
                throw new RuntimeException('Database identity does not match authorized policy.');
            }
        }

        if ($actual['session_role'] !== $actual['role'] || $actual['superuser'] !== false || $actual['bypass_rls'] !== false || $actual['createdb'] !== false || $actual['createrole'] !== false || $actual['replication'] !== false || $actual['url_override'] !== false || $actual['connection_override'] !== false) {
            throw new RuntimeException('Database identity violates authorized role restrictions.');
        }

        if ($operation === 'runtime' && $actual['can_create_schema'] !== false) {
            throw new RuntimeException('Runtime database role has prohibited schema privileges.');
        }
    }
}
