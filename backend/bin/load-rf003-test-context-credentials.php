<?php

use App\Support\ProtectedTenantContextCredentials;

require dirname(__DIR__).'/vendor/autoload.php';

if (PHP_SAPI !== 'cli' || $argc !== 1) {
    fwrite(STDERR, "Protected credential loading requires the guarded CLI.\n");
    exit(2);
}

try {
    $credentials = ProtectedTenantContextCredentials::load(
        (string) getenv('HOME').'/.config/riceflow/testing',
    );
} catch (Throwable $error) {
    $category = preg_match('/\Aprotected_[a-z_]+\z/', $error->getMessage()) === 1
        ? $error->getMessage()
        : 'protected_credentials_unavailable';
    fwrite(STDERR, "Protected tenant-context credentials rejected: {$category}.\n");
    exit(1);
}

fwrite(STDOUT, $credentials['key_id']."\n".$credentials['signing_key']."\n");
