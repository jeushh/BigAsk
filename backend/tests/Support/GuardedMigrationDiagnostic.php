<?php

namespace Tests\Support;

use Throwable;

/** Sanitized diagnostics for the local testing migration boundary. */
final class GuardedMigrationDiagnostic
{
    private const PHASES = [
        'environment', 'configuration', 'unsupported_operation', 'bootstrap', 'source_validation', 'database_identity',
        'connection_continuity', 'foundation_migration', 'tenant_rls_migration', 'migration_command',
    ];

    private const CATEGORIES = [
        'unsupported_operation', 'invalid_environment', 'missing_configuration',
        'identity_rejected', 'connection_changed', 'source_validation_failed',
        'path_resolution_failed', 'repository_validation_failed', 'permission_denied',
        'missing_object', 'duplicate_or_inconsistent_state', 'invalid_sql',
        'verifier_prerequisite_failed', 'migration_failed', 'command_failed',
        'unexpected_framework_failure',
    ];

    private const SUBSTEPS = [
        'migration_preconditions' => ['riceflow_test_migrator', 'riceflow_test'],
        'precondition_artifacts' => ['riceflow_test_migrator', 'riceflow_private'],
        'precondition_crypto_schema' => ['riceflow_test_migrator', 'riceflow_crypto'],
        'precondition_hmac_identity' => ['riceflow_test_migrator', 'riceflow_crypto.hmac'],
        'precondition_schema_acl' => ['riceflow_test_migrator', 'public'],
        'precondition_public_acl' => ['riceflow_test_migrator', 'riceflow_test'],
        'precondition_role_graph' => ['riceflow_test_migrator', 'riceflow_test'],
        'prepare_user_access' => ['riceflow_test_migrator', 'public.users'],
        'precondition_user_access' => ['riceflow_test_migrator', 'public.users'],
        'verifier_schema_creation' => ['riceflow_test_migrator', 'riceflow_private'],
        'authorization_index_creation' => ['riceflow_test_migrator', 'public.business_memberships'],
        'verifier_key_table_creation' => ['riceflow_test_migrator', 'riceflow_private.tenant_context_keys'],
        'verifier_function_creation' => ['riceflow_test_migrator', 'riceflow_private'],
        'verifier_function_permissions' => ['riceflow_test_migrator', 'riceflow_private'],
        'verifier_temp_grants' => ['riceflow_test_migrator', 'riceflow_test'],
        'verifier_ownership_transfer' => ['riceflow_test_migrator', 'riceflow_private'],
        'verifier_data_access_grants' => ['riceflow_test_migrator', 'public.personal_access_tokens'],
        'verifier_role_switch' => ['riceflow_test_rls_owner', 'riceflow_test_rls_owner'],
        'verifier_runtime_grants' => ['riceflow_test_rls_owner', 'riceflow_private'],
        'verifier_key_access_revocation' => ['riceflow_test_rls_owner', 'riceflow_private.tenant_context_keys'],
        'verifier_privilege_cleanup' => ['riceflow_test_migrator', 'riceflow_test'],
        'businesses_rls_setup' => ['riceflow_test_migrator', 'public.businesses'],
        'memberships_rls_setup' => ['riceflow_test_migrator', 'public.business_memberships'],
        'branches_rls_setup' => ['riceflow_test_migrator', 'public.branches'],
        'products_rls_setup' => ['riceflow_test_migrator', 'public.products'],
        'suppliers_rls_setup' => ['riceflow_test_migrator', 'public.suppliers'],
        'movements_rls_setup' => ['riceflow_test_migrator', 'public.stock_movements'],
        'tokens_rls_setup' => ['riceflow_test_migrator', 'public.personal_access_tokens'],
        'rls_postconditions' => ['riceflow_test_migrator', 'riceflow_test'],
        'rls_privilege_postconditions' => ['riceflow_test_migrator', 'riceflow_test'],
        'rls_role_graph_postconditions' => ['riceflow_test_migrator', 'riceflow_test'],
        'rls_rollback_preconditions' => ['riceflow_test_migrator', 'riceflow_test'],
        'rls_rollback_data_guard' => ['riceflow_test_migrator', 'riceflow_test'],
        'rls_rollback_signing_key_guard' => ['riceflow_test_rls_owner', 'riceflow_private.tenant_context_keys'],
        'token_security_preconditions' => ['riceflow_test_migrator', 'public.personal_access_tokens'],
        'token_sequence_privilege_postconditions' => ['riceflow_test_migrator', 'public.personal_access_tokens_id_seq'],
        'membership_role_preconditions' => ['riceflow_test_migrator', 'public.business_memberships'],
        'membership_role_privilege_postconditions' => ['riceflow_test_migrator', 'public.business_membership_roles'],
        'membership_role_function_definition_postconditions' => ['riceflow_test_migrator', 'riceflow_private'],
        'membership_role_function_acl_postconditions' => ['riceflow_test_migrator', 'riceflow_private'],
        'app_business_membership_roles_select_unexpected' => ['riceflow_test_app', 'public.business_membership_roles'],
        'app_business_membership_roles_insert_unexpected' => ['riceflow_test_app', 'public.business_membership_roles'],
        'app_business_membership_roles_update_unexpected' => ['riceflow_test_app', 'public.business_membership_roles'],
        'app_business_membership_roles_delete_unexpected' => ['riceflow_test_app', 'public.business_membership_roles'],
        'app_authorization_audits_select_unexpected' => ['riceflow_test_app', 'public.authorization_audits'],
        'app_authorization_audits_insert_unexpected' => ['riceflow_test_app', 'public.authorization_audits'],
        'app_authorization_audits_update_unexpected' => ['riceflow_test_app', 'public.authorization_audits'],
        'app_authorization_audits_delete_unexpected' => ['riceflow_test_app', 'public.authorization_audits'],
        'migration_role_business_membership_roles_row_security_missing' => ['riceflow_test_migrator', 'public.business_membership_roles'],
        'migration_role_authorization_audits_row_security_missing' => ['riceflow_test_migrator', 'public.authorization_audits'],
        'migration_role_business_membership_roles_force_row_security_missing' => ['riceflow_test_migrator', 'public.business_membership_roles'],
        'migration_role_authorization_audits_force_row_security_missing' => ['riceflow_test_migrator', 'public.authorization_audits'],
        'rls_owner_database_create_unexpected' => ['riceflow_test_rls_owner', 'riceflow_test'],
        'rls_owner_public_schema_create_unexpected' => ['riceflow_test_rls_owner', 'public'],
        'rls_owner_business_memberships_update_unexpected' => ['riceflow_test_rls_owner', 'public.business_memberships'],
        'rls_owner_business_memberships_business_id_references_unexpected' => ['riceflow_test_rls_owner', 'public.business_memberships.business_id'],
        'rls_owner_business_memberships_id_references_unexpected' => ['riceflow_test_rls_owner', 'public.business_memberships.id'],
        'rls_owner_business_memberships_select_missing' => ['riceflow_test_rls_owner', 'public.business_memberships'],
        'migration_role_business_memberships_owner_mismatch' => ['riceflow_test_migrator', 'public.business_memberships'],
        'app_effective_business_roles_execute_missing' => ['riceflow_test_app', 'riceflow_private.effective_business_roles(bigint,bigint)'],
        'app_assign_business_role_execute_missing' => ['riceflow_test_app', 'riceflow_private.assign_business_role(bigint,bigint,text)'],
        'app_revoke_business_role_execute_missing' => ['riceflow_test_app', 'riceflow_private.revoke_business_role(bigint,bigint,text)'],
        'app_context_allows_execute_missing' => ['riceflow_test_app', 'riceflow_private.context_allows(bigint,text)'],
        'rls_owner_effective_business_roles_owner_unexpected' => ['riceflow_test_rls_owner', 'riceflow_private.effective_business_roles(bigint,bigint)'],
        'rls_owner_effective_business_roles_security_definer_missing' => ['riceflow_test_rls_owner', 'riceflow_private.effective_business_roles(bigint,bigint)'],
        'rls_owner_effective_business_roles_search_path_unexpected' => ['riceflow_test_rls_owner', 'riceflow_private.effective_business_roles(bigint,bigint)'],
        'rls_owner_assign_business_role_owner_unexpected' => ['riceflow_test_rls_owner', 'riceflow_private.assign_business_role(bigint,bigint,text)'],
        'rls_owner_assign_business_role_security_definer_missing' => ['riceflow_test_rls_owner', 'riceflow_private.assign_business_role(bigint,bigint,text)'],
        'rls_owner_assign_business_role_search_path_unexpected' => ['riceflow_test_rls_owner', 'riceflow_private.assign_business_role(bigint,bigint,text)'],
        'rls_owner_revoke_business_role_owner_unexpected' => ['riceflow_test_rls_owner', 'riceflow_private.revoke_business_role(bigint,bigint,text)'],
        'rls_owner_revoke_business_role_security_definer_missing' => ['riceflow_test_rls_owner', 'riceflow_private.revoke_business_role(bigint,bigint,text)'],
        'rls_owner_revoke_business_role_search_path_unexpected' => ['riceflow_test_rls_owner', 'riceflow_private.revoke_business_role(bigint,bigint,text)'],
        'rls_owner_context_allows_owner_unexpected' => ['riceflow_test_rls_owner', 'riceflow_private.context_allows(bigint,text)'],
        'rls_owner_context_allows_security_definer_missing' => ['riceflow_test_rls_owner', 'riceflow_private.context_allows(bigint,text)'],
        'rls_owner_context_allows_search_path_unexpected' => ['riceflow_test_rls_owner', 'riceflow_private.context_allows(bigint,text)'],
        'app_and_rls_owner_effective_business_roles_acl_grantee_unapproved' => ['riceflow_test_migrator', 'riceflow_private.effective_business_roles(bigint,bigint)'],
        'public_effective_business_roles_execute_unexpected' => ['PUBLIC', 'riceflow_private.effective_business_roles(bigint,bigint)'],
        'app_and_rls_owner_effective_business_roles_non_execute_privilege_unexpected' => ['riceflow_test_migrator', 'riceflow_private.effective_business_roles(bigint,bigint)'],
        'app_and_rls_owner_assign_business_role_acl_grantee_unapproved' => ['riceflow_test_migrator', 'riceflow_private.assign_business_role(bigint,bigint,text)'],
        'public_assign_business_role_execute_unexpected' => ['PUBLIC', 'riceflow_private.assign_business_role(bigint,bigint,text)'],
        'app_and_rls_owner_assign_business_role_non_execute_privilege_unexpected' => ['riceflow_test_migrator', 'riceflow_private.assign_business_role(bigint,bigint,text)'],
        'app_and_rls_owner_revoke_business_role_acl_grantee_unapproved' => ['riceflow_test_migrator', 'riceflow_private.revoke_business_role(bigint,bigint,text)'],
        'public_revoke_business_role_execute_unexpected' => ['PUBLIC', 'riceflow_private.revoke_business_role(bigint,bigint,text)'],
        'app_and_rls_owner_revoke_business_role_non_execute_privilege_unexpected' => ['riceflow_test_migrator', 'riceflow_private.revoke_business_role(bigint,bigint,text)'],
        'app_and_rls_owner_context_allows_acl_grantee_unapproved' => ['riceflow_test_migrator', 'riceflow_private.context_allows(bigint,text)'],
        'public_context_allows_execute_unexpected' => ['PUBLIC', 'riceflow_private.context_allows(bigint,text)'],
        'app_and_rls_owner_context_allows_non_execute_privilege_unexpected' => ['riceflow_test_migrator', 'riceflow_private.context_allows(bigint,text)'],
    ];

