#!/usr/bin/env bash
set +x
set -euo pipefail

# Owner-run RF-003 verification. Every PostgreSQL command is pinned to the
# disposable riceflow_test database and refuses URL/configuration overrides.
cd "$(dirname "${BASH_SOURCE[0]}")/.."

runtime_only=false
if [[ "${1:-}" == '--runtime-only' && $# -eq 1 ]]; then
    runtime_only=true
elif [[ $# -ne 0 ]]; then
    echo 'Usage: verify-rf003-test.sh [--runtime-only]' >&2
    exit 2
fi

expected_branch='feat/initial-app-setup'
accepted_baseline='02aa81c001140bcc40b7ed029424cce09a22f82d'
repository_root="$(git -C .. rev-parse --show-toplevel)"
actual_branch="$(git -C "$repository_root" branch --show-current)"
actual_head="$(git -C "$repository_root" rev-parse HEAD)"

if [[ "$actual_branch" != "$expected_branch" ]]; then
    echo "Refusing verification on branch '$actual_branch'; expected '$expected_branch'." >&2
    exit 2
fi
if ! git -C "$repository_root" merge-base --is-ancestor "$accepted_baseline" HEAD; then
    echo "Refusing verification: accepted baseline $accepted_baseline is not an ancestor of HEAD." >&2
    exit 2
fi
if ! git -C "$repository_root" diff --check HEAD; then
    echo 'Refusing verification because git diff --check failed.' >&2
    exit 2
fi
printf 'Verified branch %s at %s with accepted baseline %s.\n' "$actual_branch" "$actual_head" "$accepted_baseline"

required_commands=(git psql php dart flutter)
required_paths=(vendor/bin/pint vendor/bin/phpunit ../mobile/pubspec.yaml .env.testing bin/rf003-runtime-preflight.php bin/load-rf003-test-context-credentials.php bin/rf003-parse-context.sh)
if "$runtime_only"; then
    required_paths+=(public/build/manifest.json)
else
    required_commands+=(npm)
    required_paths+=(node_modules)
fi
for required_command in "${required_commands[@]}"; do
    if ! command -v "$required_command" >/dev/null 2>&1; then
        echo "Required verification command is unavailable: $required_command" >&2
        exit 2
    fi
done
for required_path in "${required_paths[@]}"; do
    if [[ ! -e "$required_path" ]]; then
        echo "Required verification prerequisite is missing: $required_path" >&2
        exit 2
    fi
done

# Initialize every secret variable before reading or exporting it.
runtime_password=''
authentication_password=''
migration_password=''
signing_key_id=''
signing_key=''

read -r -s -p 'Password for database role riceflow_test_migrator: ' migration_password </dev/tty
printf '\n' >/dev/tty
read -r -s -p 'Password for database role riceflow_test_app: ' runtime_password </dev/tty
printf '\n' >/dev/tty
read -r -s -p 'Password for database role riceflow_test_auth: ' authentication_password </dev/tty
printf '\n' >/dev/tty

if [[ -z "$migration_password" || -z "$runtime_password" || -z "$authentication_password" ]]; then
    echo 'All three guarded test database passwords are required.' >&2
    exit 2
fi

credential_directory="$HOME/.config/riceflow/testing"
if [[ -L "$HOME/.config" || -L "$HOME/.config/riceflow" || -L "$credential_directory" || ! -d "$credential_directory" ]]; then
    echo 'Protected tenant-context credential directory is missing or unsafe.' >&2
    exit 2
fi
credential_output="$(php bin/load-rf003-test-context-credentials.php)" || {
    echo 'Protected tenant-context credential loading failed.' >&2
    exit 2
}
source ./bin/rf003-parse-context.sh
if ! rf003_parse_context; then
    unset credential_output signing_key_id signing_key
    echo 'Protected tenant-context credential parsing failed.' >&2
    exit 2
fi
unset credential_output

export APP_ENV=testing
export APP_CONFIG_CACHE=/dev/null/riceflow-r5-config.php
export APP_DEBUG=false APP_MAINTENANCE_DRIVER=file LOG_CHANNEL='"null"'
export DB_CONNECTION=pgsql DB_HOST=127.0.0.1 DB_PORT=5432 DB_DATABASE=riceflow_test
export DB_USERNAME=riceflow_test_app DB_PASSWORD="$runtime_password" DB_URL='' DB_CHARSET=utf8 DB_SSLMODE=prefer
export RICEFLOW_AUTH_DB_HOST=127.0.0.1 RICEFLOW_AUTH_DB_PORT=5432
export RICEFLOW_AUTH_DB_DATABASE=riceflow_test RICEFLOW_AUTH_DB_USERNAME=riceflow_test_auth
export RICEFLOW_AUTH_DB_PASSWORD="$authentication_password" RICEFLOW_AUTH_DB_URL='' RICEFLOW_AUTH_DB_SSLMODE=prefer
export RICEFLOW_TEST_MIGRATION_HOST=127.0.0.1 RICEFLOW_TEST_MIGRATION_PORT=5432
export RICEFLOW_TEST_MIGRATION_DATABASE=riceflow_test
export RICEFLOW_TEST_MIGRATION_USERNAME=riceflow_test_migrator
export RICEFLOW_TEST_MIGRATION_PASSWORD="$migration_password" RICEFLOW_TEST_MIGRATION_URL=''

unset PGHOSTADDR PGSERVICE PGSERVICEFILE PGOPTIONS
export PGHOST=127.0.0.1 PGPORT=5432 PGDATABASE=riceflow_test
export PGUSER=riceflow_test_migrator PGPASSWORD="$migration_password"

previous_rls_migrations_missing="$(psql -X -v ON_ERROR_STOP=1 -At -h 127.0.0.1 -p 5432 -U riceflow_test_migrator -d riceflow_test <<'SQL'
WITH required(migration) AS (VALUES
  ('2026_12_22_000001_enable_trusted_tenant_rls'),
  ('2026_12_24_000001_add_token_write_functions'),
  ('2026_12_24_000002_restrict_token_sequence')
)
SELECT coalesce(string_agg(required.migration, ',' ORDER BY required.migration), '')
FROM required
WHERE NOT EXISTS (SELECT 1 FROM public.migrations m WHERE m.migration = required.migration);
SQL
)"
if [[ -n "$previous_rls_migrations_missing" ]]; then
    echo "Refusing RF-003 retry because prerequisite tenant migrations are unapplied: $previous_rls_migrations_missing" >&2
    exit 2
fi

read_r5_migration_state() {
    psql -X -v ON_ERROR_STOP=1 -At -h 127.0.0.1 -p 5432 -U riceflow_test_migrator -d riceflow_test <<'SQL'
WITH facts AS (
  SELECT current_database() AS database_name,
         current_user AS active_role,
         session_user AS login_role,
         host(inet_server_addr()) AS server_host,
         inet_server_port() AS server_port,
         to_regclass('public.migrations') IS NOT NULL AS migration_table_exists,
         EXISTS (SELECT 1 FROM public.migrations
           WHERE migration = '2026_12_25_000001_add_membership_roles_and_audit') AS migration_recorded,
         to_regclass('public.business_membership_roles') AS role_table,
         to_regclass('public.authorization_audits') AS audit_table,
         to_regclass('public.authorization_audits_id_seq') AS audit_sequence,
         to_regclass('public.business_membership_roles_lookup_idx') AS role_index,
         to_regclass('public.authorization_audits_business_time_idx') AS audit_index,
         EXISTS (SELECT 1 FROM pg_constraint
           WHERE conrelid = 'public.business_memberships'::regclass
             AND conname = 'business_memberships_business_id_id_unique') AS parent_key_exists,
         EXISTS (SELECT 1 FROM pg_policy
           WHERE polrelid = 'public.business_memberships'::regclass
             AND polname = 'business_memberships_trusted_verifier_read') AS membership_policy_exists,
         (SELECT count(*) = 4 FROM pg_proc WHERE oid IN (
           to_regprocedure('riceflow_private.effective_business_roles(bigint,bigint)'),
           to_regprocedure('riceflow_private.assign_business_role(bigint,bigint,text)'),
           to_regprocedure('riceflow_private.revoke_business_role(bigint,bigint,text)'),
           to_regprocedure('riceflow_private.context_allows(bigint,text)')
         )) AS role_functions_exist,
         (SELECT count(*) = 25 FROM pg_constraint WHERE conrelid IN (
           to_regclass('public.business_membership_roles'),
           to_regclass('public.authorization_audits'),
           'public.business_memberships'::regclass
         ) AND conname IN (
           'business_memberships_business_id_id_unique',
           'authorization_audits_action_not_null',
           'business_membership_roles_role_check', 'business_membership_roles_assignment_source_check',
           'business_membership_roles_check', 'business_membership_roles_pkey',
           'business_membership_roles_business_id_membership_id_fkey',
           'authorization_audits_role_check', 'authorization_audits_action_check',
           'authorization_audits_assignment_source_not_null', 'authorization_audits_business_id_not_null',
           'authorization_audits_id_not_null', 'authorization_audits_occurred_at_not_null',
           'authorization_audits_role_not_null', 'authorization_audits_target_membership_id_not_null',
           'authorization_audits_assignment_source_check', 'authorization_audits_check',
           'authorization_audits_pkey', 'authorization_audits_business_id_target_membership_id_fkey',
           'authorization_audits_business_id_actor_membership_id_fkey',
           'business_membership_roles_assigned_at_not_null',
           'business_membership_roles_assignment_source_not_null',
           'business_membership_roles_business_id_not_null',
           'business_membership_roles_membership_id_not_null',
           'business_membership_roles_role_not_null'
         )) AS role_constraints_exist,
         (SELECT count(*) = 2 FROM pg_policy WHERE polrelid IN (
           to_regclass('public.business_membership_roles'), to_regclass('public.authorization_audits')
         )) AS role_policies_exist,
         (SELECT count(*) = 2 FROM pg_class WHERE oid IN (
           to_regclass('public.business_membership_roles'), to_regclass('public.authorization_audits')
         ) AND relrowsecurity AND relforcerowsecurity) AS role_rls_forced
)
SELECT CASE
  WHEN database_name <> 'riceflow_test' OR active_role <> 'riceflow_test_migrator'
    OR login_role <> 'riceflow_test_migrator' OR server_host <> '127.0.0.1' OR server_port <> 5432
    THEN 'identity-error'
  WHEN NOT migration_table_exists THEN 'baseline-missing'
  WHEN migration_recorded AND role_table IS NOT NULL AND audit_table IS NOT NULL
    AND audit_sequence IS NOT NULL AND role_index IS NOT NULL AND audit_index IS NOT NULL
    AND parent_key_exists AND membership_policy_exists AND role_functions_exist
    AND role_constraints_exist AND role_policies_exist AND role_rls_forced THEN 'applied'
  WHEN NOT migration_recorded AND role_table IS NULL AND audit_table IS NULL
    AND audit_sequence IS NULL AND role_index IS NULL AND audit_index IS NULL
    AND NOT parent_key_exists AND NOT membership_policy_exists
    AND to_regprocedure('riceflow_private.effective_business_roles(bigint,bigint)') IS NULL
    AND to_regprocedure('riceflow_private.assign_business_role(bigint,bigint,text)') IS NULL
    AND to_regprocedure('riceflow_private.revoke_business_role(bigint,bigint,text)') IS NULL THEN 'unapplied'
  ELSE 'partial'
END
FROM facts;
SQL
}

echo 'Checking guarded RF-003 migration state...'
psql -X -v ON_ERROR_STOP=1 -h 127.0.0.1 -p 5432 -U riceflow_test_migrator -d riceflow_test <<'SQL'
DO $$ BEGIN
  IF current_database() <> 'riceflow_test' OR current_user <> 'riceflow_test_migrator'
     OR session_user <> 'riceflow_test_migrator' OR host(inet_server_addr()) <> '127.0.0.1'
     OR inet_server_port() <> 5432 THEN
    RAISE EXCEPTION 'Unexpected guarded test database identity';
  END IF;
  IF current_setting('server_version_num')::integer < 180000
     OR current_setting('server_version_num')::integer >= 190000 THEN
    RAISE EXCEPTION 'Guarded verifier requires PostgreSQL 18';
  END IF;
END $$;
SQL

 migration_state="$(read_r5_migration_state)"

case "$migration_state" in
    unapplied)
        if "$runtime_only"; then
            echo 'Runtime verification requires RF-003 to be already applied.' >&2
            exit 2
        fi
        echo 'RF-003 membership-role migration is unapplied; applying it once.'
        if DB_CONNECTION=riceflow_blocked_bootstrap php bin/riceflow-test-migrations.php migrate-rls; then
            :
        else
            migration_exit_code=$?
            post_failure_state="$(read_r5_migration_state)"
            case "$post_failure_state" in
                unapplied)
                    echo 'Migration failed; read-only state inspection confirms RF-003 objects and migration record are absent. A later explicit run may retry.' >&2
                    ;;
                applied)
                    echo 'Migration command failed, but read-only state inspection finds the complete RF-003 migration. Do not retry; a later run will verify only.' >&2
                    ;;
                *)
                    echo "Migration failed and state inspection found '$post_failure_state'; refusing retry because state is partial or invalid." >&2
                    ;;
            esac
            exit "$migration_exit_code"
        fi
        ;;
    applied)
        echo 'RF-003 membership-role migration is already applied; continuing verification only.'
        ;;
    *)
        echo "Refusing inconsistent RF-003 migration state: $migration_state" >&2
        exit 2
        ;;
