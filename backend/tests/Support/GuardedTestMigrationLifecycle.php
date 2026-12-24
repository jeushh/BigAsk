<?php

namespace Tests\Support;

use RuntimeException;

/** Narrow entry boundary for future local test-schema migrate/rollback checks. */
final class GuardedTestMigrationLifecycle
{
    private const CONNECTION = 'riceflow_test_migrator';

    /**
     * @param  array<string, mixed>  $configuration
     * @param  callable(string): object  $resolveConnection
     * @param  callable(string, object, string): int  $invokeMigration
     */
    public static function execute(
        string $operation,
        array $configuration,
        object $validatedConnection,
        callable $retrieveIdentity,
        callable $resolveConnection,
        callable $invokeMigration,
    ): int {
        [$command, $migrationPath] = match ($operation) {
            'migrate-base' => ['migrate', 'database/migrations'],
            'migrate-rls' => ['migrate', 'database/migrations/tenant_rls'],
            'rollback-base' => ['migrate:rollback', 'database/migrations'],
            'rollback-rls' => ['migrate:rollback', 'database/migrations/tenant_rls'],
            default => throw new RuntimeException('Migration lifecycle operation is not authorized.'),
        };

        try {
            DatabaseIdentityVerifier::verify(
                self::CONNECTION, 'local', 'migration', $configuration,
                $validatedConnection, $retrieveIdentity,
            );
        } catch (\Throwable $error) {
            throw new GuardedMigrationFailure('database_identity', $error);
        }

        try {
            $current = $resolveConnection(self::CONNECTION);
            if ($current !== $validatedConnection) {
                throw new RuntimeException('Migration connection changed after identity verification.');
            }
        } catch (\Throwable $error) {
            throw new GuardedMigrationFailure('connection_continuity', $error);
        }

        try {
            return $invokeMigration($command, $validatedConnection, $migrationPath);
        } catch (\Throwable $error) {
            $phase = str_contains($operation, '-rls') ? 'tenant_rls_migration' : 'foundation_migration';
            throw new GuardedMigrationFailure($phase, $error);
        }
    }

    /** Fail closed on migrations that may select another named connection. */
    public static function assertSupportedMigrationFiles(string $directory): void
    {
        $files = glob(rtrim($directory, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.'*.php');
        if ($files === false) {
            throw new RuntimeException('Migration files could not be inspected.');
        }

        foreach ($files as $file) {
            $source = file_get_contents($file);
            if ($source === false
                || preg_match('/(?:public|protected)\s+\$connection\b|(?:DB|Schema)::connection\s*\(/', $source) === 1) {
                throw new RuntimeException('Migration selects an unsupported database connection.');
            }
        }
    }
}
