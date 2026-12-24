#!/usr/bin/env bash
set -euo pipefail

: "${PGPASSWORD:?Migration-role CI password is required}"
: "${RICEFLOW_CI_TENANT_CONTEXT_KEY:?Ephemeral tenant context key is required}"
: "${RICEFLOW_CI_TENANT_CONTEXT_KEY_ID:?Tenant context key ID is required}"
: "${RICEFLOW_CI_TENANT_CONTEXT_AUDIENCE:?Tenant context audience is required}"
if [[ "${PGHOST:-}" != "127.0.0.1" || "${PGPORT:-}" != "5432" || "${PGDATABASE:-}" != "riceflow_test" || "${PGUSER:-}" != "riceflow_test_migrator" ]]; then
    echo "Refusing to grant privileges on an unexpected PostgreSQL target." >&2
    exit 2
fi

psql -X -v ON_ERROR_STOP=1 <<'SQL'
BEGIN;
DO $$
DECLARE
    migration_owner name;
BEGIN
    IF current_database() <> 'riceflow_test' OR session_user <> 'riceflow_test_migrator'
       OR host(inet_server_addr()) <> '127.0.0.1' OR inet_server_port() <> 5432 THEN
        RAISE EXCEPTION 'Unexpected CI permission setup identity';
    END IF;
    SELECT pg_get_userbyid(datdba)::name INTO migration_owner
    FROM pg_database WHERE datname = current_database();
    IF migration_owner <> 'riceflow_test_migrator' THEN
        RAISE EXCEPTION 'Test database is not owned by the migration role';
    END IF;
END $$;

REVOKE ALL ON TABLE public.users FROM PUBLIC, riceflow_test_app;
REVOKE SELECT (id, name, email, email_verified_at, password, remember_token, created_at, updated_at)
    ON TABLE public.users FROM PUBLIC, riceflow_test_app;
REVOKE UPDATE (password, remember_token, updated_at) ON TABLE public.users FROM PUBLIC, riceflow_test_app;
REVOKE ALL ON TABLE public.users FROM riceflow_test_auth;
GRANT SELECT (id, name, email, email_verified_at, password, remember_token, created_at, updated_at)
    ON TABLE public.users TO riceflow_test_auth;
GRANT UPDATE (password, remember_token, updated_at) ON TABLE public.users TO riceflow_test_auth;
GRANT SELECT ON TABLE public.businesses, public.business_memberships TO riceflow_test_app;
GRANT SELECT, UPDATE ON TABLE public.products TO riceflow_test_app;
GRANT SELECT ON TABLE public.suppliers TO riceflow_test_app;
GRANT SELECT, INSERT ON TABLE public.stock_movements TO riceflow_test_app;
REVOKE INSERT, UPDATE, DELETE ON TABLE public.personal_access_tokens FROM riceflow_test_app;
GRANT SELECT ON TABLE public.branches TO riceflow_test_app;
SET ROLE riceflow_test_rls_owner;
GRANT USAGE ON SCHEMA riceflow_private TO riceflow_test_app;
GRANT EXECUTE ON FUNCTION riceflow_private.context_actor() TO riceflow_test_app;
GRANT EXECUTE ON FUNCTION riceflow_private.context_allows(bigint, text) TO riceflow_test_app;
GRANT EXECUTE ON FUNCTION riceflow_private.context_matches(bigint, bigint, text) TO riceflow_test_app;
GRANT EXECUTE ON FUNCTION riceflow_private.lookup_personal_access_token(text) TO riceflow_test_app;

\getenv tenant_context_key RICEFLOW_CI_TENANT_CONTEXT_KEY
\getenv tenant_context_key_id RICEFLOW_CI_TENANT_CONTEXT_KEY_ID
\getenv tenant_context_audience RICEFLOW_CI_TENANT_CONTEXT_AUDIENCE
INSERT INTO riceflow_private.tenant_context_keys (key_id, verification_key, audience, active)
VALUES (:'tenant_context_key_id', decode(:'tenant_context_key', 'hex'), :'tenant_context_audience', true);
RESET ROLE;

DO $$
DECLARE
    table_name text;
    sequence_name text;
    hmac_oid oid;