esac

post_migration_state="$(read_r5_migration_state)"
if [[ "$post_migration_state" != 'applied' ]]; then
    echo "RF-003 migration did not finish in a complete applied state: $post_migration_state" >&2
    exit 1
fi

echo 'Verifying role ownership, grants, RLS, constraints, and legacy-owner backfill...'
psql -X -v ON_ERROR_STOP=1 -h 127.0.0.1 -p 5432 -U riceflow_test_migrator -d riceflow_test <<'SQL'
BEGIN READ ONLY;
DO $$
DECLARE owner_oid oid := 'riceflow_test_rls_owner'::regrole;
        app_oid oid := 'riceflow_test_app'::regrole;
        migration_oid oid := 'riceflow_test_migrator'::regrole;
        role_table oid := 'public.business_membership_roles'::regclass;
        audit_table oid := 'public.authorization_audits'::regclass;
        audit_sequence oid := 'public.authorization_audits_id_seq'::regclass;
        expected_constraint_names text[] := ARRAY[
          'authorization_audits_action_check',
          'authorization_audits_action_not_null',
          'authorization_audits_assignment_source_check',
          'authorization_audits_assignment_source_not_null',
          'authorization_audits_business_id_actor_membership_id_fkey',
          'authorization_audits_business_id_not_null',
          'authorization_audits_business_id_target_membership_id_fkey',
          'authorization_audits_check',
          'authorization_audits_id_not_null',
          'authorization_audits_occurred_at_not_null',
          'authorization_audits_pkey',
          'authorization_audits_role_check',
          'authorization_audits_role_not_null',
          'authorization_audits_target_membership_id_not_null',
          'business_membership_roles_assigned_at_not_null',
          'business_membership_roles_assignment_source_check',
          'business_membership_roles_assignment_source_not_null',
          'business_membership_roles_business_id_membership_id_fkey',
          'business_membership_roles_business_id_not_null',
          'business_membership_roles_check',
          'business_membership_roles_membership_id_not_null',
          'business_membership_roles_pkey',
          'business_membership_roles_role_check',
          'business_membership_roles_role_not_null',
          'business_memberships_business_id_id_unique'
        ];
        actual_constraint_names text[];
