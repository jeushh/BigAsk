<?php

namespace Tests\Unit;

use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\GuardedMigrationDiagnostic;

final class GuardedMigrationDiagnosticTest extends TestCase
{
    private const SAFE_PHASES = [
        'environment', 'configuration', 'unsupported_operation', 'bootstrap', 'source_validation', 'database_identity',
        'connection_continuity', 'foundation_migration', 'tenant_rls_migration', 'migration_command',
    ];

    private const SAFE_CATEGORIES = [
        'unsupported_operation', 'invalid_environment', 'missing_configuration',
        'identity_rejected', 'connection_changed', 'source_validation_failed',
        'path_resolution_failed', 'repository_validation_failed', 'permission_denied',
        'missing_object', 'duplicate_or_inconsistent_state', 'invalid_sql',
        'verifier_prerequisite_failed', 'migration_failed', 'command_failed',
        'unexpected_framework_failure',
    ];

    public function test_diagnostic_has_only_allowlisted_fields_and_safe_values(): void
    {
        $diagnostic = GuardedMigrationDiagnostic::classify(
            'tenant_rls_migration', 1,
            new RuntimeException('database password=RF_DIAG_SENTINEL connection=postgres://user:secret@host/db'),
            'SQLSTATE[42501]: insufficient privilege RF_DIAG_SENTINEL SELECT * FROM private_table',
        );

        $this->assertSame(['phase', 'substep', 'category', 'sqlstate', 'expected_role', 'object', 'exit_code'], array_keys($diagnostic));
        $this->assertNull($diagnostic['substep']);
        $this->assertNull($diagnostic['expected_role']);
        $this->assertNull($diagnostic['object']);
        $this->assertContains($diagnostic['phase'], self::SAFE_PHASES);
        $this->assertContains($diagnostic['category'], self::SAFE_CATEGORIES);
        $this->assertSame('permission_denied', $diagnostic['category']);
        $this->assertSame(1, $diagnostic['exit_code']);
        $this->assertTrue($diagnostic['sqlstate'] === null || preg_match('/^[0-9A-Z]{5}$/', $diagnostic['sqlstate']) === 1);

        $formatted = GuardedMigrationDiagnostic::format($diagnostic);
        $this->assertStringContainsString('phase=tenant_rls_migration', $formatted);
        $this->assertStringNotContainsString('RF_DIAG_SENTINEL', $formatted);
        $this->assertStringNotContainsString('postgres://', $formatted);
        $this->assertStringNotContainsString('SELECT *', $formatted);
        $this->assertStringNotContainsString('insufficient privilege', $formatted);
    }

    public function test_nested_exception_chain_is_classified_without_printing_any_exception_text(): void
    {
        $inner = new PDOException('password=RF_NESTED_SENTINEL and sql=SELECT token FROM key_table');
        $inner->errorInfo = ['42501', 0, 'insufficient privilege'];
        $outer = new RuntimeException('framework wrapper RF_OUTER_SENTINEL', 0, $inner);
        $diagnostic = GuardedMigrationDiagnostic::classify('migration_command', null, $outer);
        $formatted = GuardedMigrationDiagnostic::format($diagnostic);

        $this->assertContains($diagnostic['phase'], self::SAFE_PHASES);
        $this->assertContains($diagnostic['category'], self::SAFE_CATEGORIES);
        $this->assertSame('permission_denied', $diagnostic['category']);
        $this->assertSame('42501', $diagnostic['sqlstate']);
        $this->assertStringNotContainsString('RF_NESTED_SENTINEL', $formatted);
        $this->assertStringNotContainsString('RF_OUTER_SENTINEL', $formatted);
        $this->assertStringNotContainsString('SELECT token', $formatted);
        $this->assertStringNotContainsString('password=', $formatted);
    }