    private const EXPLICIT_FAILURES = [
        'Allowlisted RLS, migration, application, and authentication roles must exist with restricted attributes' => 'migration_preconditions',
        'Database migration identity or verifier-owner SET authority is invalid' => 'migration_preconditions',
        'Migration identity must own its target database' => 'migration_preconditions',
        'Verifier owner has pre-existing temporary CREATE privileges that cannot be safely attributed to this migration' => 'migration_preconditions',
        'Partial or pre-existing tenant RLS state is not supported' => 'precondition_artifacts',
        'pgcrypto must be provisioned in the trusted riceflow_crypto schema for the verifier owner' => 'precondition_crypto_schema',
        'Verifier is missing permission for the registered HMAC function' => 'precondition_hmac_identity',
        'PUBLIC must not have CREATE on application or verifier schemas' => 'precondition_schema_acl',
        'Untrusted roles must not be able to create objects in application or verifier schemas' => 'precondition_schema_acl',
        'PUBLIC must not have target database CONNECT, CREATE, or TEMP privileges' => 'precondition_public_acl',
        'PUBLIC must not have access to tenant or authentication tables' => 'precondition_public_acl',
        'PUBLIC must not have user-column privileges' => 'precondition_public_acl',
        'PUBLIC must not have privileges on public sequences' => 'precondition_public_acl',
        'Application and authentication roles must not create objects in public' => 'precondition_public_acl',
        'Application and authentication roles must have no direct or transitive role memberships' => 'precondition_role_graph',
        'Migration and verifier-owner memberships must match the isolated non-inheriting role-switch profile' => 'precondition_role_graph',
        'Runtime application or authentication roles must not own database objects' => 'precondition_role_graph',
        'Unexpected users table owner' => 'prepare_user_access',
        'Missing users columns' => 'prepare_user_access',
        'User-table privileges exceed the dedicated authentication profile' => 'precondition_user_access',
        'Verifier-owner role switch failed' => 'verifier_role_switch',
        'Post-migration effective privilege or ownership boundary failed' => 'rls_privilege_postconditions',
        'Post-migration role-switch graph changed unexpectedly' => 'rls_role_graph_postconditions',
        'Rollback migration identity or role-switch authority is invalid' => 'rls_rollback_preconditions',
        'Rollback verifier-owner membership graph is invalid' => 'rls_rollback_preconditions',
        'Tenant RLS rollback refused because protected data exists' => 'rls_rollback_data_guard',
        'Tenant RLS rollback refused because signing keys exist' => 'rls_rollback_signing_key_guard',
        'Token security prerequisites not satisfied' => 'token_security_preconditions',
        'Token sequence privilege boundary failed' => 'token_sequence_privilege_postconditions',
        'Membership-role migration security prerequisites are not satisfied' => 'membership_role_preconditions',
        'Membership-role privilege postcondition failed' => 'membership_role_privilege_postconditions',
        'Membership-role function owner or search_path postcondition failed' => 'membership_role_function_definition_postconditions',
        'Membership-role function ACL postcondition failed' => 'membership_role_function_acl_postconditions',
        'RF003_PRIVILEGE_ASSERT:app:business_membership_roles:SELECT:unexpected' => 'app_business_membership_roles_select_unexpected',
        'RF003_PRIVILEGE_ASSERT:app:business_membership_roles:INSERT:unexpected' => 'app_business_membership_roles_insert_unexpected',
        'RF003_PRIVILEGE_ASSERT:app:business_membership_roles:UPDATE:unexpected' => 'app_business_membership_roles_update_unexpected',
        'RF003_PRIVILEGE_ASSERT:app:business_membership_roles:DELETE:unexpected' => 'app_business_membership_roles_delete_unexpected',
        'RF003_PRIVILEGE_ASSERT:app:authorization_audits:SELECT:unexpected' => 'app_authorization_audits_select_unexpected',
        'RF003_PRIVILEGE_ASSERT:app:authorization_audits:INSERT:unexpected' => 'app_authorization_audits_insert_unexpected',
        'RF003_PRIVILEGE_ASSERT:app:authorization_audits:UPDATE:unexpected' => 'app_authorization_audits_update_unexpected',
        'RF003_PRIVILEGE_ASSERT:app:authorization_audits:DELETE:unexpected' => 'app_authorization_audits_delete_unexpected',
        'RF003_PRIVILEGE_ASSERT:business_membership_roles:row_security:missing' => 'migration_role_business_membership_roles_row_security_missing',
        'RF003_PRIVILEGE_ASSERT:authorization_audits:row_security:missing' => 'migration_role_authorization_audits_row_security_missing',
        'RF003_PRIVILEGE_ASSERT:business_membership_roles:force_row_security:missing' => 'migration_role_business_membership_roles_force_row_security_missing',
        'RF003_PRIVILEGE_ASSERT:authorization_audits:force_row_security:missing' => 'migration_role_authorization_audits_force_row_security_missing',
        'RF003_PRIVILEGE_ASSERT:rls_owner:database:CREATE:unexpected' => 'rls_owner_database_create_unexpected',
        'RF003_PRIVILEGE_ASSERT:rls_owner:public_schema:CREATE:unexpected' => 'rls_owner_public_schema_create_unexpected',
        'RF003_PRIVILEGE_ASSERT:rls_owner:business_memberships:UPDATE:unexpected' => 'rls_owner_business_memberships_update_unexpected',
        'RF003_PRIVILEGE_ASSERT:rls_owner:business_memberships.business_id:REFERENCES:unexpected' => 'rls_owner_business_memberships_business_id_references_unexpected',
        'RF003_PRIVILEGE_ASSERT:rls_owner:business_memberships.id:REFERENCES:unexpected' => 'rls_owner_business_memberships_id_references_unexpected',
        'RF003_PRIVILEGE_ASSERT:rls_owner:business_memberships:SELECT:missing' => 'rls_owner_business_memberships_select_missing',
        'RF003_PRIVILEGE_ASSERT:migration_role:business_memberships:OWNER:mismatch' => 'migration_role_business_memberships_owner_mismatch',
        'RF003_PRIVILEGE_ASSERT:app:effective_business_roles:EXECUTE:missing' => 'app_effective_business_roles_execute_missing',
        'RF003_PRIVILEGE_ASSERT:app:assign_business_role:EXECUTE:missing' => 'app_assign_business_role_execute_missing',
        'RF003_PRIVILEGE_ASSERT:app:revoke_business_role:EXECUTE:missing' => 'app_revoke_business_role_execute_missing',
        'RF003_PRIVILEGE_ASSERT:app:context_allows:EXECUTE:missing' => 'app_context_allows_execute_missing',
        'RF003_PRIVILEGE_ASSERT:rls_owner:effective_business_roles:OWNER:unexpected' => 'rls_owner_effective_business_roles_owner_unexpected',
        'RF003_PRIVILEGE_ASSERT:rls_owner:effective_business_roles:SECURITY_DEFINER:missing' => 'rls_owner_effective_business_roles_security_definer_missing',
        'RF003_PRIVILEGE_ASSERT:rls_owner:effective_business_roles:SEARCH_PATH:unexpected' => 'rls_owner_effective_business_roles_search_path_unexpected',
        'RF003_PRIVILEGE_ASSERT:rls_owner:assign_business_role:OWNER:unexpected' => 'rls_owner_assign_business_role_owner_unexpected',
        'RF003_PRIVILEGE_ASSERT:rls_owner:assign_business_role:SECURITY_DEFINER:missing' => 'rls_owner_assign_business_role_security_definer_missing',
        'RF003_PRIVILEGE_ASSERT:rls_owner:assign_business_role:SEARCH_PATH:unexpected' => 'rls_owner_assign_business_role_search_path_unexpected',
        'RF003_PRIVILEGE_ASSERT:rls_owner:revoke_business_role:OWNER:unexpected' => 'rls_owner_revoke_business_role_owner_unexpected',
        'RF003_PRIVILEGE_ASSERT:rls_owner:revoke_business_role:SECURITY_DEFINER:missing' => 'rls_owner_revoke_business_role_security_definer_missing',
        'RF003_PRIVILEGE_ASSERT:rls_owner:revoke_business_role:SEARCH_PATH:unexpected' => 'rls_owner_revoke_business_role_search_path_unexpected',
        'RF003_PRIVILEGE_ASSERT:rls_owner:context_allows:OWNER:unexpected' => 'rls_owner_context_allows_owner_unexpected',
        'RF003_PRIVILEGE_ASSERT:rls_owner:context_allows:SECURITY_DEFINER:missing' => 'rls_owner_context_allows_security_definer_missing',
        'RF003_PRIVILEGE_ASSERT:rls_owner:context_allows:SEARCH_PATH:unexpected' => 'rls_owner_context_allows_search_path_unexpected',
        'RF003_PRIVILEGE_ASSERT:app_and_rls_owner:effective_business_roles:ACL_GRANTEE:unapproved' => 'app_and_rls_owner_effective_business_roles_acl_grantee_unapproved',
        'RF003_PRIVILEGE_ASSERT:PUBLIC:effective_business_roles:EXECUTE:unexpected' => 'public_effective_business_roles_execute_unexpected',
        'RF003_PRIVILEGE_ASSERT:app_and_rls_owner:effective_business_roles:NON_EXECUTE_PRIVILEGE:unexpected' => 'app_and_rls_owner_effective_business_roles_non_execute_privilege_unexpected',
        'RF003_PRIVILEGE_ASSERT:app_and_rls_owner:assign_business_role:ACL_GRANTEE:unapproved' => 'app_and_rls_owner_assign_business_role_acl_grantee_unapproved',
        'RF003_PRIVILEGE_ASSERT:PUBLIC:assign_business_role:EXECUTE:unexpected' => 'public_assign_business_role_execute_unexpected',
        'RF003_PRIVILEGE_ASSERT:app_and_rls_owner:assign_business_role:NON_EXECUTE_PRIVILEGE:unexpected' => 'app_and_rls_owner_assign_business_role_non_execute_privilege_unexpected',
        'RF003_PRIVILEGE_ASSERT:app_and_rls_owner:revoke_business_role:ACL_GRANTEE:unapproved' => 'app_and_rls_owner_revoke_business_role_acl_grantee_unapproved',
        'RF003_PRIVILEGE_ASSERT:PUBLIC:revoke_business_role:EXECUTE:unexpected' => 'public_revoke_business_role_execute_unexpected',
        'RF003_PRIVILEGE_ASSERT:app_and_rls_owner:revoke_business_role:NON_EXECUTE_PRIVILEGE:unexpected' => 'app_and_rls_owner_revoke_business_role_non_execute_privilege_unexpected',
        'RF003_PRIVILEGE_ASSERT:app_and_rls_owner:context_allows:ACL_GRANTEE:unapproved' => 'app_and_rls_owner_context_allows_acl_grantee_unapproved',
        'RF003_PRIVILEGE_ASSERT:PUBLIC:context_allows:EXECUTE:unexpected' => 'public_context_allows_execute_unexpected',
        'RF003_PRIVILEGE_ASSERT:app_and_rls_owner:context_allows:NON_EXECUTE_PRIVILEGE:unexpected' => 'app_and_rls_owner_context_allows_non_execute_privilege_unexpected',
    ];