BEGIN
  IF current_database() <> 'riceflow_test' OR current_user <> 'riceflow_test_migrator'
     OR session_user <> 'riceflow_test_migrator' OR host(inet_server_addr()) <> '127.0.0.1'
     OR inet_server_port() <> 5432 THEN
    RAISE EXCEPTION 'Unexpected guarded test database identity';
  END IF;
  IF (SELECT relowner FROM pg_class WHERE oid = role_table) <> owner_oid
     OR (SELECT relowner FROM pg_class WHERE oid = audit_table) <> owner_oid
     OR (SELECT relowner FROM pg_class WHERE oid = audit_sequence) <> owner_oid
     OR (SELECT relowner FROM pg_class WHERE oid = 'public.business_memberships'::regclass) <> migration_oid THEN
    RAISE EXCEPTION 'Membership or audit object ownership differs from the approved identities';
  END IF;
  IF (SELECT rolcanlogin OR rolsuper OR rolbypassrls OR rolcreaterole OR rolcreatedb OR rolreplication OR rolinherit
      FROM pg_roles WHERE oid = owner_oid)
     OR NOT pg_has_role(migration_oid, owner_oid, 'SET')
     OR (SELECT count(*) FROM pg_auth_members WHERE member = migration_oid) <> 1
     OR (SELECT count(*) FROM pg_auth_members WHERE roleid = owner_oid) <> 1
     OR NOT (SELECT set_option AND NOT inherit_option AND NOT admin_option
             FROM pg_auth_members WHERE member = migration_oid AND roleid = owner_oid) THEN
    RAISE EXCEPTION 'Test-only helper role is not isolated to its guarded migration identity';
  END IF;
  IF NOT (SELECT relrowsecurity AND relforcerowsecurity FROM pg_class WHERE oid = role_table)
     OR NOT (SELECT relrowsecurity AND relforcerowsecurity FROM pg_class WHERE oid = audit_table)
     OR (SELECT count(*) FROM pg_policy WHERE polrelid IN (role_table, audit_table)) <> 2
     OR NOT EXISTS (SELECT 1 FROM pg_policy WHERE polrelid = role_table
       AND polname = 'membership_roles_owner_access' AND polroles = ARRAY[owner_oid]::oid[] AND polcmd = '*'
       AND pg_get_expr(polqual, polrelid) = 'true' AND pg_get_expr(polwithcheck, polrelid) = 'true')
     OR NOT EXISTS (SELECT 1 FROM pg_policy WHERE polrelid = audit_table
       AND polname = 'authorization_audits_owner_access' AND polroles = ARRAY[owner_oid]::oid[] AND polcmd = '*'
       AND pg_get_expr(polqual, polrelid) = 'true' AND pg_get_expr(polwithcheck, polrelid) = 'true')
     OR has_any_column_privilege(app_oid, role_table, 'SELECT')
     OR has_any_column_privilege(app_oid, role_table, 'INSERT')
     OR has_any_column_privilege(app_oid, role_table, 'UPDATE')
     OR has_any_column_privilege(app_oid, role_table, 'REFERENCES')
     OR has_table_privilege(app_oid, role_table, 'DELETE')
     OR has_table_privilege(app_oid, role_table, 'TRUNCATE')
     OR has_table_privilege(app_oid, role_table, 'TRIGGER')
     OR has_any_column_privilege(app_oid, audit_table, 'SELECT')
     OR has_any_column_privilege(app_oid, audit_table, 'INSERT')
     OR has_any_column_privilege(app_oid, audit_table, 'UPDATE')
     OR has_any_column_privilege(app_oid, audit_table, 'REFERENCES')
     OR has_table_privilege(app_oid, audit_table, 'DELETE')
     OR has_table_privilege(app_oid, audit_table, 'TRUNCATE')
     OR has_table_privilege(app_oid, audit_table, 'TRIGGER')
     OR has_sequence_privilege(app_oid, audit_sequence, 'USAGE')
     OR has_sequence_privilege(app_oid, audit_sequence, 'SELECT')
     OR has_sequence_privilege(app_oid, audit_sequence, 'UPDATE')
     OR has_any_column_privilege(owner_oid, 'public.business_memberships', 'UPDATE')
     OR has_column_privilege(owner_oid, 'public.business_memberships', 'business_id', 'REFERENCES')
     OR has_column_privilege(owner_oid, 'public.business_memberships', 'id', 'REFERENCES')
     OR NOT has_table_privilege(owner_oid, audit_table, 'SELECT') THEN
    RAISE EXCEPTION 'Membership or audit privilege and RLS boundaries failed';
  END IF;
  IF NOT has_function_privilege(app_oid, 'riceflow_private.assign_business_role(bigint,bigint,text)', 'EXECUTE')
     OR NOT has_function_privilege(app_oid, 'riceflow_private.revoke_business_role(bigint,bigint,text)', 'EXECUTE')
     OR NOT has_function_privilege(app_oid, 'riceflow_private.effective_business_roles(bigint,bigint)', 'EXECUTE')
     OR NOT has_function_privilege(app_oid, 'riceflow_private.context_allows(bigint,text)', 'EXECUTE')
     OR EXISTS (
       SELECT 1 FROM pg_proc p
       CROSS JOIN LATERAL aclexplode(coalesce(p.proacl, acldefault('f', p.proowner))) acl
       WHERE p.oid IN (
         'riceflow_private.effective_business_roles(bigint,bigint)'::regprocedure,
         'riceflow_private.assign_business_role(bigint,bigint,text)'::regprocedure,
         'riceflow_private.revoke_business_role(bigint,bigint,text)'::regprocedure,
         'riceflow_private.context_allows(bigint,text)'::regprocedure
       ) AND (acl.grantee = 0 OR acl.grantee NOT IN (owner_oid, app_oid) OR acl.privilege_type <> 'EXECUTE')
     ) OR EXISTS (
       SELECT 1 FROM pg_proc p
       WHERE p.oid IN (
         'riceflow_private.effective_business_roles(bigint,bigint)'::regprocedure,
         'riceflow_private.assign_business_role(bigint,bigint,text)'::regprocedure,
         'riceflow_private.revoke_business_role(bigint,bigint,text)'::regprocedure,
         'riceflow_private.context_allows(bigint,text)'::regprocedure
       ) AND (p.proowner <> owner_oid OR NOT p.prosecdef
         OR p.proconfig IS DISTINCT FROM ARRAY['search_path=pg_catalog, riceflow_private, pg_temp']::text[])
     ) THEN
    RAISE EXCEPTION 'Role mutation function privileges are not restricted as expected';
  END IF;
  IF current_setting('server_version_num')::integer < 180000
     OR current_setting('server_version_num')::integer >= 190000 THEN
    RAISE EXCEPTION 'Guarded verifier expects PostgreSQL 18 catalog behavior';
  END IF;
  SELECT array_agg(conname::text ORDER BY conname::text COLLATE "C")
  INTO actual_constraint_names
  FROM pg_constraint WHERE conrelid IN (role_table, audit_table, 'public.business_memberships'::regclass)
    AND (conrelid <> 'public.business_memberships'::regclass OR conname = 'business_memberships_business_id_id_unique');
  IF actual_constraint_names IS DISTINCT FROM expected_constraint_names THEN
    RAISE EXCEPTION 'Role or audit constraint names differ from the exact expected set: %', actual_constraint_names;
  END IF;
  IF EXISTS (SELECT 1 FROM pg_constraint
    WHERE conrelid IN (role_table, audit_table, 'public.business_memberships'::regclass)
      AND (conrelid <> 'public.business_memberships'::regclass OR conname = 'business_memberships_business_id_id_unique')
      AND (NOT convalidated OR NOT conenforced OR condeferrable OR condeferred OR conperiod)) THEN
    RAISE EXCEPTION 'Role, audit, or parent-key constraints are unvalidated, unenforced, or deferrable';
  END IF;
  IF (SELECT contype FROM pg_constraint WHERE conname = 'business_memberships_business_id_id_unique'
        AND conrelid = 'public.business_memberships'::regclass) <> 'u'
     OR (SELECT contype FROM pg_constraint WHERE conname = 'business_membership_roles_pkey' AND conrelid = role_table) <> 'p'
     OR (SELECT contype FROM pg_constraint WHERE conname = 'authorization_audits_pkey' AND conrelid = audit_table) <> 'p'
     OR EXISTS (SELECT 1 FROM pg_constraint WHERE conrelid IN (role_table, audit_table) AND conname IN (
       'business_membership_roles_business_id_membership_id_fkey',
       'authorization_audits_business_id_target_membership_id_fkey',
       'authorization_audits_business_id_actor_membership_id_fkey'
     ) AND contype <> 'f')
     OR EXISTS (SELECT 1 FROM pg_constraint WHERE conrelid IN (role_table, audit_table) AND conname IN (
       'business_membership_roles_role_check', 'business_membership_roles_assignment_source_check',
       'business_membership_roles_check', 'authorization_audits_role_check',
       'authorization_audits_action_check', 'authorization_audits_assignment_source_check',
       'authorization_audits_check'
     ) AND contype <> 'c')
     OR EXISTS (SELECT 1 FROM pg_constraint WHERE conrelid IN (role_table, audit_table)
       AND conname IN (
         'business_membership_roles_assigned_at_not_null',
         'business_membership_roles_assignment_source_not_null',
         'business_membership_roles_business_id_not_null',
         'business_membership_roles_membership_id_not_null',
         'business_membership_roles_role_not_null',
         'authorization_audits_action_not_null',
         'authorization_audits_assignment_source_not_null',
         'authorization_audits_business_id_not_null',
         'authorization_audits_id_not_null',
         'authorization_audits_occurred_at_not_null',
         'authorization_audits_role_not_null',
         'authorization_audits_target_membership_id_not_null'
       ) AND contype <> 'n') THEN
    RAISE EXCEPTION 'Role or audit constraint kinds differ from the approved schema';
  END IF;
  IF EXISTS (
    SELECT 1
    FROM (VALUES
      (role_table, 'business_id'::name, 'business_membership_roles_business_id_not_null'::name),
      (role_table, 'membership_id'::name, 'business_membership_roles_membership_id_not_null'::name),
      (role_table, 'role'::name, 'business_membership_roles_role_not_null'::name),
      (role_table, 'assigned_at'::name, 'business_membership_roles_assigned_at_not_null'::name),
      (role_table, 'assignment_source'::name, 'business_membership_roles_assignment_source_not_null'::name),
      (audit_table, 'business_id'::name, 'authorization_audits_business_id_not_null'::name),
      (audit_table, 'target_membership_id'::name, 'authorization_audits_target_membership_id_not_null'::name),
      (audit_table, 'role'::name, 'authorization_audits_role_not_null'::name),
      (audit_table, 'action'::name, 'authorization_audits_action_not_null'::name),
      (audit_table, 'assignment_source'::name, 'authorization_audits_assignment_source_not_null'::name),
      (audit_table, 'occurred_at'::name, 'authorization_audits_occurred_at_not_null'::name),
      (audit_table, 'id'::name, 'authorization_audits_id_not_null'::name)
    ) AS expected_not_null(relid, column_name, constraint_name)
    LEFT JOIN pg_attribute a ON a.attrelid = expected_not_null.relid
      AND a.attname = expected_not_null.column_name AND NOT a.attisdropped
    LEFT JOIN pg_constraint c ON c.conrelid = expected_not_null.relid
      AND c.conname = expected_not_null.constraint_name
    WHERE a.attnum IS NULL OR NOT a.attnotnull OR c.oid IS NULL OR c.contype <> 'n'
      OR NOT c.convalidated OR NOT c.conenforced OR c.condeferrable OR c.condeferred
      OR c.conkey IS DISTINCT FROM ARRAY[a.attnum]::smallint[]
  ) OR (SELECT attnotnull FROM pg_attribute
        WHERE attrelid = audit_table AND attname = 'actor_membership_id' AND NOT attisdropped) IS DISTINCT FROM false
    OR (SELECT attnotnull FROM pg_attribute
        WHERE attrelid = 'public.business_memberships'::regclass AND attname = 'business_id' AND NOT attisdropped) IS DISTINCT FROM true
    OR (SELECT attnotnull FROM pg_attribute
        WHERE attrelid = 'public.business_memberships'::regclass AND attname = 'id' AND NOT attisdropped) IS DISTINCT FROM true THEN
    RAISE EXCEPTION 'Role or audit NOT NULL constraints and column nullability differ from the approved schema';
  END IF;
  IF EXISTS (SELECT 1 FROM pg_constraint c
      WHERE c.conname = 'business_memberships_business_id_id_unique'
        AND c.conrelid = 'public.business_memberships'::regclass
        AND ARRAY(SELECT a.attname FROM unnest(c.conkey) WITH ORDINALITY k(attnum, ord)
                  JOIN pg_attribute a ON a.attrelid = c.conrelid AND a.attnum = k.attnum ORDER BY k.ord)
            IS DISTINCT FROM ARRAY['business_id', 'id']::name[])
     OR EXISTS (SELECT 1 FROM pg_constraint c
      WHERE c.conname = 'business_membership_roles_pkey' AND c.conrelid = role_table
        AND ARRAY(SELECT a.attname FROM unnest(c.conkey) WITH ORDINALITY k(attnum, ord)
                  JOIN pg_attribute a ON a.attrelid = c.conrelid AND a.attnum = k.attnum ORDER BY k.ord)
            IS DISTINCT FROM ARRAY['business_id', 'membership_id', 'role']::name[])
     OR EXISTS (SELECT 1 FROM pg_constraint c
      WHERE c.conname = 'authorization_audits_pkey' AND c.conrelid = audit_table
        AND ARRAY(SELECT a.attname FROM unnest(c.conkey) WITH ORDINALITY k(attnum, ord)
                  JOIN pg_attribute a ON a.attrelid = c.conrelid AND a.attnum = k.attnum ORDER BY k.ord)
            IS DISTINCT FROM ARRAY['id']::name[])
     OR EXISTS (SELECT 1 FROM pg_constraint c
      WHERE c.conrelid IN (role_table, audit_table) AND c.conname IN (
        'business_membership_roles_business_id_membership_id_fkey',
        'authorization_audits_business_id_target_membership_id_fkey',
        'authorization_audits_business_id_actor_membership_id_fkey'
      ) AND (c.confrelid <> 'public.business_memberships'::regclass OR c.confdeltype <> 'r'
        OR c.conrelid <> CASE c.conname
          WHEN 'business_membership_roles_business_id_membership_id_fkey' THEN role_table ELSE audit_table END
        OR c.confupdtype <> 'a' OR c.confmatchtype <> 's'
        OR ARRAY(SELECT a.attname FROM unnest(c.conkey) WITH ORDINALITY k(attnum, ord)
                 JOIN pg_attribute a ON a.attrelid = c.conrelid AND a.attnum = k.attnum ORDER BY k.ord)
           IS DISTINCT FROM CASE c.conname
             WHEN 'business_membership_roles_business_id_membership_id_fkey' THEN ARRAY['business_id', 'membership_id']::name[]
             WHEN 'authorization_audits_business_id_target_membership_id_fkey' THEN ARRAY['business_id', 'target_membership_id']::name[]
             ELSE ARRAY['business_id', 'actor_membership_id']::name[] END
        OR ARRAY(SELECT a.attname FROM unnest(c.confkey) WITH ORDINALITY k(attnum, ord)
                 JOIN pg_attribute a ON a.attrelid = c.confrelid AND a.attnum = k.attnum ORDER BY k.ord)
           IS DISTINCT FROM ARRAY['business_id', 'id']::name[])) THEN
    RAISE EXCEPTION 'Role or audit key columns, references, or delete actions differ from the approved schema';
  END IF;
  IF EXISTS (
    SELECT 1
    FROM (VALUES
      (audit_table, 'authorization_audits_action_check', 'CHECK (((action)::text = ANY ((ARRAY[''assigned''::character varying, ''revoked''::character varying])::text[])))'),
      (audit_table, 'authorization_audits_assignment_source_check', 'CHECK (((assignment_source)::text = ANY ((ARRAY[''migration''::character varying, ''authorized''::character varying])::text[])))'),
      (audit_table, 'authorization_audits_check', 'CHECK (((((assignment_source)::text = ''migration''::text) AND (actor_membership_id IS NULL) AND ((role)::text = ''owner''::text) AND ((action)::text = ''assigned''::text)) OR (((assignment_source)::text = ''authorized''::text) AND (actor_membership_id IS NOT NULL))))'),
      (audit_table, 'authorization_audits_role_check', 'CHECK (((role)::text = ANY ((ARRAY[''owner''::character varying, ''inventory_staff''::character varying, ''cashier''::character varying])::text[])))'),
      (role_table, 'business_membership_roles_assignment_source_check', 'CHECK (((assignment_source)::text = ANY ((ARRAY[''migration''::character varying, ''authorized''::character varying])::text[])))'),
      (role_table, 'business_membership_roles_check', 'CHECK ((((assignment_source)::text <> ''migration''::text) OR ((role)::text = ''owner''::text)))'),
      (role_table, 'business_membership_roles_role_check', 'CHECK (((role)::text = ANY ((ARRAY[''owner''::character varying, ''inventory_staff''::character varying, ''cashier''::character varying])::text[])))')
    ) AS expected(relid, constraint_name, definition)
    LEFT JOIN pg_constraint c ON c.conrelid = expected.relid AND c.conname = expected.constraint_name
    WHERE c.oid IS NULL OR c.contype <> 'c' OR NOT c.convalidated OR NOT c.conenforced
       OR pg_get_constraintdef(c.oid, false) IS DISTINCT FROM expected.definition
  ) THEN
    RAISE EXCEPTION 'PostgreSQL 18 role or audit CHECK definitions differ from the approved schema';
  END IF;

