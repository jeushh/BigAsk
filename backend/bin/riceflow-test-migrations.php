<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Tests\Support\DatabaseIdentityVerifier;
use Tests\Support\GuardedTestMigrationLifecycle;

require dirname(__DIR__).'/vendor/autoload.php';

$operation = $argv[1] ?? '';
if ($argc !== 2 || ! in_array($operation, ['migrate', 'rollback'], true)) {
    fwrite(STDERR, "Usage: php bin/riceflow-test-migrations.php <migrate|rollback>\n");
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
    fwrite(STDERR, "Authorized test migration identity is incomplete or unsupported.\n");
    exit(2);
}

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

try {
    GuardedTestMigrationLifecycle::assertSupportedMigrationFiles(dirname(__DIR__).'/database/migrations');
    $connection = DB::connection($name);
    $code = GuardedTestMigrationLifecycle::execute(
        $operation,
        Config::get('database.connections.'.$name, []),
        $connection,
        DatabaseIdentityVerifier::retrievePostgresIdentity(...),
        static fn (string $connectionName): object => DB::connection($connectionName),
        static fn (string $command, object $validatedConnection): int => Artisan::call($command, [
            '--database' => $name,
            '--no-interaction' => true,
        ]),
    );
    fwrite(STDOUT, "Guarded test migration operation completed with exit code {$code}.\n");
    exit($code);
} catch (Throwable) {
    fwrite(STDERR, "Guarded test migration operation was rejected or failed.\n");
    exit(1);
}