    private const SQLSTATE_CATEGORIES = [
        '42501' => 'permission_denied',
        '42P01' => 'missing_object',
        '42703' => 'missing_object',
        '42704' => 'missing_object',
        '3F000' => 'missing_object',
        '42P07' => 'duplicate_or_inconsistent_state',
        '42710' => 'duplicate_or_inconsistent_state',
        '23505' => 'duplicate_or_inconsistent_state',
        '42601' => 'invalid_sql',
        '42883' => 'verifier_prerequisite_failed',
        'P0001' => 'migration_failed',
    ];

    /** @return array{phase: string, substep: string|null, category: string, sqlstate: string|null, expected_role: string|null, object: string|null, exit_code: int|null} */
    public static function classify(
        string $phase,
        ?int $exitCode = null,
        ?Throwable $error = null,
        ?string $capturedOutput = null,
    ): array {
        $safePhase = in_array($phase, self::PHASES, true) ? $phase : 'migration_command';
        $sqlstate = self::findSqlstate($error, $capturedOutput);
        $substep = self::findSubstep($error, $capturedOutput, $sqlstate);
        $category = $sqlstate === null ? self::phaseCategory($safePhase) : (self::SQLSTATE_CATEGORIES[$sqlstate] ?? 'unexpected_framework_failure');

        if ($sqlstate === null && $exitCode !== null && $exitCode !== 0) {
            $category = 'command_failed';
        }

        return [
            'phase' => $safePhase,
            'substep' => $substep,
            'category' => $category,
            'sqlstate' => $sqlstate,
            'expected_role' => $substep === null ? null : self::SUBSTEPS[$substep][0],
            'object' => $substep === null ? null : self::SUBSTEPS[$substep][1],
            'exit_code' => $exitCode,
        ];
    }

