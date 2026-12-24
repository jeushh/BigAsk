<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\Support\DatabaseIdentityVerifier;
use Tests\Support\GuardedMigrationDiagnostic;
use Tests\Support\GuardedMigrationFailure;
use Tests\Support\GuardedTestMigrationLifecycle;

require dirname(__DIR__).'/vendor/autoload.php';

$operation = $argv[1] ?? '';
if ($argc !== 2 || ! in_array($operation, ['migrate-base', 'migrate-rls', 'rollback-base', 'rollback-rls'], true)) {
    fwrite(STDERR, GuardedMigrationDiagnostic::format(GuardedMigrationDiagnostic::classify('unsupported_operation', 2))."\n");
    exit(2);
}

$value = static fn (string $name): string => (string) (getenv($name) ?: '');
$host = $value('RICEFLOW_TEST_MIGRATION_HOST');
$port = $value('RICEFLOW_TEST_MIGRATION_PORT');
$database = $value('RICEFLOW_TEST_MIGRATION_DATABASE');
$username = $value('RICEFLOW_TEST_MIGRATION_USERNAME');
$password = getenv('RICEFLOW_TEST_MIGRATION_PASSWORD');
$url = $value('RICEFLOW_TEST_MIGRATION_URL');

if ($host !== '127.0.0.1' || $port !== '5432' || $database !== 'riceflow_test'
    || $username !== 'riceflow_test_migrator' || ! is_string($password) || $password === '' || $url !== '') {
    $phase = $host === '' || $port === '' || $database === '' || $username === '' || ! is_string($password) || $password === ''
        ? 'configuration' : 'environment';
    fwrite(STDERR, GuardedMigrationDiagnostic::format(GuardedMigrationDiagnostic::classify($phase, 2))."\n");
    exit(2);
}

$phase = 'bootstrap';
$commandOutput = '';
try {
    $app = require dirname(__DIR__).'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    Config::set('app.env', 'testing');

    $name = 'riceflow_test_migrator';
    Config::set('database.connections.'.$name, [
        'driver' => 'pgsql', 'url' => null, 'host' => $host, 'port' => $port,
        'database' => $database, 'username' => $username, 'password' => $password,
        'charset' => 'utf8', 'prefix' => '', 'prefix_indexes' => true,
        'search_path' => 'public', 'sslmode' => 'prefer',
    ]);
    DB::purge($name);

    $phase = 'source_validation';
    $migrationDirectory = in_array($operation, ['migrate-rls', 'rollback-rls'], true)
        ? dirname(__DIR__).'/database/migrations/tenant_rls'
        : dirname(__DIR__).'/database/migrations';
    GuardedTestMigrationLifecycle::assertSupportedMigrationFiles($migrationDirectory);
    $connection = DB::connection($name);
    $phase = 'migration_command';
    $code = GuardedTestMigrationLifecycle::execute(
        $operation,
        Config::get('database.connections.'.$name, []),
        $connection,
        DatabaseIdentityVerifier::retrievePostgresIdentity(...),
        static fn (string $connectionName): object => DB::connection($connectionName),
        static function (string $command, object $validatedConnection, string $path) use ($name, &$commandOutput): int {
            $output = new BufferedOutput;
            try {
                return Artisan::call($command, [
                    '--database' => $name,
                    '--path' => $path,
                    '--realpath' => true,
                    '--no-interaction' => true,
                ], $output);
            } finally {
                $commandOutput = $output->fetch();
            }
        },
    );
    if ($code !== 0) {
        $phase = $operation === 'migrate-rls' || $operation === 'rollback-rls' ? 'tenant_rls_migration' : 'foundation_migration';
        fwrite(STDERR, GuardedMigrationDiagnostic::format(GuardedMigrationDiagnostic::classify($phase, $code, null, $commandOutput))."\n");
        exit($code > 0 && $code < 126 ? $code : 1);
    }
    fwrite(STDOUT, "Guarded test migration operation completed.\n");
    exit($code);
} catch (Throwable $error) {
    $failurePhase = $error instanceof GuardedMigrationFailure ? $error->phase : $phase;
    fwrite(STDERR, GuardedMigrationDiagnostic::format(GuardedMigrationDiagnostic::classify($failurePhase, 1, $error, $commandOutput))."\n");
    exit(1);
}
