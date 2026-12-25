<?php

namespace App\Support;

use RuntimeException;

final class ProtectedTenantContextCredentials
{
    /** @return array{key_id: string, signing_key: string} */
    public static function load(string $directory): array
    {
        if (! function_exists('posix_geteuid')) {
            throw new RuntimeException('protected_credentials_unsupported');
        }

        self::assertDirectory($directory);
        $keyId = self::readCredential($directory.'/riceflow_test_context_kid.secret');
        $signingKey = self::readCredential($directory.'/riceflow_test_context_key.secret');

        if (preg_match('/\A[a-zA-Z0-9_-]{1,32}\z/', $keyId) !== 1) {
            throw new RuntimeException('protected_key_id_invalid');
        }
        if (preg_match('/\A[a-f0-9]{64}\z/', $signingKey) !== 1) {
            throw new RuntimeException('protected_signing_key_invalid');
        }

        return ['key_id' => $keyId, 'signing_key' => $signingKey];
    }

    private static function assertDirectory(string $directory): void
    {
        $status = @lstat($directory);
        if ($status === false || is_link($directory) || ($status['mode'] & 0170000) !== 0040000
            || $status['uid'] !== posix_geteuid() || ($status['mode'] & 0777) !== 0700) {
            throw new RuntimeException('protected_directory_unsafe');
        }
    }

    private static function readCredential(string $path): string
    {
        $status = @lstat($path);
        if ($status === false || is_link($path) || ($status['mode'] & 0170000) !== 0100000
            || $status['uid'] !== posix_geteuid() || ($status['mode'] & 0777) !== 0600 || $status['nlink'] !== 1) {
            throw new RuntimeException('protected_file_unsafe');
        }

        $contents = @file_get_contents($path);
        if ($contents === false || ! str_ends_with($contents, "\n")) {
            throw new RuntimeException('protected_file_format_invalid');
        }

        return substr($contents, 0, -1);
    }
}