BEGIN
    IF EXISTS (
        WITH RECURSIVE role_path(root_oid, role_oid) AS (
            SELECT oid, oid FROM pg_roles WHERE rolname IN ('riceflow_test_app', 'riceflow_test_auth')
            UNION
            SELECT p.root_oid, m.roleid FROM role_path p JOIN pg_auth_members m ON m.member = p.role_oid
        ) SELECT 1 FROM role_path WHERE role_oid <> root_oid
    ) THEN
        RAISE EXCEPTION 'Application and authentication roles must have no direct or transitive memberships';
    END IF;
    IF (SELECT count(*) FROM pg_auth_members WHERE member = 'riceflow_test_migrator'::regrole AND roleid = 'riceflow_test_rls_owner'::regrole AND set_option AND NOT inherit_option AND NOT admin_option) <> 1
       OR EXISTS (SELECT 1 FROM pg_auth_members WHERE member = 'riceflow_test_migrator'::regrole AND roleid <> 'riceflow_test_rls_owner'::regrole)
       OR EXISTS (SELECT 1 FROM pg_auth_members WHERE member = 'riceflow_test_rls_owner'::regrole)
       OR EXISTS (SELECT 1 FROM pg_auth_members WHERE roleid = 'riceflow_test_rls_owner'::regrole AND member <> 'riceflow_test_migrator'::regrole)
       OR EXISTS (SELECT 1 FROM pg_auth_members WHERE roleid = 'riceflow_test_migrator'::regrole) THEN
        RAISE EXCEPTION 'Migration and verifier-owner role-switch graph is not the exact isolated profile';
    END IF;
    IF EXISTS (
        SELECT 1 FROM pg_roles
        WHERE rolname IN ('riceflow_test_app', 'riceflow_test_auth')
          AND (rolsuper OR rolbypassrls OR rolcreaterole OR rolcreatedb OR rolreplication OR rolinherit)
    ) THEN
        RAISE EXCEPTION 'Application and authentication roles must be restricted and non-inheriting';
    END IF;
    IF (SELECT rolcanlogin OR rolsuper OR rolbypassrls OR rolcreaterole OR rolcreatedb OR rolreplication OR rolinherit
        FROM pg_roles WHERE rolname = 'riceflow_test_rls_owner')
       OR has_database_privilege('riceflow_test_rls_owner', current_database(), 'CREATE')
       OR has_schema_privilege('riceflow_test_rls_owner', 'public', 'CREATE') THEN
        RAISE EXCEPTION 'Verifier owner must remain non-login and have no persistent CREATE escalation';
    END IF;
    -- The migrator has no USAGE on riceflow_crypto. Resolve metadata only.
    SELECT p.oid INTO STRICT hmac_oid
    FROM pg_catalog.pg_extension AS e
    JOIN pg_catalog.pg_namespace AS n ON n.oid = e.extnamespace
    JOIN pg_catalog.pg_depend AS d
      ON d.refclassid = 'pg_catalog.pg_extension'::pg_catalog.regclass
     AND d.refobjid = e.oid AND d.refobjsubid = 0 AND d.deptype = 'e'
     AND d.classid = 'pg_catalog.pg_proc'::pg_catalog.regclass AND d.objsubid = 0
    JOIN pg_catalog.pg_proc AS p ON p.oid = d.objid AND p.pronamespace = n.oid
    WHERE e.extname = 'pgcrypto' AND n.nspname = 'riceflow_crypto'
      AND p.proname = 'hmac' AND p.prokind = 'f' AND NOT p.proretset
      AND p.pronargs = 3 AND p.provariadic = 0
      AND p.proargtypes[0] = 'pg_catalog.bytea'::pg_catalog.regtype
      AND p.proargtypes[1] = 'pg_catalog.bytea'::pg_catalog.regtype
      AND p.proargtypes[2] = 'pg_catalog.text'::pg_catalog.regtype
      AND p.prorettype = 'pg_catalog.bytea'::pg_catalog.regtype;
    IF (SELECT n.nspname FROM pg_extension e JOIN pg_namespace n ON n.oid = e.extnamespace WHERE e.extname = 'pgcrypto') <> 'riceflow_crypto'
       OR (SELECT n.nspowner FROM pg_namespace n WHERE n.nspname = 'riceflow_crypto') <> 'riceflow_test_rls_owner'::regrole
       OR pg_catalog.has_schema_privilege('riceflow_test_rls_owner', 'riceflow_crypto', 'USAGE') IS NOT TRUE
       OR pg_catalog.has_function_privilege('riceflow_test_rls_owner'::pg_catalog.regrole::oid, hmac_oid, 'EXECUTE') IS NOT TRUE
       OR EXISTS (
          SELECT 1 FROM pg_proc p JOIN pg_namespace n ON n.oid = p.pronamespace
          CROSS JOIN LATERAL aclexplode(COALESCE(p.proacl, acldefault('f', p.proowner))) acl
          WHERE n.nspname = 'riceflow_crypto' AND acl.grantee = 0 AND acl.privilege_type = 'EXECUTE'
       ) THEN
        RAISE EXCEPTION 'pgcrypto extension schema or PUBLIC execute boundary is invalid';
    END IF;
    IF has_table_privilege('riceflow_test_app', 'public.businesses', 'UPDATE')
       OR has_any_column_privilege('riceflow_test_app', 'public.businesses', 'UPDATE') THEN
        RAISE EXCEPTION 'Seller runtime must not have businesses UPDATE privileges';
    END IF;
    IF has_table_privilege('riceflow_test_app', 'public.users', 'SELECT')
       OR has_any_column_privilege('riceflow_test_app', 'public.users', 'SELECT')
       OR has_table_privilege('riceflow_test_app', 'public.users', 'INSERT')
       OR has_table_privilege('riceflow_test_app', 'public.users', 'UPDATE')
       OR has_any_column_privilege('riceflow_test_app', 'public.users', 'UPDATE')
       OR has_table_privilege('riceflow_test_app', 'public.users', 'DELETE') THEN
        RAISE EXCEPTION 'Ordinary runtime role retains a users-table privilege';
    END IF;
    IF NOT has_column_privilege('riceflow_test_auth', 'public.users', 'password', 'SELECT')
       OR NOT has_column_privilege('riceflow_test_auth', 'public.users', 'remember_token', 'SELECT')
       OR NOT has_column_privilege('riceflow_test_auth', 'public.users', 'password', 'UPDATE')
       OR NOT has_column_privilege('riceflow_test_auth', 'public.users', 'remember_token', 'UPDATE')
       OR NOT has_column_privilege('riceflow_test_auth', 'public.users', 'updated_at', 'UPDATE')
       OR has_table_privilege('riceflow_test_auth', 'public.users', 'UPDATE')
       OR has_table_privilege('riceflow_test_auth', 'public.users', 'INSERT')
       OR has_table_privilege('riceflow_test_auth', 'public.users', 'DELETE') THEN
        RAISE EXCEPTION 'Authentication role has missing or excessive users-table privileges';
    END IF;
    IF EXISTS (
        SELECT 1 FROM pg_shdepend d WHERE d.refclassid = 'pg_authid'::regclass
          AND d.refobjid IN ('riceflow_test_app'::regrole, 'riceflow_test_auth'::regrole)
          AND d.deptype = 'o'
    ) THEN
        RAISE EXCEPTION 'Application or authentication roles own database objects';
    END IF;
    IF NOT EXISTS (
        SELECT 1 FROM pg_class c
        WHERE c.oid = 'public.personal_access_tokens'::regclass
          AND c.relrowsecurity AND NOT c.relforcerowsecurity
          AND c.relowner = 'riceflow_test_migrator'::regrole
    ) OR NOT EXISTS (
        SELECT 1 FROM pg_policy p
        WHERE p.polrelid = 'public.personal_access_tokens'::regclass
          AND p.polname = 'personal_tokens_select_verifier'
          AND p.polcmd = 'r'
          AND 'riceflow_test_rls_owner'::regrole = ANY(p.polroles)
          AND pg_get_expr(p.polqual, p.polrelid) = 'true'
    ) THEN
        RAISE EXCEPTION 'Personal token verifier SELECT boundary or table ownership is invalid';
    END IF;
    FOREACH table_name IN ARRAY ARRAY[
        'stock_movements'
    ] LOOP
        sequence_name := pg_get_serial_sequence(format('public.%I', table_name), 'id');
        IF sequence_name IS NULL THEN
            RAISE EXCEPTION 'Expected id sequence missing for public.%', table_name;
        END IF;
        EXECUTE format('GRANT USAGE ON SEQUENCE %s TO riceflow_test_app', sequence_name);
    END LOOP;
    IF has_sequence_privilege('riceflow_test_app', 'public.personal_access_tokens_id_seq', 'USAGE, SELECT, UPDATE')
       OR has_sequence_privilege('riceflow_test_auth', 'public.personal_access_tokens_id_seq', 'USAGE, SELECT, UPDATE')
       OR NOT has_sequence_privilege('riceflow_test_rls_owner', 'public.personal_access_tokens_id_seq', 'USAGE') THEN
        RAISE EXCEPTION 'Token sequence privilege boundary failed';
    END IF;
END $$;
COMMIT;
SQL
