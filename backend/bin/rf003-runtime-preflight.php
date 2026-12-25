<?php

use App\Models\User;
use App\Services\TenantContext;
use Dotenv\Exception\InvalidFileException;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Bootstrap\LoadEnvironmentVariables;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Tests\Support\DatabaseIdentityVerifier;

ini_set('display_errors', '0');
ini_set('log_errors', '0');

$bufferLevel = ob_get_level();
$fail = static function (string $stage, string $category) use ($bufferLevel): never {
    while (ob_get_level() > $bufferLevel) {
        ob_end_clean();
    }
    fwrite(STDERR, "RF003 runtime preflight: $stage $category\n");
    exit(1);
};

if (PHP_SAPI !== 'cli' || $argc !== 1 || getenv('APP_ENV') !== 'testing' || getenv('APP_DEBUG') !== 'false') {
    $fail('bootstrap', 'guarded_testing_environment_required');
}

$backend = dirname(__DIR__);
if (! is_file($backend.'/.env.testing') || ! is_readable($backend.'/.env.testing')) {
    $fail('bootstrap', 'test_environment_file_unavailable');
}

$stage = 'bootstrap';
ob_start();
try {
    require $backend.'/vendor/autoload.php';
    $app = require $backend.'/bootstrap/app.php';
    if ($app->configurationIsCached()) {
        $fail($stage, 'configuration_cache_disallowed');
    }
    $app->loadEnvironmentFrom('.env.testing');
    // Laravel's usual dotenv parse failure can print the offending line.
    $app->instance(LoadEnvironmentVariables::class, new class extends LoadEnvironmentVariables
    {
        protected function writeErrorAndDie(InvalidFileException $exception): never
        {
            throw new RuntimeException('Test environment file is invalid.');
        }
    });
    $app->make(Kernel::class)->bootstrap();
    if (! $app->environment('testing') || Config::get('app.debug') !== false
        || Config::get('logging.default') !== 'null' || Config::get('app.maintenance.driver') !== 'file') {
        $fail($stage, 'guarded_testing_configuration_required');
    }
    if ($app->isDownForMaintenance()) {
        $fail($stage, 'maintenance_mode_active');
    }

    $stage = 'database_configuration';
    foreach (['PGHOSTADDR', 'PGSERVICE', 'PGSERVICEFILE', 'PGOPTIONS'] as $variable) {
        if (($value = getenv($variable)) !== false && $value !== '') {
            $fail($stage, 'libpq_override_disallowed');
        }
    }
    if (Config::get('database.default') !== 'pgsql') {
        $fail($stage, 'runtime_default_connection_mismatch');
    }
    foreach (['pgsql' => 'riceflow_test_app', 'riceflow_auth' => 'riceflow_test_auth'] as $name => $role) {
        $stage = $name === 'pgsql' ? 'runtime_configuration' : 'authentication_configuration';
        $connection = Config::get('database.connections.'.$name, []);
        if (($connection['driver'] ?? null) !== 'pgsql'
            || ($connection['host'] ?? null) !== '127.0.0.1'
            || ! in_array($connection['port'] ?? null, [5432, '5432'], true)
            || ($connection['database'] ?? null) !== 'riceflow_test'
            || ($connection['username'] ?? null) !== $role
            || ! in_array($connection['url'] ?? null, [null, ''], true)
            || ! empty($connection['unix_socket']) || ! empty($connection['read'])
            || ! empty($connection['write']) || ! empty($connection['options'])) {
            $fail($stage, 'test_connection_pin_mismatch');
        }
        if (($connection['charset'] ?? null) !== 'utf8'
            || ($connection['sslmode'] ?? null) !== 'prefer') {
            $fail($stage, 'test_transport_configuration_mismatch');
        }
        if (! is_string($connection['password'] ?? null) || $connection['password'] === '') {
            $fail($stage, 'credential_missing');
        }
    }

    $stage = 'tenant_signing_configuration';
    $keyId = Config::get('tenant-context.key_id');
    $signingKey = Config::get('tenant-context.signing_key');
    $audience = Config::get('tenant-context.audience');
    $issues = [];
    if ($keyId === null || $keyId === '') {
        $issues[] = 'key_id_missing';
    } elseif (! is_string($keyId) || preg_match('/\A[a-zA-Z0-9_-]{1,32}\z/', $keyId) !== 1) {
        $issues[] = 'key_id_invalid';
    }
    if ($signingKey === null || $signingKey === '') {
        $issues[] = 'signing_key_missing';
    } elseif (! is_string($signingKey) || preg_match('/\A[a-f0-9]{64}\z/', $signingKey) !== 1) {
        $issues[] = 'signing_key_format_invalid';
    }
    if ($audience === null || $audience === '') {
        $issues[] = 'audience_missing';
    } elseif ($audience !== 'riceflow_test') {
        $issues[] = 'test_audience_mismatch';
    }
    if ($issues !== []) {
        $fail($stage, implode(',', $issues));
    }

    $stage = 'authentication_identity';
    DatabaseIdentityVerifier::verifyAuthConnection();
    $stage = 'runtime_identity';
    DatabaseIdentityVerifier::verifyRuntimeConnection();
    $stage = 'tenant_context_function_permissions';
    $runtime = DB::connection('pgsql');
    $permissions = $runtime->selectOne(<<<'SQL'
        SELECT CASE WHEN bool_and(coalesce(has_function_privilege(current_user,
          to_regprocedure(required.signature), 'EXECUTE'), false))
          THEN 'allowed' ELSE 'denied' END AS result
        FROM (VALUES
          ('riceflow_private.context_actor()'),
          ('riceflow_private.context_matches(bigint,bigint,text)'),
          ('riceflow_private.effective_business_roles(bigint,bigint)')
        ) AS required(signature)
        SQL);
    if ($permissions?->result !== 'allowed') {
        $fail($stage, 'required_function_unavailable');
    }

    $stage = 'tenant_context_signature';
    $accepted = $runtime->transaction(static function () use ($runtime): bool {
        $runtime->statement('SET TRANSACTION READ ONLY');
        $actorId = 1;
        $actor = new User;
        $actor->setAttribute('id', $actorId);
        app(TenantContext::class)->establish($actor, null, 'discover');

        // The context verifier checks claims, transaction identity, audience and
        // HMAC, without reading an actor or membership record.
        return $runtime->selectOne(
            "SELECT CASE WHEN riceflow_private.context_matches(?, NULL, 'discover') THEN 'accepted' ELSE 'rejected' END AS result",
            [$actorId],
        )?->result === 'accepted';
    });
    if (! $accepted) {
        $fail($stage, 'registered_context_rejected');
    }
} catch (Throwable $error) {
    $state = $error instanceof PDOException ? ($error->errorInfo[0] ?? (string) $error->getCode()) : '';
    $fail($stage, match ($state) {
        '28P01', '28000' => 'authentication_rejected',
        '08001', '08003', '08004', '08006' => 'connection_failed',
        '42501' => 'permission_denied',
        '42883' => 'required_function_unavailable',
        '25006' => 'read_only_probe_unsupported',
        default => 'guarded_check_failed',
    });
} finally {
    while (ob_get_level() > $bufferLevel) {
        ob_end_clean();
    }
}

fwrite(STDOUT, "RF003 runtime preflight: authentication_identity verified\n");
fwrite(STDOUT, "RF003 runtime preflight: runtime_identity verified\n");
fwrite(STDOUT, "RF003 runtime preflight: tenant_context_signature verified\n");