END $$;
SET LOCAL ROLE riceflow_test_rls_owner;
DO $$
DECLARE
  missing_owner_assignments bigint;
  missing_owner_events bigint;
BEGIN
  IF current_database() <> 'riceflow_test' OR current_user <> 'riceflow_test_rls_owner'
     OR session_user <> 'riceflow_test_migrator' THEN
    RAISE EXCEPTION 'Unexpected test-only audit verification identity';
  END IF;
  IF NOT has_table_privilege(current_user, 'public.business_memberships', 'SELECT')
     OR NOT EXISTS (
       SELECT 1 FROM pg_class WHERE oid = 'public.business_memberships'::regclass
         AND relrowsecurity AND relforcerowsecurity
     )
     OR NOT EXISTS (
       SELECT 1 FROM pg_policy
       WHERE polrelid = 'public.business_memberships'::regclass
         AND polname = 'business_memberships_trusted_verifier_read'
         AND polcmd = 'r' AND polpermissive
         AND polroles = ARRAY[current_user::regrole::oid]
         AND pg_get_expr(polqual, polrelid, false) = 'true'
         AND polwithcheck IS NULL
     )
     OR EXISTS (
       SELECT 1 FROM pg_policy p
       CROSS JOIN LATERAL unnest(p.polroles) AS roles(role_oid)
       WHERE p.polrelid = 'public.business_memberships'::regclass
         AND p.polcmd IN ('r', '*') AND NOT p.polpermissive
         AND CASE WHEN roles.role_oid = 0 THEN true
                  ELSE pg_has_role(current_user::regrole::oid, roles.role_oid, 'USAGE') END
     ) THEN
    RAISE EXCEPTION 'Guarded helper cannot establish full legacy membership visibility';
  END IF;
  SELECT count(*) INTO missing_owner_assignments
  FROM public.business_memberships m
  WHERE m.status = 'active' AND m.role = 'owner'
    AND NOT EXISTS (SELECT 1 FROM public.business_membership_roles r
      WHERE r.business_id = m.business_id AND r.membership_id = m.id AND r.role = 'owner'
        AND r.assignment_source = 'migration');
  SELECT count(*) INTO missing_owner_events
  FROM public.business_memberships m
  WHERE m.status = 'active' AND m.role = 'owner'
    AND NOT EXISTS (SELECT 1 FROM public.authorization_audits a
      WHERE a.business_id = m.business_id AND a.target_membership_id = m.id
        AND a.actor_membership_id IS NULL AND a.role = 'owner' AND a.action = 'assigned'
        AND a.assignment_source = 'migration');
  IF missing_owner_assignments <> 0 OR missing_owner_events <> 0 THEN
    RAISE EXCEPTION 'Active legacy-owner migration backfill is incomplete';
  END IF;