    public function test_invalid_phase_and_invalid_sqlstate_do_not_escape_allowlists(): void
    {
        $diagnostic = GuardedMigrationDiagnostic::classify(
            'tenant_rls_migration password=RF_PHASE_SENTINEL', 2,
            new RuntimeException('SQLSTATE[4250] malformed RF_ERROR_SENTINEL'),
        );

        $this->assertContains($diagnostic['phase'], self::SAFE_PHASES);
        $this->assertContains($diagnostic['category'], self::SAFE_CATEGORIES);
        $this->assertNull($diagnostic['sqlstate']);
        $formatted = GuardedMigrationDiagnostic::format($diagnostic);
        $this->assertStringNotContainsString('RF_PHASE_SENTINEL', $formatted);
        $this->assertStringNotContainsString('RF_ERROR_SENTINEL', $formatted);
    }

    public static function migrationSubsteps(): array
    {
        return [
            'migration preconditions' => ['migration_preconditions', 'riceflow_test_migrator', 'riceflow_test'],
            'precondition artifacts' => ['precondition_artifacts', 'riceflow_test_migrator', 'riceflow_private'],
            'precondition crypto schema' => ['precondition_crypto_schema', 'riceflow_test_migrator', 'riceflow_crypto'],
            'precondition hmac identity' => ['precondition_hmac_identity', 'riceflow_test_migrator', 'riceflow_crypto.hmac'],
            'precondition schema acl' => ['precondition_schema_acl', 'riceflow_test_migrator', 'public'],
            'precondition public acl' => ['precondition_public_acl', 'riceflow_test_migrator', 'riceflow_test'],
            'precondition role graph' => ['precondition_role_graph', 'riceflow_test_migrator', 'riceflow_test'],
            'prepare user access' => ['prepare_user_access', 'riceflow_test_migrator', 'public.users'],
            'precondition user access' => ['precondition_user_access', 'riceflow_test_migrator', 'public.users'],
            'verifier schema creation' => ['verifier_schema_creation', 'riceflow_test_migrator', 'riceflow_private'],
            'authorization indexes' => ['authorization_index_creation', 'riceflow_test_migrator', 'public.business_memberships'],
            'verifier key table' => ['verifier_key_table_creation', 'riceflow_test_migrator', 'riceflow_private.tenant_context_keys'],
            'verifier functions' => ['verifier_function_creation', 'riceflow_test_migrator', 'riceflow_private'],
            'function permissions' => ['verifier_function_permissions', 'riceflow_test_migrator', 'riceflow_private'],
            'temporary grants' => ['verifier_temp_grants', 'riceflow_test_migrator', 'riceflow_test'],
            'ownership transfer' => ['verifier_ownership_transfer', 'riceflow_test_migrator', 'riceflow_private'],
            'data access grants' => ['verifier_data_access_grants', 'riceflow_test_migrator', 'public.personal_access_tokens'],
            'role switch' => ['verifier_role_switch', 'riceflow_test_rls_owner', 'riceflow_test_rls_owner'],
            'runtime grants' => ['verifier_runtime_grants', 'riceflow_test_rls_owner', 'riceflow_private'],
            'key access revocation' => ['verifier_key_access_revocation', 'riceflow_test_rls_owner', 'riceflow_private.tenant_context_keys'],
            'privilege cleanup' => ['verifier_privilege_cleanup', 'riceflow_test_migrator', 'riceflow_test'],
            'business RLS' => ['businesses_rls_setup', 'riceflow_test_migrator', 'public.businesses'],
            'membership RLS' => ['memberships_rls_setup', 'riceflow_test_migrator', 'public.business_memberships'],
            'branch RLS' => ['branches_rls_setup', 'riceflow_test_migrator', 'public.branches'],
            'product RLS' => ['products_rls_setup', 'riceflow_test_migrator', 'public.products'],
            'supplier RLS' => ['suppliers_rls_setup', 'riceflow_test_migrator', 'public.suppliers'],
            'movement RLS' => ['movements_rls_setup', 'riceflow_test_migrator', 'public.stock_movements'],
            'token RLS' => ['tokens_rls_setup', 'riceflow_test_migrator', 'public.personal_access_tokens'],
            'RLS postconditions' => ['rls_postconditions', 'riceflow_test_migrator', 'riceflow_test'],
        ];
    }

