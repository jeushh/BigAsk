<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

final class GuardedRuntimePreflightTest extends TestCase
{
    public function test_wrapper_pins_testing_runtime_and_supplies_signing_settings_without_building_frontend(): void
    {
        $wrapper = file_get_contents(dirname(__DIR__, 2).'/bin/verify-rf003-test.sh');
        $preflight = file_get_contents(dirname(__DIR__, 2).'/bin/rf003-runtime-preflight.php');
        $this->assertIsString($wrapper);
        $this->assertIsString($preflight);

        $this->assertStringContainsString("LOG_CHANNEL='\"null\"'", $wrapper);
        $this->assertStringContainsString('DB_CHARSET=utf8 DB_SSLMODE=prefer', $wrapper);
        $this->assertStringContainsString('RICEFLOW_AUTH_DB_SSLMODE=prefer', $wrapper);
        $this->assertStringContainsString('export RICEFLOW_TENANT_CONTEXT_SIGNING_KEY="$signing_key"', $wrapper);
        $this->assertStringContainsString('export RICEFLOW_TENANT_CONTEXT_AUDIENCE=riceflow_test', $wrapper);
        $this->assertStringContainsString('php -d display_errors=0 -d log_errors=0 bin/rf003-runtime-preflight.php', $wrapper);
        $this->assertStringContainsString('unset RICEFLOW_AUTH_DB_PASSWORD RICEFLOW_TEST_MIGRATION_PASSWORD RICEFLOW_TENANT_CONTEXT_SIGNING_KEY', $wrapper);

        $runtimeBranch = substr($wrapper, strpos($wrapper, 'if "$runtime_only"; then', strpos($wrapper, 'export PGPASSWORD="$runtime_password"')));
        $this->assertStringContainsString('Reusing existing frontend assets for runtime verification.', $runtimeBranch);
        $this->assertStringContainsString('APP_CONFIG_CACHE=/dev/null/riceflow-r5-config.php', $wrapper);
        $this->assertStringContainsString("Config::get('app.maintenance.driver') !== 'file'", $preflight);
        $this->assertStringContainsString("Config::get('logging.default') !== 'null'", $preflight);
    }

    public function test_wrapper_parser_preserves_both_synthetic_lines_and_rejects_malformed_input(): void
    {
        $wrapper = file_get_contents(dirname(__DIR__, 2).'/bin/verify-rf003-test.sh');
        $this->assertStringContainsString('credential_output="$(php bin/load-rf003-test-context-credentials.php)"', $wrapper);
        $this->assertStringContainsString('source ./bin/rf003-parse-context.sh', $wrapper);
        $this->assertStringContainsString('if ! rf003_parse_context; then', $wrapper);

        // A clean child environment prevents the test from depending on real credentials.
        $script = <<<'BASH'
            set -euo pipefail
            source ./bin/rf003-parse-context.sh
            expected_id='synthetic-KEY_07'
            expected_key='0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef'
            credential_output="$(printf '%s\n%s\n' "$expected_id" "$expected_key")"
            rf003_parse_context
            [[ "$signing_key_id" == "$expected_id" && "$signing_key" == "$expected_key" ]] || exit 3
            valid="$credential_output"
            for credential_output in '' "$expected_id" "$expected_id"$'\n' $'\n'"$expected_key" \
                "$valid"$'\nextra' "$valid"$'\n' "$valid"$'\r' "${valid%?}" " $valid" \
                "$expected_id"$'\n'"g${expected_key:1}" "$expected_key"$'\n'"$expected_id"; do
                if rf003_parse_context; then exit 4; fi
                [[ -z "$signing_key_id" && -z "$signing_key" ]] || exit 5
            done
            BASH;
        $process = proc_open(
            ['/bin/bash', '--noprofile', '--norc', '-c', $script],
            [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            dirname(__DIR__, 2),
            ['PATH' => '/usr/bin:/bin'],
        );
        $this->assertIsResource($process);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $this->assertSame(0, proc_close($process));
        $this->assertSame('', $stdout);
        $this->assertSame('', $stderr);
    }

    public function test_preflight_clears_bootstrap_output_before_emitting_allowlisted_failure(): void
    {
        $preflight = file_get_contents(dirname(__DIR__, 2).'/bin/rf003-runtime-preflight.php');
        $this->assertIsString($preflight);
        $this->assertMatchesRegularExpression('/\$fail = static function .*?while \(ob_get_level\(\) > \$bufferLevel\).*?ob_end_clean\(\);.*?fwrite\(STDERR, "RF003 runtime preflight: \$stage \$category/s', $preflight);
        $this->assertStringNotContainsString('$error->getMessage()', $preflight);
        $this->assertStringNotContainsString('print_r($error', $preflight);
    }
}
