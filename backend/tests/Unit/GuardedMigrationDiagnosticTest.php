<?php

namespace Tests\Unit;

use Illuminate\Database\QueryException;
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

    public function test_temporary_membership_references_grant_is_revoked_by_its_migrator_grantor(): void
    {
        $migrationPath = dirname(__DIR__, 2).'/database/migrations/tenant_rls/2026_12_25_000001_add_membership_roles_and_audit.php';
        $migration = file_get_contents($migrationPath);

        $this->assertIsString($migration);
        $grantPosition = strpos($migration, 'GRANT REFERENCES (business_id, id) ON public.business_memberships TO __OWNER__;');
        $ownerRolePosition = strpos($migration, 'SET LOCAL ROLE __OWNER__;');
        $resetPosition = strpos($migration, 'RESET ROLE;', $ownerRolePosition ?: 0);
        $revokePosition = strpos($migration, 'REVOKE REFERENCES (business_id, id) ON public.business_memberships FROM __OWNER__;');
        $restoredOwnerRolePosition = strpos($migration, 'SET LOCAL ROLE __OWNER__;', $revokePosition ?: 0);

        $this->assertNotFalse($grantPosition);
        $this->assertNotFalse($ownerRolePosition);
        $this->assertNotFalse($resetPosition);
        $this->assertNotFalse($revokePosition);
        $this->assertNotFalse($restoredOwnerRolePosition);
        $this->assertLessThan($ownerRolePosition, $grantPosition);
        $this->assertLessThan($resetPosition, $ownerRolePosition);
        $this->assertLessThan($revokePosition, $resetPosition);
        $this->assertLessThan($restoredOwnerRolePosition, $revokePosition);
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

    public static function migrationP0001Failures(): array
    {
        return [
            'missing or unsafe roles' => [
                'Allowlisted RLS, migration, application, and authentication roles must exist with restricted attributes',
                'migration_preconditions', 'riceflow_test_migrator', 'riceflow_test',
            ],
            'migration role or verifier SET authority' => [
                'Database migration identity or verifier-owner SET authority is invalid',
                'migration_preconditions', 'riceflow_test_migrator', 'riceflow_test',
            ],
            'migration database ownership' => [
                'Migration identity must own its target database',
                'migration_preconditions', 'riceflow_test_migrator', 'riceflow_test',
            ],
            'verifier temporary CREATE precondition' => [
                'Verifier owner has pre-existing temporary CREATE privileges that cannot be safely attributed to this migration',
                'migration_preconditions', 'riceflow_test_migrator', 'riceflow_test',
            ],
            'partial RLS artifacts' => [
                'Partial or pre-existing tenant RLS state is not supported',
                'precondition_artifacts', 'riceflow_test_migrator', 'riceflow_private',
            ],
            'crypto schema precondition' => [
                'pgcrypto must be provisioned in the trusted riceflow_crypto schema for the verifier owner',
                'precondition_crypto_schema', 'riceflow_test_migrator', 'riceflow_crypto',
            ],
            'HMAC function permission' => [
                'Verifier is missing permission for the registered HMAC function',
                'precondition_hmac_identity', 'riceflow_test_migrator', 'riceflow_crypto.hmac',
            ],
            'PUBLIC schema create privilege' => [
                'PUBLIC must not have CREATE on application or verifier schemas',
                'precondition_schema_acl', 'riceflow_test_migrator', 'public',
            ],
            'untrusted schema create privilege' => [
                'Untrusted roles must not be able to create objects in application or verifier schemas',
                'precondition_schema_acl', 'riceflow_test_migrator', 'public',
            ],
            'PUBLIC database privileges' => [
                'PUBLIC must not have target database CONNECT, CREATE, or TEMP privileges',
                'precondition_public_acl', 'riceflow_test_migrator', 'riceflow_test',
            ],
            'PUBLIC tenant table access' => [
                'PUBLIC must not have access to tenant or authentication tables',
                'precondition_public_acl', 'riceflow_test_migrator', 'riceflow_test',
            ],
            'PUBLIC user columns' => [
                'PUBLIC must not have user-column privileges',
                'precondition_public_acl', 'riceflow_test_migrator', 'riceflow_test',
            ],
            'PUBLIC sequences' => [
                'PUBLIC must not have privileges on public sequences',
                'precondition_public_acl', 'riceflow_test_migrator', 'riceflow_test',
            ],
            'runtime public schema create' => [
                'Application and authentication roles must not create objects in public',
                'precondition_public_acl', 'riceflow_test_migrator', 'riceflow_test',
            ],
            'runtime role memberships' => [
                'Application and authentication roles must have no direct or transitive role memberships',
                'precondition_role_graph', 'riceflow_test_migrator', 'riceflow_test',
            ],
            'migration role graph' => [
                'Migration and verifier-owner memberships must match the isolated non-inheriting role-switch profile',
                'precondition_role_graph', 'riceflow_test_migrator', 'riceflow_test',
            ],
            'runtime object ownership' => [
                'Runtime application or authentication roles must not own database objects',
                'precondition_role_graph', 'riceflow_test_migrator', 'riceflow_test',
            ],
            'unexpected users owner' => [
                'Unexpected users table owner',
                'prepare_user_access', 'riceflow_test_migrator', 'public.users',
            ],
            'missing users columns' => [
                'Missing users columns',
                'prepare_user_access', 'riceflow_test_migrator', 'public.users',
            ],
            'auth table privileges' => [
                'User-table privileges exceed the dedicated authentication profile',
                'precondition_user_access', 'riceflow_test_migrator', 'public.users',
            ],
            'verifier owner role switch' => [
                'Verifier-owner role switch failed',
                'verifier_role_switch', 'riceflow_test_rls_owner', 'riceflow_test_rls_owner',
            ],
            'RLS effective privilege postcondition' => [
                'Post-migration effective privilege or ownership boundary failed',
                'rls_privilege_postconditions', 'riceflow_test_migrator', 'riceflow_test',
            ],
            'RLS role graph postcondition' => [
                'Post-migration role-switch graph changed unexpectedly',
                'rls_role_graph_postconditions', 'riceflow_test_migrator', 'riceflow_test',
            ],
            'rollback identity precondition' => [
                'Rollback migration identity or role-switch authority is invalid',
                'rls_rollback_preconditions', 'riceflow_test_migrator', 'riceflow_test',
            ],
            'rollback role graph precondition' => [
                'Rollback verifier-owner membership graph is invalid',
                'rls_rollback_preconditions', 'riceflow_test_migrator', 'riceflow_test',
            ],
            'rollback protected data guard' => [
                'Tenant RLS rollback refused because protected data exists',
                'rls_rollback_data_guard', 'riceflow_test_migrator', 'riceflow_test',
            ],
            'rollback signing key guard' => [
                'Tenant RLS rollback refused because signing keys exist',
                'rls_rollback_signing_key_guard', 'riceflow_test_rls_owner', 'riceflow_private.tenant_context_keys',
            ],
            'token security precondition' => [
                'Token security prerequisites not satisfied',
                'token_security_preconditions', 'riceflow_test_migrator', 'public.personal_access_tokens',
            ],
            'token sequence privilege postcondition' => [
                'Token sequence privilege boundary failed',
                'token_sequence_privilege_postconditions', 'riceflow_test_migrator', 'public.personal_access_tokens_id_seq',
            ],
            'membership role security preconditions' => [
                'Membership-role migration security prerequisites are not satisfied',
                'membership_role_preconditions', 'riceflow_test_migrator', 'public.business_memberships',
            ],
            'membership role privilege postconditions' => [
                'Membership-role privilege postcondition failed',
                'membership_role_privilege_postconditions', 'riceflow_test_migrator', 'public.business_membership_roles',
            ],
            'membership role function definition postconditions' => [
                'Membership-role function owner or search_path postcondition failed',
                'membership_role_function_definition_postconditions', 'riceflow_test_migrator', 'riceflow_private',
            ],
            'membership role function ACL postconditions' => [
                'Membership-role function ACL postcondition failed',
                'membership_role_function_acl_postconditions', 'riceflow_test_migrator', 'riceflow_private',
            ],
            'app role table SELECT grant' => [
                'RF003_PRIVILEGE_ASSERT:app:business_membership_roles:SELECT:unexpected',
                'app_business_membership_roles_select_unexpected', 'riceflow_test_app', 'public.business_membership_roles',
            ],
            'app role table INSERT grant' => [
                'RF003_PRIVILEGE_ASSERT:app:business_membership_roles:INSERT:unexpected',
                'app_business_membership_roles_insert_unexpected', 'riceflow_test_app', 'public.business_membership_roles',
            ],
            'app role table UPDATE grant' => [
                'RF003_PRIVILEGE_ASSERT:app:business_membership_roles:UPDATE:unexpected',
                'app_business_membership_roles_update_unexpected', 'riceflow_test_app', 'public.business_membership_roles',
            ],
            'app role table DELETE grant' => [
                'RF003_PRIVILEGE_ASSERT:app:business_membership_roles:DELETE:unexpected',
                'app_business_membership_roles_delete_unexpected', 'riceflow_test_app', 'public.business_membership_roles',
            ],
            'app audit table SELECT grant' => [
                'RF003_PRIVILEGE_ASSERT:app:authorization_audits:SELECT:unexpected',
                'app_authorization_audits_select_unexpected', 'riceflow_test_app', 'public.authorization_audits',
            ],
            'app audit table INSERT grant' => [
                'RF003_PRIVILEGE_ASSERT:app:authorization_audits:INSERT:unexpected',
                'app_authorization_audits_insert_unexpected', 'riceflow_test_app', 'public.authorization_audits',
            ],
            'app audit table UPDATE grant' => [
                'RF003_PRIVILEGE_ASSERT:app:authorization_audits:UPDATE:unexpected',
                'app_authorization_audits_update_unexpected', 'riceflow_test_app', 'public.authorization_audits',
            ],
            'app audit table DELETE grant' => [
                'RF003_PRIVILEGE_ASSERT:app:authorization_audits:DELETE:unexpected',
                'app_authorization_audits_delete_unexpected', 'riceflow_test_app', 'public.authorization_audits',
            ],
            'role table RLS is disabled' => [
                'RF003_PRIVILEGE_ASSERT:business_membership_roles:row_security:missing',
                'migration_role_business_membership_roles_row_security_missing', 'riceflow_test_migrator', 'public.business_membership_roles',
            ],
            'audit table RLS is disabled' => [
                'RF003_PRIVILEGE_ASSERT:authorization_audits:row_security:missing',
                'migration_role_authorization_audits_row_security_missing', 'riceflow_test_migrator', 'public.authorization_audits',
            ],
            'role table FORCE RLS is disabled' => [
                'RF003_PRIVILEGE_ASSERT:business_membership_roles:force_row_security:missing',
                'migration_role_business_membership_roles_force_row_security_missing', 'riceflow_test_migrator', 'public.business_membership_roles',
            ],
            'audit table FORCE RLS is disabled' => [
                'RF003_PRIVILEGE_ASSERT:authorization_audits:force_row_security:missing',
                'migration_role_authorization_audits_force_row_security_missing', 'riceflow_test_migrator', 'public.authorization_audits',
            ],
            'helper database CREATE grant' => [
                'RF003_PRIVILEGE_ASSERT:rls_owner:database:CREATE:unexpected',
                'rls_owner_database_create_unexpected', 'riceflow_test_rls_owner', 'riceflow_test',
            ],
            'helper public schema CREATE grant' => [
                'RF003_PRIVILEGE_ASSERT:rls_owner:public_schema:CREATE:unexpected',
                'rls_owner_public_schema_create_unexpected', 'riceflow_test_rls_owner', 'public',
            ],
            'helper membership UPDATE grant' => [
                'RF003_PRIVILEGE_ASSERT:rls_owner:business_memberships:UPDATE:unexpected',
                'rls_owner_business_memberships_update_unexpected', 'riceflow_test_rls_owner', 'public.business_memberships',
            ],
            'helper membership business id REFERENCES grant' => [
                'RF003_PRIVILEGE_ASSERT:rls_owner:business_memberships.business_id:REFERENCES:unexpected',
                'rls_owner_business_memberships_business_id_references_unexpected', 'riceflow_test_rls_owner', 'public.business_memberships.business_id',
            ],
            'helper membership id REFERENCES grant' => [
                'RF003_PRIVILEGE_ASSERT:rls_owner:business_memberships.id:REFERENCES:unexpected',
                'rls_owner_business_memberships_id_references_unexpected', 'riceflow_test_rls_owner', 'public.business_memberships.id',
            ],
            'helper membership SELECT grant missing' => [
                'RF003_PRIVILEGE_ASSERT:rls_owner:business_memberships:SELECT:missing',
                'rls_owner_business_memberships_select_missing', 'riceflow_test_rls_owner', 'public.business_memberships',
            ],
            'membership owner mismatch' => [
                'RF003_PRIVILEGE_ASSERT:migration_role:business_memberships:OWNER:mismatch',
                'migration_role_business_memberships_owner_mismatch', 'riceflow_test_migrator', 'public.business_memberships',
            ],
            'effective role function EXECUTE grant missing' => [
                'RF003_PRIVILEGE_ASSERT:app:effective_business_roles:EXECUTE:missing',
                'app_effective_business_roles_execute_missing', 'riceflow_test_app', 'riceflow_private.effective_business_roles(bigint,bigint)',
            ],
            'role assignment function EXECUTE grant missing' => [
                'RF003_PRIVILEGE_ASSERT:app:assign_business_role:EXECUTE:missing',
                'app_assign_business_role_execute_missing', 'riceflow_test_app', 'riceflow_private.assign_business_role(bigint,bigint,text)',
            ],
            'role revocation function EXECUTE grant missing' => [
                'RF003_PRIVILEGE_ASSERT:app:revoke_business_role:EXECUTE:missing',
                'app_revoke_business_role_execute_missing', 'riceflow_test_app', 'riceflow_private.revoke_business_role(bigint,bigint,text)',
            ],
            'context gate function EXECUTE grant missing' => [
                'RF003_PRIVILEGE_ASSERT:app:context_allows:EXECUTE:missing',
                'app_context_allows_execute_missing', 'riceflow_test_app', 'riceflow_private.context_allows(bigint,text)',
            ],
            'effective roles function owner mismatch' => [
                'RF003_PRIVILEGE_ASSERT:rls_owner:effective_business_roles:OWNER:unexpected',
                'rls_owner_effective_business_roles_owner_unexpected', 'riceflow_test_rls_owner', 'riceflow_private.effective_business_roles(bigint,bigint)',
            ],
            'effective roles function is not security definer' => [
                'RF003_PRIVILEGE_ASSERT:rls_owner:effective_business_roles:SECURITY_DEFINER:missing',
                'rls_owner_effective_business_roles_security_definer_missing', 'riceflow_test_rls_owner', 'riceflow_private.effective_business_roles(bigint,bigint)',
            ],
            'effective roles function search path mismatch' => [
                'RF003_PRIVILEGE_ASSERT:rls_owner:effective_business_roles:SEARCH_PATH:unexpected',
                'rls_owner_effective_business_roles_search_path_unexpected', 'riceflow_test_rls_owner', 'riceflow_private.effective_business_roles(bigint,bigint)',
            ],
            'assignment function owner mismatch' => [
                'RF003_PRIVILEGE_ASSERT:rls_owner:assign_business_role:OWNER:unexpected',
                'rls_owner_assign_business_role_owner_unexpected', 'riceflow_test_rls_owner', 'riceflow_private.assign_business_role(bigint,bigint,text)',
            ],
            'assignment function is not security definer' => [
                'RF003_PRIVILEGE_ASSERT:rls_owner:assign_business_role:SECURITY_DEFINER:missing',
                'rls_owner_assign_business_role_security_definer_missing', 'riceflow_test_rls_owner', 'riceflow_private.assign_business_role(bigint,bigint,text)',
            ],
            'assignment function search path mismatch' => [
                'RF003_PRIVILEGE_ASSERT:rls_owner:assign_business_role:SEARCH_PATH:unexpected',
                'rls_owner_assign_business_role_search_path_unexpected', 'riceflow_test_rls_owner', 'riceflow_private.assign_business_role(bigint,bigint,text)',
            ],
            'revocation function owner mismatch' => [
                'RF003_PRIVILEGE_ASSERT:rls_owner:revoke_business_role:OWNER:unexpected',
                'rls_owner_revoke_business_role_owner_unexpected', 'riceflow_test_rls_owner', 'riceflow_private.revoke_business_role(bigint,bigint,text)',
            ],
            'revocation function is not security definer' => [
                'RF003_PRIVILEGE_ASSERT:rls_owner:revoke_business_role:SECURITY_DEFINER:missing',
                'rls_owner_revoke_business_role_security_definer_missing', 'riceflow_test_rls_owner', 'riceflow_private.revoke_business_role(bigint,bigint,text)',
            ],
            'revocation function search path mismatch' => [
                'RF003_PRIVILEGE_ASSERT:rls_owner:revoke_business_role:SEARCH_PATH:unexpected',
                'rls_owner_revoke_business_role_search_path_unexpected', 'riceflow_test_rls_owner', 'riceflow_private.revoke_business_role(bigint,bigint,text)',
            ],
            'context gate function owner mismatch' => [
                'RF003_PRIVILEGE_ASSERT:rls_owner:context_allows:OWNER:unexpected',
                'rls_owner_context_allows_owner_unexpected', 'riceflow_test_rls_owner', 'riceflow_private.context_allows(bigint,text)',
            ],
            'context gate function is not security definer' => [
                'RF003_PRIVILEGE_ASSERT:rls_owner:context_allows:SECURITY_DEFINER:missing',
                'rls_owner_context_allows_security_definer_missing', 'riceflow_test_rls_owner', 'riceflow_private.context_allows(bigint,text)',
            ],
            'context gate function search path mismatch' => [
                'RF003_PRIVILEGE_ASSERT:rls_owner:context_allows:SEARCH_PATH:unexpected',
                'rls_owner_context_allows_search_path_unexpected', 'riceflow_test_rls_owner', 'riceflow_private.context_allows(bigint,text)',
            ],
            'effective roles function unapproved ACL grantee' => [
                'RF003_PRIVILEGE_ASSERT:app_and_rls_owner:effective_business_roles:ACL_GRANTEE:unapproved',
                'app_and_rls_owner_effective_business_roles_acl_grantee_unapproved', 'riceflow_test_migrator', 'riceflow_private.effective_business_roles(bigint,bigint)',
            ],
            'effective roles function PUBLIC execute' => [
                'RF003_PRIVILEGE_ASSERT:PUBLIC:effective_business_roles:EXECUTE:unexpected',
                'public_effective_business_roles_execute_unexpected', 'PUBLIC', 'riceflow_private.effective_business_roles(bigint,bigint)',
            ],
            'effective roles function non execute ACL' => [
                'RF003_PRIVILEGE_ASSERT:app_and_rls_owner:effective_business_roles:NON_EXECUTE_PRIVILEGE:unexpected',
                'app_and_rls_owner_effective_business_roles_non_execute_privilege_unexpected', 'riceflow_test_migrator', 'riceflow_private.effective_business_roles(bigint,bigint)',
            ],
            'assignment function unapproved ACL grantee' => [
                'RF003_PRIVILEGE_ASSERT:app_and_rls_owner:assign_business_role:ACL_GRANTEE:unapproved',
                'app_and_rls_owner_assign_business_role_acl_grantee_unapproved', 'riceflow_test_migrator', 'riceflow_private.assign_business_role(bigint,bigint,text)',
            ],
            'assignment function PUBLIC execute' => [
                'RF003_PRIVILEGE_ASSERT:PUBLIC:assign_business_role:EXECUTE:unexpected',
                'public_assign_business_role_execute_unexpected', 'PUBLIC', 'riceflow_private.assign_business_role(bigint,bigint,text)',
            ],
            'assignment function non execute ACL' => [
                'RF003_PRIVILEGE_ASSERT:app_and_rls_owner:assign_business_role:NON_EXECUTE_PRIVILEGE:unexpected',
                'app_and_rls_owner_assign_business_role_non_execute_privilege_unexpected', 'riceflow_test_migrator', 'riceflow_private.assign_business_role(bigint,bigint,text)',
            ],
            'revocation function unapproved ACL grantee' => [
                'RF003_PRIVILEGE_ASSERT:app_and_rls_owner:revoke_business_role:ACL_GRANTEE:unapproved',
                'app_and_rls_owner_revoke_business_role_acl_grantee_unapproved', 'riceflow_test_migrator', 'riceflow_private.revoke_business_role(bigint,bigint,text)',
            ],
            'revocation function PUBLIC execute' => [
                'RF003_PRIVILEGE_ASSERT:PUBLIC:revoke_business_role:EXECUTE:unexpected',
                'public_revoke_business_role_execute_unexpected', 'PUBLIC', 'riceflow_private.revoke_business_role(bigint,bigint,text)',
            ],
            'revocation function non execute ACL' => [
                'RF003_PRIVILEGE_ASSERT:app_and_rls_owner:revoke_business_role:NON_EXECUTE_PRIVILEGE:unexpected',
                'app_and_rls_owner_revoke_business_role_non_execute_privilege_unexpected', 'riceflow_test_migrator', 'riceflow_private.revoke_business_role(bigint,bigint,text)',
            ],
            'context gate function unapproved ACL grantee' => [
                'RF003_PRIVILEGE_ASSERT:app_and_rls_owner:context_allows:ACL_GRANTEE:unapproved',
                'app_and_rls_owner_context_allows_acl_grantee_unapproved', 'riceflow_test_migrator', 'riceflow_private.context_allows(bigint,text)',
            ],
            'context gate function PUBLIC execute' => [
                'RF003_PRIVILEGE_ASSERT:PUBLIC:context_allows:EXECUTE:unexpected',
                'public_context_allows_execute_unexpected', 'PUBLIC', 'riceflow_private.context_allows(bigint,text)',
            ],
            'context gate function non execute ACL' => [
                'RF003_PRIVILEGE_ASSERT:app_and_rls_owner:context_allows:NON_EXECUTE_PRIVILEGE:unexpected',
                'app_and_rls_owner_context_allows_non_execute_privilege_unexpected', 'riceflow_test_migrator', 'riceflow_private.context_allows(bigint,text)',
            ],
        ];
    }

    #[DataProvider('migrationP0001Failures')]
    public function test_tenant_rls_p0001_failures_report_only_allowlisted_assertion_group(
        string $postgresMessage,
        string $expectedSubstep,
        string $expectedRole,
        string $expectedObject,
    ): void {
        $pdo = new PDOException("SQLSTATE[P0001]: raise_exception ERROR:  {$postgresMessage}\nCONTEXT: password=RF_P0001_SECRET SELECT * FROM private_table");
        $pdo->errorInfo = ['P0001', 0, "ERROR:  {$postgresMessage}\nCONTEXT: password=RF_P0001_SECRET SELECT * FROM private_table"];
        $diagnostic = GuardedMigrationDiagnostic::classify('tenant_rls_migration', 1, $pdo);

        $this->assertSame('migration_failed', $diagnostic['category']);
        $this->assertSame('P0001', $diagnostic['sqlstate']);
        $this->assertSame($expectedSubstep, $diagnostic['substep']);
        $this->assertSame($expectedRole, $diagnostic['expected_role']);
        $this->assertSame($expectedObject, $diagnostic['object']);

        $formatted = GuardedMigrationDiagnostic::format($diagnostic);
        $this->assertStringContainsString("substep={$expectedSubstep}", $formatted);
        $this->assertStringNotContainsString('RF_P0001_SECRET', $formatted);
        $this->assertStringNotContainsString('password=', $formatted);
        $this->assertStringNotContainsString('SELECT *', $formatted);
        $this->assertStringNotContainsString('private_table', $formatted);
    }

    public function test_query_exception_sql_batch_cannot_override_pdo_server_failure_substep(): void
    {
        $pdo = new PDOException('SQLSTATE[P0001] ERROR: RF003_PRIVILEGE_ASSERT:app:business_membership_roles:INSERT:unexpected');
        $pdo->errorInfo = ['P0001', 0, 'ERROR:  RF003_PRIVILEGE_ASSERT:app:business_membership_roles:INSERT:unexpected'];
        $query = new QueryException(
            'riceflow_test_migrator',
            "DO $$ BEGIN RAISE EXCEPTION 'RF003_PRIVILEGE_ASSERT:app:authorization_audits:SELECT:unexpected'; END $$",
            [],
            $pdo,
        );

        $diagnostic = GuardedMigrationDiagnostic::classify(
            'tenant_rls_migration', 1,
            new RuntimeException('RF_RLS_STEP:rls_postconditions', 0, $query),
        );

        $this->assertSame('P0001', $diagnostic['sqlstate']);
        $this->assertSame('app_business_membership_roles_insert_unexpected', $diagnostic['substep']);
        $this->assertSame('public.business_membership_roles', $diagnostic['object']);
        $this->assertStringNotContainsString('RF003_PRIVILEGE_ASSERT', GuardedMigrationDiagnostic::format($diagnostic));
    }

    public function test_captured_sql_batch_with_p0001_text_cannot_create_a_substep(): void
    {
        $diagnostic = GuardedMigrationDiagnostic::classify(
            'tenant_rls_migration', 1, null,
            "SQLSTATE[P0001] Membership-role function ACL postcondition failed\nDO $$ BEGIN RAISE EXCEPTION 'RF003_PRIVILEGE_ASSERT:app:authorization_audits:SELECT:unexpected'; END $$; RF_BATCH_SECRET",
        );

        $this->assertSame('migration_failed', $diagnostic['category']);
        $this->assertSame('P0001', $diagnostic['sqlstate']);
        $this->assertNull($diagnostic['substep']);
        $this->assertStringNotContainsString('RF_BATCH_SECRET', GuardedMigrationDiagnostic::format($diagnostic));
    }

    public function test_captured_artisan_server_error_wins_over_different_allowlisted_sql_suffix(): void
    {
        $capturedOutput = <<<'OUTPUT'
SQLSTATE[P0001]: Raise exception: 7 ERROR:  Membership-role migration security prerequisites are not satisfied (Connection: riceflow_test_migrator, SQL: DO $$ BEGIN RAISE EXCEPTION 'Token sequence privilege boundary failed'; END $$)
OUTPUT;
        $diagnostic = GuardedMigrationDiagnostic::classify('tenant_rls_migration', 1, null, $capturedOutput);

        $this->assertSame('migration_failed', $diagnostic['category']);
        $this->assertSame('P0001', $diagnostic['sqlstate']);
        $this->assertSame('membership_role_preconditions', $diagnostic['substep']);
        $this->assertSame('public.business_memberships', $diagnostic['object']);
        $formatted = GuardedMigrationDiagnostic::format($diagnostic);
        $this->assertStringNotContainsString('Token sequence privilege boundary', $formatted);
        $this->assertStringNotContainsString('Membership-role migration security prerequisites', $formatted);
        $this->assertStringNotContainsString('RF003_PRIVILEGE_ASSERT', $formatted);
        $this->assertStringNotContainsString('DO $$', $formatted);
    }

    public function test_captured_rf003_assertion_message_wins_over_different_allowlisted_sql_suffix(): void
    {
        $capturedOutput = <<<'OUTPUT'
SQLSTATE[P0001]: Raise exception: 7 ERROR:  RF003_PRIVILEGE_ASSERT:app:business_membership_roles:UPDATE:unexpected (Connection: riceflow_test_migrator, SQL: DO $$ BEGIN RAISE EXCEPTION 'RF003_PRIVILEGE_ASSERT:app:authorization_audits:SELECT:unexpected'; END $$)
OUTPUT;
        $diagnostic = GuardedMigrationDiagnostic::classify('tenant_rls_migration', 1, null, $capturedOutput);

        $this->assertSame('P0001', $diagnostic['sqlstate']);
        $this->assertSame('app_business_membership_roles_update_unexpected', $diagnostic['substep']);
        $this->assertSame('riceflow_test_app', $diagnostic['expected_role']);
        $this->assertSame('public.business_membership_roles', $diagnostic['object']);
        $this->assertStringNotContainsString('RF003_PRIVILEGE_ASSERT', GuardedMigrationDiagnostic::format($diagnostic));
    }

    public function test_captured_artisan_sql_suffix_alone_cannot_create_a_substep(): void
    {
        $capturedOutput = <<<'OUTPUT'
SQLSTATE[P0001]: Raise exception: 7 ERROR:  opaque migration failure (Connection: riceflow_test_migrator, SQL: DO $$ BEGIN RAISE EXCEPTION 'Membership-role function ACL postcondition failed'; END $$)
OUTPUT;
        $diagnostic = GuardedMigrationDiagnostic::classify('tenant_rls_migration', 1, null, $capturedOutput);

        $this->assertSame('migration_failed', $diagnostic['category']);
        $this->assertSame('P0001', $diagnostic['sqlstate']);
        $this->assertNull($diagnostic['substep']);
        $this->assertNull($diagnostic['expected_role']);
        $this->assertNull($diagnostic['object']);
    }

    public function test_unrecognized_p0001_message_does_not_produce_a_substep(): void
    {
        $pdo = new PDOException('SQLSTATE[P0001] ERROR: opaque password=RF_UNKNOWN_P0001');
        $pdo->errorInfo = ['P0001', 0, 'opaque password=RF_UNKNOWN_P0001'];
        $diagnostic = GuardedMigrationDiagnostic::classify('tenant_rls_migration', 1, $pdo);

        $this->assertSame('migration_failed', $diagnostic['category']);
        $this->assertNull($diagnostic['substep']);
        $this->assertNull($diagnostic['expected_role']);
        $this->assertNull($diagnostic['object']);
        $this->assertStringNotContainsString('RF_UNKNOWN_P0001', GuardedMigrationDiagnostic::format($diagnostic));
    }

    public function test_membership_role_message_without_p0001_does_not_select_a_migration_substep(): void
    {
        $pdo = new PDOException('SQLSTATE[42501] ERROR: Membership-role privilege postcondition failed');
        $pdo->errorInfo = ['42501', 0, 'insufficient privilege'];
        $diagnostic = GuardedMigrationDiagnostic::classify('tenant_rls_migration', 1, $pdo);

        $this->assertSame('permission_denied', $diagnostic['category']);
        $this->assertNull($diagnostic['substep']);
        $this->assertNull($diagnostic['expected_role']);
        $this->assertNull($diagnostic['object']);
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