END $$;
ROLLBACK;
SQL

export PGPASSWORD="$runtime_password" PGUSER=riceflow_test_app
export RICEFLOW_TENANT_CONTEXT_KEY_ID="$signing_key_id"
export RICEFLOW_TENANT_CONTEXT_SIGNING_KEY="$signing_key"
export RICEFLOW_TENANT_CONTEXT_AUDIENCE=riceflow_test
unset signing_key_id signing_key
if "$runtime_only"; then
    echo 'Reusing existing frontend assets for runtime verification.'
else
    echo 'Building frontend assets before PHP verification...'
    # Build tools do not need the verifier's passwords or tenant signing material.
    (
        unset migration_password runtime_password authentication_password PGPASSWORD DB_PASSWORD
        unset RICEFLOW_AUTH_DB_PASSWORD RICEFLOW_TEST_MIGRATION_PASSWORD RICEFLOW_TENANT_CONTEXT_SIGNING_KEY RICEFLOW_TENANT_CONTEXT_KEY_ID
        npm run typecheck
        npm run build
    )
fi
php -d display_errors=0 -d log_errors=0 bin/rf003-runtime-preflight.php

echo 'Running PHP formatting and test suite...'
vendor/bin/pint --test
vendor/bin/phpunit --filter=test_business_discovery_returns_only_authorized_active_seller_fields --fail-on-skipped --fail-on-empty-test-suite
vendor/bin/phpunit --fail-on-skipped --fail-on-empty-test-suite

unset migration_password runtime_password authentication_password PGPASSWORD DB_PASSWORD
unset RICEFLOW_AUTH_DB_PASSWORD RICEFLOW_TEST_MIGRATION_PASSWORD RICEFLOW_TENANT_CONTEXT_SIGNING_KEY RICEFLOW_TENANT_CONTEXT_KEY_ID
echo 'Running Flutter checks from mobile...'
(cd ../mobile && dart format --output=none --set-exit-if-changed lib test tool)
(cd ../mobile && flutter analyze)
(cd ../mobile && flutter test)
(cd ../mobile && flutter build web --no-wasm-dry-run)

echo 'RF-003 guarded verification completed.'