    #[DataProvider('migrationSubsteps')]
    public function test_nested_permission_failure_reports_allowlisted_substep_role_and_object(
        string $substep,
        string $expectedRole,
        string $object,
    ): void {
        $pdo = new PDOException('SQLSTATE[42501] RF_SUBSTEP_SECRET SELECT * FROM protected_data');
        $pdo->errorInfo = ['42501', 0, 'insufficient privilege RF_SUBSTEP_SECRET'];
        $error = new RuntimeException("RF_RLS_STEP:{$substep}", 0, $pdo);
        $diagnostic = GuardedMigrationDiagnostic::classify('tenant_rls_migration', 1, $error);

        $this->assertSame($substep, $diagnostic['substep']);
        $this->assertSame('permission_denied', $diagnostic['category']);
        $this->assertSame('42501', $diagnostic['sqlstate']);
        $this->assertSame($expectedRole, $diagnostic['expected_role']);
        $this->assertSame($object, $diagnostic['object']);

        $formatted = GuardedMigrationDiagnostic::format($diagnostic);
        $this->assertStringContainsString("substep={$substep}", $formatted);
        $this->assertStringContainsString("expected_role={$expectedRole}", $formatted);
        $this->assertStringContainsString("object={$object}", $formatted);
        $this->assertStringContainsString('sqlstate=42501', $formatted);
        $this->assertStringNotContainsString('RF_SUBSTEP_SECRET', $formatted);
        $this->assertStringNotContainsString('RF_SUBSTEP_SECRET', $formatted);
        $this->assertStringNotContainsString('SELECT *', $formatted);
    }

    public function test_unknown_substep_marker_and_observed_role_text_are_not_reported(): void
    {
        $error = new RuntimeException('RF_RLS_STEP:unexpected password=RF_UNKNOWN_SECRET current_user=attacker');
        $diagnostic = GuardedMigrationDiagnostic::classify('tenant_rls_migration', 1, $error);

        $this->assertNull($diagnostic['substep']);
        $this->assertNull($diagnostic['expected_role']);
        $this->assertNull($diagnostic['object']);
        $formatted = GuardedMigrationDiagnostic::format($diagnostic);
        $this->assertStringNotContainsString('RF_UNKNOWN_SECRET', $formatted);
        $this->assertStringNotContainsString('attacker', $formatted);
    }

    public function test_allowlisted_substep_can_be_recovered_from_captured_artisan_output(): void
    {
        $diagnostic = GuardedMigrationDiagnostic::classify(
            'tenant_rls_migration', 1, null,
            "RF_RLS_STEP:businesses_rls_setup\nSQLSTATE[42501] RF_ARTISAN_SENTINEL SELECT secret_value\n",
        );

        $this->assertSame('businesses_rls_setup', $diagnostic['substep']);
        $this->assertSame('riceflow_test_migrator', $diagnostic['expected_role']);
        $this->assertSame('public.businesses', $diagnostic['object']);
        $formatted = GuardedMigrationDiagnostic::format($diagnostic);
        $this->assertStringNotContainsString('RF_ARTISAN_SENTINEL', $formatted);
        $this->assertStringNotContainsString('SELECT secret_value', $formatted);
    }

    public function test_formatter_uses_expected_role_and_object_from_static_allowlist(): void
    {
        $formatted = GuardedMigrationDiagnostic::format([
            'phase' => 'tenant_rls_migration',
            'substep' => 'verifier_schema_creation',
            'category' => 'permission_denied',
            'sqlstate' => '42501',
            'expected_role' => 'attacker_role',
            'object' => 'private.secret_table',
            'exit_code' => 1,
        ]);

        $this->assertStringContainsString('expected_role=riceflow_test_migrator', $formatted);
        $this->assertStringContainsString('object=riceflow_private', $formatted);
        $this->assertStringNotContainsString('attacker_role', $formatted);
        $this->assertStringNotContainsString('secret_table', $formatted);
    }
}