    /** @param array<string, mixed> $diagnostic */
    public static function format(array $diagnostic): string
    {
        $phase = is_string($diagnostic['phase'] ?? null) && in_array($diagnostic['phase'], self::PHASES, true)
            ? $diagnostic['phase'] : 'migration_command';
        $substep = is_string($diagnostic['substep'] ?? null) && isset(self::SUBSTEPS[$diagnostic['substep']])
            ? $diagnostic['substep'] : null;
        $category = is_string($diagnostic['category'] ?? null) && in_array($diagnostic['category'], self::CATEGORIES, true)
            ? $diagnostic['category'] : 'unexpected_framework_failure';
        $sqlstate = is_string($diagnostic['sqlstate'] ?? null) && preg_match('/^[0-9A-Z]{5}$/', $diagnostic['sqlstate']) === 1
            ? $diagnostic['sqlstate'] : null;
        $exitCode = is_int($diagnostic['exit_code'] ?? null) && $diagnostic['exit_code'] !== 0
            ? $diagnostic['exit_code'] : null;

        $parts = ["phase={$phase}", "category={$category}"];
        if ($substep !== null) {
            $parts[] = "substep={$substep}";
            $parts[] = 'expected_role='.self::SUBSTEPS[$substep][0];
            $parts[] = 'object='.self::SUBSTEPS[$substep][1];
        }
        if ($sqlstate !== null) {
            $parts[] = "sqlstate={$sqlstate}";
        }
        if ($exitCode !== null) {
            $parts[] = "exit_code={$exitCode}";
        }

        return 'Guarded migration failed ('.implode(' ', $parts).'); sensitive error details were suppressed.';
    }

