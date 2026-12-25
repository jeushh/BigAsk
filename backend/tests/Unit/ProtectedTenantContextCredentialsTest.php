<?php

namespace Tests\Unit;

use App\Support\ProtectedTenantContextCredentials;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ProtectedTenantContextCredentialsTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir().'/riceflow-credentials-'.bin2hex(random_bytes(8));
        mkdir($this->directory, 0700);
        $this->writeCredential('riceflow_test_context_kid.secret', "test-kid_1\n");
        $this->writeCredential('riceflow_test_context_key.secret', str_repeat('a', 64)."\n");
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory.'/*') ?: [] as $path) {
            if (is_file($path) || is_link($path)) {
                unlink($path);
            }
        }
        if (is_dir($this->directory)) {
            rmdir($this->directory);
        }
        parent::tearDown();
    }

    public function test_loads_valid_owned_restricted_files_and_removes_only_one_final_newline(): void
    {
        $this->assertSame([
            'key_id' => 'test-kid_1',
            'signing_key' => str_repeat('a', 64),
        ], ProtectedTenantContextCredentials::load($this->directory));
    }

    public function test_rejects_invalid_key_id_and_signing_key_formats(): void
    {
        $this->writeCredential('riceflow_test_context_kid.secret', "bad.key\n");
        $this->expectException(RuntimeException::class);
        ProtectedTenantContextCredentials::load($this->directory);
    }

    public function test_rejects_invalid_signing_key_format(): void
    {
        $this->writeCredential('riceflow_test_context_key.secret', str_repeat('A', 64)."\n");
        $this->expectException(RuntimeException::class);
        ProtectedTenantContextCredentials::load($this->directory);
    }

    public function test_rejects_missing_credential_files(): void
    {
        unlink($this->directory.'/riceflow_test_context_kid.secret');
        $this->expectException(RuntimeException::class);
        ProtectedTenantContextCredentials::load($this->directory);
    }

    public function test_rejects_unsafe_directory_or_file_permissions(): void
    {
        chmod($this->directory.'/riceflow_test_context_key.secret', 0644);
        $this->expectException(RuntimeException::class);
        ProtectedTenantContextCredentials::load($this->directory);
    }

    public function test_rejects_unsafe_directory_permissions(): void
    {
        chmod($this->directory, 0755);
        $this->expectException(RuntimeException::class);
        ProtectedTenantContextCredentials::load($this->directory);
    }

    public function test_rejects_symlinked_credential_files(): void
    {
        unlink($this->directory.'/riceflow_test_context_key.secret');
        symlink($this->directory.'/riceflow_test_context_kid.secret', $this->directory.'/riceflow_test_context_key.secret');
        $this->expectException(RuntimeException::class);
        ProtectedTenantContextCredentials::load($this->directory);
    }

    public function test_rejects_symlinked_credential_directory(): void
    {
        $alias = $this->directory.'-alias';
        symlink($this->directory, $alias);
        try {
            $this->expectException(RuntimeException::class);
            ProtectedTenantContextCredentials::load($alias);
        } finally {
            unlink($alias);
        }
    }

    public function test_rejects_credential_files_with_multiple_hard_links(): void
    {
        link($this->directory.'/riceflow_test_context_key.secret', $this->directory.'/linked-key');
        $this->expectException(RuntimeException::class);
        ProtectedTenantContextCredentials::load($this->directory);
    }

    public function test_rejects_multiple_or_carriage_return_trailing_newlines(): void
    {
        $this->writeCredential('riceflow_test_context_kid.secret', "test-kid_1\n\n");
        $this->expectException(RuntimeException::class);
        ProtectedTenantContextCredentials::load($this->directory);
    }

    public function test_rejects_carriage_return_line_endings(): void
    {
        $this->writeCredential('riceflow_test_context_kid.secret', "test-kid_1\r\n");
        $this->expectException(RuntimeException::class);
        ProtectedTenantContextCredentials::load($this->directory);
    }

    public function test_wrapper_prompts_for_current_auth_password_without_loading_stale_file(): void
    {
        $wrapper = file_get_contents(dirname(__DIR__, 2).'/bin/verify-rf003-test.sh');
        $this->assertIsString($wrapper);
        $this->assertStringContainsString('Password for database role riceflow_test_auth:', $wrapper);
        $this->assertStringNotContainsString('riceflow_test_auth.secret', $wrapper);
    }

    private function writeCredential(string $name, string $value): void
    {
        file_put_contents($this->directory.'/'.$name, $value);
        chmod($this->directory.'/'.$name, 0600);
    }
}