    private static function phaseCategory(string $phase): string
    {
        return match ($phase) {
            'environment' => 'invalid_environment',
            'configuration' => 'missing_configuration',
            'unsupported_operation' => 'unsupported_operation',
            'source_validation' => 'source_validation_failed',
            'database_identity' => 'identity_rejected',
            'connection_continuity' => 'connection_changed',
            'foundation_migration', 'tenant_rls_migration', 'migration_command' => 'migration_failed',
            default => 'unexpected_framework_failure',
        };
    }

    private static function findSqlstate(?Throwable $error, ?string $capturedOutput): ?string
    {
        $visited = [];
        while ($error !== null && ! isset($visited[spl_object_id($error)])) {
            $visited[spl_object_id($error)] = true;
            if ($error instanceof \PDOException && isset($error->errorInfo[0]) && is_string($error->errorInfo[0])
                && preg_match('/^[0-9A-Z]{5}$/', $error->errorInfo[0]) === 1) {
                return $error->errorInfo[0];
            }
            $code = (string) $error->getCode();
            if (preg_match('/^[0-9A-Z]{5}$/', $code) === 1) {
                return $code;
            }
            $error = $error->getPrevious();
        }

        if ($capturedOutput !== null && preg_match('/SQLSTATE\[([0-9A-Z]{5})\]/', $capturedOutput, $matches) === 1) {
            return $matches[1];
        }

        return null;
    }

    private static function findSubstep(?Throwable $error, ?string $capturedOutput, ?string $sqlstate): ?string
    {
        $visited = [];
        $markedSubstep = null;
        while ($error !== null && ! isset($visited[spl_object_id($error)])) {
            $visited[spl_object_id($error)] = true;
            if (preg_match('/^RF_RLS_STEP:([a-z_]+)$/', $error->getMessage(), $matches) === 1
                && isset(self::SUBSTEPS[$matches[1]])) {
                $markedSubstep ??= $matches[1];
            }
            if ($sqlstate === 'P0001' && $error instanceof \PDOException
                && isset($error->errorInfo[0], $error->errorInfo[2])
                && $error->errorInfo[0] === 'P0001' && is_string($error->errorInfo[2])) {
                foreach (self::EXPLICIT_FAILURES as $message => $substep) {
                    if (preg_match('/\AERROR:\s*'.preg_quote($message, '/').'(?=\r?\n|\z)/', $error->errorInfo[2]) === 1) {
                        return $substep;
                    }
                }
            }
            $error = $error->getPrevious();
        }

        if ($sqlstate === 'P0001' && $capturedOutput !== null) {
            foreach (self::EXPLICIT_FAILURES as $message => $substep) {
                $pattern = '/SQLSTATE\[P0001\](?:(?!\(SQL:|\(Connection:)[^\r\n]){0,512}ERROR:\s*'
                    .preg_quote($message, '/').'(?=\r?\n|[ \t]+\((?:SQL:|Connection:)|\z)/';
                if (preg_match($pattern, $capturedOutput) === 1) {
                    return $substep;
                }
            }
        }

        if ($markedSubstep !== null) {
            return $markedSubstep;
        }

        if ($capturedOutput !== null && preg_match('/RF_RLS_STEP:([a-z_]+)/', $capturedOutput, $matches) === 1
            && isset(self::SUBSTEPS[$matches[1]])) {
            return $matches[1];
        }

        return null;
    }
}
