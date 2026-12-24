<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $profile = $this->verifiedProfile();
        $sql = <<<'SQL'
-- RF_RLS_STEP:migration_preconditions
DO $$
DECLARE owner_oid oid; migrator_oid oid; app_oid oid; auth_oid oid;
BEGIN
    SELECT oid INTO owner_oid FROM pg_roles WHERE rolname = '__RLS_OWNER__' AND NOT rolcanlogin AND NOT rolsuper AND NOT rolbypassrls AND NOT rolcreaterole AND NOT rolcreatedb AND NOT rolreplication AND NOT rolinherit;
    SELECT oid INTO migrator_oid FROM pg_roles WHERE rolname = '__MIGRATOR__' AND rolcanlogin AND NOT rolsuper AND NOT rolbypassrls AND NOT rolcreaterole AND NOT rolcreatedb AND NOT rolreplication AND NOT rolinherit;
    SELECT oid INTO app_oid FROM pg_roles WHERE rolname = '__APP_ROLE__' AND rolcanlogin AND NOT rolsuper AND NOT rolbypassrls AND NOT rolcreaterole AND NOT rolcreatedb AND NOT rolreplication AND NOT rolinherit;
    SELECT oid INTO auth_oid FROM pg_roles WHERE rolname = '__AUTH_ROLE__' AND rolcanlogin AND NOT rolsuper AND NOT rolbypassrls AND NOT rolcreaterole AND NOT rolcreatedb AND NOT rolreplication AND NOT rolinherit;
    IF owner_oid IS NULL OR migrator_oid IS NULL OR app_oid IS NULL OR auth_oid IS NULL THEN
        RAISE EXCEPTION 'Allowlisted RLS, migration, application, and authentication roles must exist with restricted attributes';
    END IF;
    IF current_database() <> '__DATABASE__' OR current_user <> '__MIGRATOR__' OR session_user <> '__MIGRATOR__'
       OR NOT pg_has_role('__MIGRATOR__', '__RLS_OWNER__', 'SET') THEN
        RAISE EXCEPTION 'Database migration identity or verifier-owner SET authority is invalid';
    END IF;
    IF (SELECT datdba FROM pg_database WHERE datname = current_database()) <> migrator_oid THEN
        RAISE EXCEPTION 'Migration identity must own its target database';
    END IF;
    IF has_database_privilege('__RLS_OWNER__', current_database(), 'CREATE')
       OR has_schema_privilege('__RLS_OWNER__', 'public', 'CREATE') THEN
        RAISE EXCEPTION 'Verifier owner has pre-existing temporary CREATE privileges that cannot be safely attributed to this migration';
    END IF;
END $$;
-- RF_RLS_STEP:precondition_artifacts
DO $$
BEGIN
    IF to_regnamespace('riceflow_private') IS NOT NULL
       OR to_regclass('public.business_memberships_authorization_idx') IS NOT NULL
       OR to_regclass('public.business_memberships_business_authorization_idx') IS NOT NULL
       OR to_regclass('riceflow_private.tenant_context_keys') IS NOT NULL
       OR EXISTS (SELECT 1 FROM pg_proc p JOIN pg_namespace n ON n.oid = p.pronamespace WHERE n.nspname = 'riceflow_private')
       OR EXISTS (
          SELECT 1 FROM pg_policy p
          JOIN pg_class c ON c.oid = p.polrelid
          JOIN pg_namespace n ON n.oid = c.relnamespace
          WHERE n.nspname = 'public'
            AND c.relname IN ('businesses','business_memberships','branches','products','suppliers','stock_movements','personal_access_tokens')
       )
       OR EXISTS (
          SELECT 1 FROM pg_class c
          JOIN pg_namespace n ON n.oid = c.relnamespace
          WHERE n.nspname = 'public'
            AND c.relname IN ('businesses','business_memberships','branches','products','suppliers','stock_movements','personal_access_tokens')
            AND (c.relrowsecurity OR c.relforcerowsecurity)
       ) THEN
        RAISE EXCEPTION 'Partial or pre-existing tenant RLS state is not supported';
    END IF;
END $$;
-- RF_RLS_STEP:precondition_crypto_schema
DO $$
DECLARE
    crypto_schema_oid oid;
BEGIN
    SELECT e.extnamespace INTO STRICT crypto_schema_oid
    FROM pg_catalog.pg_extension AS e WHERE e.extname = 'pgcrypto';
    IF NOT EXISTS (
        SELECT 1 FROM pg_catalog.pg_namespace AS n
        WHERE n.oid = crypto_schema_oid AND n.nspname = 'riceflow_crypto'
          AND n.nspowner = '__RLS_OWNER__'::pg_catalog.regrole
    )
       OR pg_catalog.has_schema_privilege('__RLS_OWNER__', crypto_schema_oid, 'USAGE') IS NOT TRUE
       OR pg_catalog.has_schema_privilege('__APP_ROLE__', crypto_schema_oid, 'USAGE') IS NOT FALSE
       OR pg_catalog.has_schema_privilege('__AUTH_ROLE__', crypto_schema_oid, 'USAGE') IS NOT FALSE
       OR EXISTS (
          SELECT 1 FROM pg_proc p JOIN pg_namespace n ON n.oid = p.pronamespace
          CROSS JOIN LATERAL aclexplode(COALESCE(p.proacl, acldefault('f', p.proowner))) acl
          WHERE n.nspname = 'riceflow_crypto' AND acl.grantee = 0 AND acl.privilege_type = 'EXECUTE'
       ) THEN
        RAISE EXCEPTION 'pgcrypto must be provisioned in the trusted riceflow_crypto schema for the verifier owner';
    END IF;
END $$;
-- RF_RLS_STEP:precondition_hmac_identity
DO $$
DECLARE
    hmac_oid oid;
BEGIN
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
    IF pg_catalog.has_function_privilege('__RLS_OWNER__'::pg_catalog.regrole::oid, hmac_oid, 'EXECUTE') IS NOT TRUE THEN
        RAISE EXCEPTION 'Verifier is missing permission for the registered HMAC function';
    END IF;
END $$;
-- RF_RLS_STEP:precondition_schema_acl
DO $$
DECLARE
    migrator_oid oid := '__MIGRATOR__'::pg_catalog.regrole;
    owner_oid oid := '__RLS_OWNER__'::pg_catalog.regrole;
BEGIN
    IF EXISTS (
        SELECT 1 FROM pg_namespace n
        CROSS JOIN LATERAL aclexplode(COALESCE(n.nspacl, acldefault('n', n.nspowner))) acl
        WHERE n.nspname IN ('public', 'riceflow_private', 'riceflow_crypto')
          AND acl.grantee = 0 AND acl.privilege_type = 'CREATE'
    ) THEN
        RAISE EXCEPTION 'PUBLIC must not have CREATE on application or verifier schemas';
    END IF;
    IF EXISTS (
        SELECT 1 FROM pg_namespace n
        CROSS JOIN LATERAL aclexplode(COALESCE(n.nspacl, acldefault('n', n.nspowner))) acl
        WHERE n.nspname = 'public' AND acl.privilege_type = 'CREATE'
          AND acl.grantee NOT IN (0, migrator_oid, owner_oid)
          AND NOT (acl.grantee = n.nspowner AND n.nspowner = 'pg_database_owner'::pg_catalog.regrole)
    ) OR EXISTS (
        SELECT 1 FROM pg_namespace n
        CROSS JOIN LATERAL aclexplode(COALESCE(n.nspacl, acldefault('n', n.nspowner))) acl
        WHERE n.nspname IN ('riceflow_private','riceflow_crypto') AND acl.privilege_type = 'CREATE'
          AND acl.grantee NOT IN (0, owner_oid)
    ) THEN
        RAISE EXCEPTION 'Untrusted roles must not be able to create objects in application or verifier schemas';
    END IF;
END $$;
-- RF_RLS_STEP:precondition_public_acl
DO $$
BEGIN
    IF EXISTS (
        SELECT 1 FROM pg_database d
        CROSS JOIN LATERAL aclexplode(COALESCE(d.datacl, acldefault('d', d.datdba))) acl
        WHERE d.datname = current_database() AND acl.grantee = 0
          AND acl.privilege_type IN ('CONNECT','CREATE','TEMPORARY')
    ) THEN
        RAISE EXCEPTION 'PUBLIC must not have target database CONNECT, CREATE, or TEMP privileges';
    END IF;
    IF EXISTS (
        SELECT 1 FROM pg_class c
        CROSS JOIN LATERAL aclexplode(COALESCE(c.relacl, acldefault('r', c.relowner))) acl
        WHERE c.relnamespace = 'public'::regnamespace
          AND c.relname IN ('users','businesses','business_memberships','branches','products','suppliers','stock_movements','personal_access_tokens')
          AND acl.grantee = 0 AND acl.privilege_type IN ('SELECT','INSERT','UPDATE','DELETE','TRUNCATE','REFERENCES','TRIGGER')
    ) THEN
        RAISE EXCEPTION 'PUBLIC must not have access to tenant or authentication tables';
    END IF;
    IF EXISTS (
        SELECT 1 FROM pg_attribute a
        CROSS JOIN LATERAL aclexplode(a.attacl) acl
        WHERE a.attrelid = 'public.users'::regclass AND a.attnum > 0 AND NOT a.attisdropped AND acl.grantee = 0
    ) THEN
        RAISE EXCEPTION 'PUBLIC must not have user-column privileges';
    END IF;
    IF EXISTS (
        SELECT 1 FROM pg_class c
        CROSS JOIN LATERAL aclexplode(COALESCE(c.relacl, acldefault('S', c.relowner))) acl
        WHERE c.relkind = 'S' AND c.relnamespace = 'public'::regnamespace AND acl.grantee = 0
    ) THEN
        RAISE EXCEPTION 'PUBLIC must not have privileges on public sequences';
    END IF;
    IF has_schema_privilege('__APP_ROLE__', 'public', 'CREATE')
       OR has_schema_privilege('__AUTH_ROLE__', 'public', 'CREATE') THEN
        RAISE EXCEPTION 'Application and authentication roles must not create objects in public';
    END IF;
END $$;
-- RF_RLS_STEP:precondition_role_graph
DO $$
DECLARE
    app_oid oid := '__APP_ROLE__'::pg_catalog.regrole;
    auth_oid oid := '__AUTH_ROLE__'::pg_catalog.regrole;
    migrator_oid oid := '__MIGRATOR__'::pg_catalog.regrole;
    owner_oid oid := '__RLS_OWNER__'::pg_catalog.regrole;
BEGIN
    IF EXISTS (
        WITH RECURSIVE role_path(root_oid, role_oid) AS (
            SELECT oid, oid FROM pg_roles WHERE oid IN (app_oid, auth_oid)
            UNION
            SELECT p.root_oid, m.roleid FROM role_path p JOIN pg_auth_members m ON m.member = p.role_oid
        ) SELECT 1 FROM role_path WHERE role_oid <> root_oid
    ) THEN
        RAISE EXCEPTION 'Application and authentication roles must have no direct or transitive role memberships';
    END IF;
    IF (SELECT count(*) FROM pg_auth_members WHERE member = migrator_oid AND roleid = owner_oid AND set_option AND NOT inherit_option AND NOT admin_option) <> 1
       OR EXISTS (SELECT 1 FROM pg_auth_members WHERE member = migrator_oid AND roleid <> owner_oid)
       OR EXISTS (SELECT 1 FROM pg_auth_members WHERE member = owner_oid)
       OR EXISTS (SELECT 1 FROM pg_auth_members WHERE roleid = owner_oid AND member <> migrator_oid)
       OR EXISTS (SELECT 1 FROM pg_auth_members WHERE roleid = migrator_oid) THEN
        RAISE EXCEPTION 'Migration and verifier-owner memberships must match the isolated non-inheriting role-switch profile';
    END IF;
    IF EXISTS (
        SELECT 1 FROM pg_shdepend d WHERE d.refclassid = 'pg_authid'::regclass
          AND d.refobjid IN (app_oid, auth_oid)
          AND d.deptype = 'o'
    ) THEN
        RAISE EXCEPTION 'Runtime application or authentication roles must not own database objects';
    END IF;
END $$;
-- RF_RLS_STEP:prepare_user_access
-- Reconcile the legacy RF-001 grants before checking the dedicated auth profile.
-- This runs inside the guarded migration transaction, after role graph validation.
DO $$
DECLARE column_names text;
BEGIN
    IF (SELECT relowner FROM pg_catalog.pg_class WHERE oid = 'public.users'::regclass)
       IS DISTINCT FROM '__MIGRATOR__'::regrole::oid THEN
        RAISE EXCEPTION 'Unexpected users table owner';
    END IF;
    SELECT string_agg(quote_ident(attname), ', ' ORDER BY attnum) INTO STRICT column_names
    FROM pg_catalog.pg_attribute
    WHERE attrelid = 'public.users'::regclass AND attnum > 0 AND NOT attisdropped;
    IF column_names IS NULL THEN RAISE EXCEPTION 'Missing users columns'; END IF;
    REVOKE ALL PRIVILEGES ON TABLE public.users FROM __APP_ROLE__, __AUTH_ROLE__;
    EXECUTE format('REVOKE ALL PRIVILEGES (%s) ON TABLE public.users FROM %I, %I',
        column_names, '__APP_ROLE__', '__AUTH_ROLE__');
    GRANT SELECT (id, name, email, email_verified_at, password, remember_token, created_at, updated_at)
        ON TABLE public.users TO __AUTH_ROLE__;
    GRANT UPDATE (password, remember_token, updated_at) ON TABLE public.users TO __AUTH_ROLE__;
END $$;
-- RF_RLS_STEP:precondition_user_access
DO $$
BEGIN
    IF has_table_privilege('__APP_ROLE__', 'public.users', 'SELECT')
       OR has_any_column_privilege('__APP_ROLE__', 'public.users', 'SELECT')
       OR has_table_privilege('__APP_ROLE__', 'public.users', 'INSERT')
       OR has_any_column_privilege('__APP_ROLE__', 'public.users', 'INSERT')
       OR has_table_privilege('__APP_ROLE__', 'public.users', 'UPDATE')
       OR has_any_column_privilege('__APP_ROLE__', 'public.users', 'UPDATE')
       OR has_table_privilege('__APP_ROLE__', 'public.users', 'DELETE')
       OR has_table_privilege('__AUTH_ROLE__', 'public.users', 'SELECT')
       OR has_table_privilege('__AUTH_ROLE__', 'public.users', 'INSERT')
       OR has_any_column_privilege('__AUTH_ROLE__', 'public.users', 'INSERT')
       OR has_table_privilege('__AUTH_ROLE__', 'public.users', 'UPDATE')
       OR has_table_privilege('__AUTH_ROLE__', 'public.users', 'DELETE')
       OR has_table_privilege('__APP_ROLE__', 'public.users', 'TRUNCATE')
       OR has_table_privilege('__APP_ROLE__', 'public.users', 'REFERENCES')
       OR has_table_privilege('__APP_ROLE__', 'public.users', 'TRIGGER')
       OR has_table_privilege('__APP_ROLE__', 'public.users', 'MAINTAIN')
       OR has_any_column_privilege('__APP_ROLE__', 'public.users', 'REFERENCES')
       OR has_table_privilege('__AUTH_ROLE__', 'public.users', 'TRUNCATE')
       OR has_table_privilege('__AUTH_ROLE__', 'public.users', 'REFERENCES')
       OR has_table_privilege('__AUTH_ROLE__', 'public.users', 'TRIGGER')
       OR has_table_privilege('__AUTH_ROLE__', 'public.users', 'MAINTAIN')
       OR has_any_column_privilege('__AUTH_ROLE__', 'public.users', 'REFERENCES')
       OR has_table_privilege('__RLS_OWNER__', 'public.users', 'TRUNCATE')
       OR has_table_privilege('__RLS_OWNER__', 'public.users', 'REFERENCES')
       OR has_table_privilege('__RLS_OWNER__', 'public.users', 'TRIGGER')
       OR has_table_privilege('__RLS_OWNER__', 'public.users', 'MAINTAIN')
       OR has_any_column_privilege('__RLS_OWNER__', 'public.users', 'REFERENCES')
       OR has_any_column_privilege('__RLS_OWNER__', 'public.users', 'SELECT')
       OR has_any_column_privilege('__RLS_OWNER__', 'public.users', 'INSERT')
       OR has_any_column_privilege('__RLS_OWNER__', 'public.users', 'UPDATE')
       OR has_table_privilege('__RLS_OWNER__', 'public.users', 'DELETE')
       OR NOT has_column_privilege('__AUTH_ROLE__', 'public.users', 'id', 'SELECT')
       OR NOT has_column_privilege('__AUTH_ROLE__', 'public.users', 'name', 'SELECT')
       OR NOT has_column_privilege('__AUTH_ROLE__', 'public.users', 'email', 'SELECT')
       OR NOT has_column_privilege('__AUTH_ROLE__', 'public.users', 'email_verified_at', 'SELECT')
       OR NOT has_column_privilege('__AUTH_ROLE__', 'public.users', 'password', 'SELECT')
       OR NOT has_column_privilege('__AUTH_ROLE__', 'public.users', 'remember_token', 'SELECT')
       OR NOT has_column_privilege('__AUTH_ROLE__', 'public.users', 'created_at', 'SELECT')
       OR NOT has_column_privilege('__AUTH_ROLE__', 'public.users', 'updated_at', 'SELECT')
       OR NOT has_column_privilege('__AUTH_ROLE__', 'public.users', 'password', 'UPDATE')
       OR NOT has_column_privilege('__AUTH_ROLE__', 'public.users', 'remember_token', 'UPDATE')
       OR NOT has_column_privilege('__AUTH_ROLE__', 'public.users', 'updated_at', 'UPDATE')
       OR EXISTS (
          SELECT 1 FROM pg_attribute a
          WHERE a.attrelid = 'public.users'::regclass AND a.attnum > 0 AND NOT a.attisdropped
            AND ((a.attname NOT IN ('id','name','email','email_verified_at','password','remember_token','created_at','updated_at')
                  AND has_column_privilege('__AUTH_ROLE__', 'public.users', a.attname, 'SELECT'))
              OR (a.attname NOT IN ('password','remember_token','updated_at')
                  AND has_column_privilege('__AUTH_ROLE__', 'public.users', a.attname, 'UPDATE')))
       ) THEN
        RAISE EXCEPTION 'User-table privileges exceed the dedicated authentication profile';
    END IF;
END $$;
-- RF_RLS_STEP:verifier_schema_creation
CREATE SCHEMA IF NOT EXISTS riceflow_private;
REVOKE ALL ON SCHEMA riceflow_private FROM PUBLIC;
-- RF_RLS_STEP:authorization_index_creation
CREATE INDEX business_memberships_authorization_idx ON public.business_memberships (user_id, status, role, business_id);
CREATE INDEX business_memberships_business_authorization_idx ON public.business_memberships (user_id, business_id, status, role);
-- RF_RLS_STEP:verifier_key_table_creation
CREATE TABLE riceflow_private.tenant_context_keys (
    key_id text PRIMARY KEY CHECK (key_id ~ '^[A-Za-z0-9_-]{1,32}$'),
    verification_key bytea NOT NULL CHECK (octet_length(verification_key) >= 32),
    audience text NOT NULL,
    active boolean NOT NULL DEFAULT true
);
REVOKE ALL ON riceflow_private.tenant_context_keys FROM PUBLIC;

-- RF_RLS_STEP:verifier_function_creation
CREATE FUNCTION riceflow_private.context_claims()
RETURNS jsonb
LANGUAGE plpgsql
VOLATILE
SECURITY DEFINER
SET search_path = pg_catalog, riceflow_private, riceflow_crypto, pg_temp
AS $body$
DECLARE token text; pieces text[]; raw_payload text; claims jsonb; expected bytea; supplied bytea;
BEGIN
    token := current_setting('riceflow.tenant_context', true);
    IF token IS NULL OR length(token) > 4096 OR token !~ '^[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+$' THEN RETURN NULL; END IF;
    pieces := string_to_array(token, '.');
    raw_payload := convert_from(decode(translate(pieces[1], '-_', '+/') || repeat('=', (4 - length(pieces[1]) % 4) % 4), 'base64'), 'UTF8');
    claims := raw_payload::jsonb;
    IF jsonb_typeof(claims) <> 'object' OR (SELECT count(*) FROM jsonb_object_keys(claims) AS keys(key_name)) <> 11 OR raw_payload ~ E'\\\\' THEN RETURN NULL; END IF;
    IF (SELECT array_agg(key_name ORDER BY key_name) FROM jsonb_object_keys(claims) AS keys(key_name)) <> ARRAY['actor','aud','business','exp','iat','kid','nonce','pid','scope','v','xid']::text[] THEN RETURN NULL; END IF;
    IF (SELECT count(*) FROM regexp_matches(raw_payload, '"v"\s*:', 'g')) <> 1
       OR (SELECT count(*) FROM regexp_matches(raw_payload, '"kid"\s*:', 'g')) <> 1
       OR (SELECT count(*) FROM regexp_matches(raw_payload, '"actor"\s*:', 'g')) <> 1
       OR (SELECT count(*) FROM regexp_matches(raw_payload, '"scope"\s*:', 'g')) <> 1
       OR (SELECT count(*) FROM regexp_matches(raw_payload, '"business"\s*:', 'g')) <> 1
       OR (SELECT count(*) FROM regexp_matches(raw_payload, '"pid"\s*:', 'g')) <> 1
       OR (SELECT count(*) FROM regexp_matches(raw_payload, '"xid"\s*:', 'g')) <> 1
       OR (SELECT count(*) FROM regexp_matches(raw_payload, '"iat"\s*:', 'g')) <> 1
       OR (SELECT count(*) FROM regexp_matches(raw_payload, '"exp"\s*:', 'g')) <> 1
       OR (SELECT count(*) FROM regexp_matches(raw_payload, '"nonce"\s*:', 'g')) <> 1
       OR (SELECT count(*) FROM regexp_matches(raw_payload, '"aud"\s*:', 'g')) <> 1 THEN RETURN NULL; END IF;
    IF jsonb_typeof(claims->'v') <> 'number' OR jsonb_typeof(claims->'kid') <> 'string' OR jsonb_typeof(claims->'actor') <> 'number'
       OR jsonb_typeof(claims->'scope') <> 'string' OR jsonb_typeof(claims->'pid') <> 'number' OR jsonb_typeof(claims->'xid') <> 'string'
       OR jsonb_typeof(claims->'iat') <> 'number' OR jsonb_typeof(claims->'exp') <> 'number' OR jsonb_typeof(claims->'nonce') <> 'string' OR jsonb_typeof(claims->'aud') <> 'string' THEN RETURN NULL; END IF;
    IF claims->>'v' <> '1' OR claims->>'scope' NOT IN ('actor','discover','seller') THEN RETURN NULL; END IF;
    IF claims->>'kid' !~ '^[A-Za-z0-9_-]{1,32}$' OR claims->>'aud' = '' THEN RETURN NULL; END IF;
    IF claims->>'actor' !~ '^[1-9][0-9]{0,17}$' OR claims->>'pid' !~ '^[1-9][0-9]{0,9}$' OR claims->>'xid' !~ '^[1-9][0-9]{0,19}$' THEN RETURN NULL; END IF;
    IF claims->>'iat' !~ '^[0-9]{1,12}$' OR claims->>'exp' !~ '^[0-9]{1,12}$' OR claims->>'nonce' !~ '^[a-f0-9]{32}$' THEN RETURN NULL; END IF;
    IF jsonb_typeof(claims->'business') NOT IN ('number','null') OR (claims->>'business' IS NOT NULL AND (claims->>'business') !~ '^[1-9][0-9]{0,17}$') THEN RETURN NULL; END IF;
    IF (claims->>'scope' = 'seller' AND claims->>'business' IS NULL) OR (claims->>'scope' IN ('actor','discover') AND claims->>'business' IS NOT NULL) THEN RETURN NULL; END IF;
    IF claims->>'pid' <> pg_backend_pid()::text OR claims->>'xid' <> pg_current_xact_id()::text THEN RETURN NULL; END IF;
    IF claims->>'aud' <> current_database() OR (claims->>'iat')::bigint > extract(epoch FROM clock_timestamp())::bigint OR (claims->>'exp')::bigint < extract(epoch FROM clock_timestamp())::bigint OR (claims->>'exp')::bigint - (claims->>'iat')::bigint > 60 THEN RETURN NULL; END IF;
    SELECT riceflow_crypto.hmac(convert_to(pieces[1], 'UTF8'), verification_key, 'sha256') INTO expected
      FROM riceflow_private.tenant_context_keys WHERE key_id = claims->>'kid' AND audience = claims->>'aud' AND active;
    supplied := decode(translate(pieces[2], '-_', '+/') || repeat('=', (4 - length(pieces[2]) % 4) % 4), 'base64');
    IF expected IS NULL OR octet_length(supplied) <> 32 OR expected <> supplied THEN RETURN NULL; END IF;
    RETURN claims;
EXCEPTION WHEN OTHERS THEN RETURN NULL;
END
$body$;

CREATE FUNCTION riceflow_private.context_actor()
RETURNS bigint LANGUAGE sql VOLATILE SECURITY DEFINER
SET search_path = pg_catalog, riceflow_private, riceflow_crypto, pg_temp
AS $body$ SELECT CASE WHEN riceflow_private.context_claims() IS NULL THEN NULL ELSE (riceflow_private.context_claims()->>'actor')::bigint END $body$;

CREATE FUNCTION riceflow_private.context_matches(expected_actor bigint, expected_business bigint, expected_scope text)
RETURNS boolean LANGUAGE sql VOLATILE SECURITY DEFINER
SET search_path = pg_catalog, riceflow_private, riceflow_crypto, pg_temp
AS $body$
 SELECT c IS NOT NULL AND (c->>'actor')::bigint = expected_actor
   AND c->>'scope' = expected_scope
   AND CASE WHEN expected_business IS NULL THEN c->'business' = 'null'::jsonb
            ELSE c->>'business' = expected_business::text END
 FROM (SELECT riceflow_private.context_claims() c) q
$body$;

CREATE FUNCTION riceflow_private.lookup_personal_access_token(token_hash text)
RETURNS TABLE(id bigint, tokenable_type text, tokenable_id bigint, abilities text, expires_at timestamptz, created_at timestamptz)
LANGUAGE sql STABLE SECURITY DEFINER
SET search_path = pg_catalog, riceflow_private, riceflow_crypto, pg_temp
AS $body$ SELECT p.id, p.tokenable_type, p.tokenable_id, p.abilities, p.expires_at, p.created_at
  FROM public.personal_access_tokens p
  WHERE token_hash ~ '^[a-f0-9]{64}$' AND p.token = token_hash AND p.tokenable_type = 'App\Models\User'
  LIMIT 1 $body$;

CREATE FUNCTION riceflow_private.context_allows(target_business bigint, required_scope text)
RETURNS boolean LANGUAGE sql VOLATILE SECURITY DEFINER
SET search_path = pg_catalog, riceflow_private, riceflow_crypto, pg_temp
AS $body$
 SELECT CASE WHEN c IS NULL THEN false
   WHEN required_scope = 'discover' THEN c->>'scope' = 'discover' AND c->'business' = 'null'::jsonb AND EXISTS (SELECT 1 FROM public.business_memberships m WHERE m.user_id = (c->>'actor')::bigint AND m.business_id = target_business AND m.status = 'active' AND m.role IN ('owner','staff'))
   WHEN required_scope = 'seller' THEN c->>'scope' = 'seller' AND (c->>'business')::bigint = target_business AND EXISTS (SELECT 1 FROM public.business_memberships m WHERE m.user_id = (c->>'actor')::bigint AND m.business_id = target_business AND m.status = 'active' AND m.role IN ('owner','staff'))
   ELSE false END FROM (SELECT riceflow_private.context_claims() c) q
$body$;
-- RF_RLS_STEP:verifier_function_permissions
REVOKE ALL ON FUNCTION riceflow_private.context_claims() FROM PUBLIC;
REVOKE ALL ON FUNCTION riceflow_private.context_actor() FROM PUBLIC;
REVOKE ALL ON FUNCTION riceflow_private.context_matches(bigint,bigint,text) FROM PUBLIC;
REVOKE ALL ON FUNCTION riceflow_private.lookup_personal_access_token(text) FROM PUBLIC;
REVOKE ALL ON FUNCTION riceflow_private.context_allows(bigint,text) FROM PUBLIC;
-- RF_RLS_STEP:verifier_temp_grants
GRANT CREATE ON DATABASE __DATABASE__ TO __RLS_OWNER__;
GRANT CREATE ON SCHEMA riceflow_private TO __RLS_OWNER__;
GRANT CREATE ON SCHEMA public TO __RLS_OWNER__;
-- RF_RLS_STEP:verifier_ownership_transfer
ALTER TABLE riceflow_private.tenant_context_keys OWNER TO __RLS_OWNER__;
ALTER FUNCTION riceflow_private.context_claims() OWNER TO __RLS_OWNER__;
ALTER FUNCTION riceflow_private.context_actor() OWNER TO __RLS_OWNER__;
ALTER FUNCTION riceflow_private.context_matches(bigint,bigint,text) OWNER TO __RLS_OWNER__;
ALTER FUNCTION riceflow_private.lookup_personal_access_token(text) OWNER TO __RLS_OWNER__;
ALTER FUNCTION riceflow_private.context_allows(bigint,text) OWNER TO __RLS_OWNER__;
ALTER SCHEMA riceflow_private OWNER TO __RLS_OWNER__;
-- RF_RLS_STEP:verifier_data_access_grants
GRANT SELECT ON public.personal_access_tokens TO __RLS_OWNER__;
GRANT SELECT ON public.business_memberships TO __RLS_OWNER__;
GRANT USAGE ON SCHEMA public TO __RLS_OWNER__;
-- RF_RLS_STEP:verifier_role_switch
SET ROLE __RLS_OWNER__;
DO $$ BEGIN
    IF current_user <> '__RLS_OWNER__' THEN RAISE EXCEPTION 'Verifier-owner role switch failed'; END IF;
END $$;
-- RF_RLS_STEP:verifier_runtime_grants
-- The new owner grants lookup for policy creation and catalog checks.
GRANT USAGE ON SCHEMA riceflow_private TO __MIGRATOR__;
GRANT USAGE ON SCHEMA riceflow_private TO __APP_ROLE__;
GRANT EXECUTE ON FUNCTION riceflow_private.context_actor() TO __APP_ROLE__;
GRANT EXECUTE ON FUNCTION riceflow_private.context_matches(bigint,bigint,text) TO __APP_ROLE__;
GRANT EXECUTE ON FUNCTION riceflow_private.lookup_personal_access_token(text) TO __APP_ROLE__;
GRANT EXECUTE ON FUNCTION riceflow_private.context_allows(bigint,text) TO __APP_ROLE__;
-- RF_RLS_STEP:verifier_key_access_revocation
REVOKE ALL ON riceflow_private.tenant_context_keys FROM __APP_ROLE__, __AUTH_ROLE__;
-- RF_RLS_STEP:verifier_privilege_cleanup
RESET ROLE;
REVOKE CREATE ON SCHEMA public FROM __RLS_OWNER__;
REVOKE CREATE ON DATABASE __DATABASE__ FROM __RLS_OWNER__;

-- RF_RLS_STEP:businesses_rls_setup
ALTER TABLE public.businesses ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.businesses FORCE ROW LEVEL SECURITY;
CREATE POLICY businesses_select_context ON public.businesses FOR SELECT USING (riceflow_private.context_allows(id, 'seller') OR riceflow_private.context_allows(id, 'discover'));
CREATE POLICY businesses_insert_deny ON public.businesses FOR INSERT WITH CHECK (false);
CREATE POLICY businesses_update_deny ON public.businesses FOR UPDATE USING (false) WITH CHECK (false);
CREATE POLICY businesses_delete_deny ON public.businesses FOR DELETE USING (false);

-- RF_RLS_STEP:memberships_rls_setup
ALTER TABLE public.business_memberships ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.business_memberships FORCE ROW LEVEL SECURITY;
CREATE POLICY memberships_select_actor ON public.business_memberships FOR SELECT USING (user_id = riceflow_private.context_actor());
CREATE POLICY memberships_insert_deny ON public.business_memberships FOR INSERT WITH CHECK (false);
CREATE POLICY memberships_update_deny ON public.business_memberships FOR UPDATE USING (false) WITH CHECK (false);
CREATE POLICY memberships_delete_deny ON public.business_memberships FOR DELETE USING (false);

-- RF_RLS_STEP:branches_rls_setup
ALTER TABLE public.branches ENABLE ROW LEVEL SECURITY; ALTER TABLE public.branches FORCE ROW LEVEL SECURITY;
CREATE POLICY branches_select_context ON public.branches FOR SELECT USING (riceflow_private.context_allows(business_id, 'seller'));
CREATE POLICY branches_insert_context ON public.branches FOR INSERT WITH CHECK (riceflow_private.context_allows(business_id, 'seller'));
CREATE POLICY branches_update_context ON public.branches FOR UPDATE USING (riceflow_private.context_allows(business_id, 'seller')) WITH CHECK (riceflow_private.context_allows(business_id, 'seller'));
CREATE POLICY branches_delete_context ON public.branches FOR DELETE USING (riceflow_private.context_allows(business_id, 'seller'));

-- RF_RLS_STEP:products_rls_setup
ALTER TABLE public.products ENABLE ROW LEVEL SECURITY; ALTER TABLE public.products FORCE ROW LEVEL SECURITY;
CREATE POLICY products_select_context ON public.products FOR SELECT USING (riceflow_private.context_allows(business_id, 'seller'));
CREATE POLICY products_insert_context ON public.products FOR INSERT WITH CHECK (riceflow_private.context_allows(business_id, 'seller'));
CREATE POLICY products_update_context ON public.products FOR UPDATE USING (riceflow_private.context_allows(business_id, 'seller')) WITH CHECK (riceflow_private.context_allows(business_id, 'seller'));
CREATE POLICY products_delete_context ON public.products FOR DELETE USING (riceflow_private.context_allows(business_id, 'seller'));

-- RF_RLS_STEP:suppliers_rls_setup
ALTER TABLE public.suppliers ENABLE ROW LEVEL SECURITY; ALTER TABLE public.suppliers FORCE ROW LEVEL SECURITY;
CREATE POLICY suppliers_select_context ON public.suppliers FOR SELECT USING (riceflow_private.context_allows(business_id, 'seller'));
CREATE POLICY suppliers_insert_context ON public.suppliers FOR INSERT WITH CHECK (riceflow_private.context_allows(business_id, 'seller'));
CREATE POLICY suppliers_update_context ON public.suppliers FOR UPDATE USING (riceflow_private.context_allows(business_id, 'seller')) WITH CHECK (riceflow_private.context_allows(business_id, 'seller'));
CREATE POLICY suppliers_delete_context ON public.suppliers FOR DELETE USING (riceflow_private.context_allows(business_id, 'seller'));

-- RF_RLS_STEP:movements_rls_setup
ALTER TABLE public.stock_movements ENABLE ROW LEVEL SECURITY; ALTER TABLE public.stock_movements FORCE ROW LEVEL SECURITY;
CREATE POLICY movements_select_context ON public.stock_movements FOR SELECT USING (riceflow_private.context_allows(business_id, 'seller'));
CREATE POLICY movements_insert_context ON public.stock_movements FOR INSERT WITH CHECK (riceflow_private.context_allows(business_id, 'seller'));
CREATE POLICY movements_update_deny ON public.stock_movements FOR UPDATE USING (false) WITH CHECK (false);
CREATE POLICY movements_delete_deny ON public.stock_movements FOR DELETE USING (false);

-- RF_RLS_STEP:tokens_rls_setup
ALTER TABLE public.personal_access_tokens ENABLE ROW LEVEL SECURITY;
REVOKE SELECT ON public.personal_access_tokens FROM __APP_ROLE__, __AUTH_ROLE__;
REVOKE SELECT (id, tokenable_type, tokenable_id, name, token, abilities, last_used_at, expires_at, created_at, updated_at)
    ON public.personal_access_tokens FROM __APP_ROLE__, __AUTH_ROLE__;
-- The restricted owner is the only direct table reader. Runtime reads go through
-- the exact-hash verifier above, while writes remain policy checked.
CREATE POLICY personal_tokens_select_actor ON public.personal_access_tokens FOR SELECT USING (tokenable_type = 'App\Models\User' AND tokenable_id = riceflow_private.context_actor());
CREATE POLICY personal_tokens_select_verifier ON public.personal_access_tokens FOR SELECT TO __RLS_OWNER__ USING (true);
CREATE POLICY personal_tokens_insert_actor ON public.personal_access_tokens FOR INSERT WITH CHECK (tokenable_type = 'App\Models\User' AND tokenable_id = riceflow_private.context_actor());
CREATE POLICY personal_tokens_update_actor ON public.personal_access_tokens FOR UPDATE USING (tokenable_type = 'App\Models\User' AND tokenable_id = riceflow_private.context_actor()) WITH CHECK (tokenable_type = 'App\Models\User' AND tokenable_id = riceflow_private.context_actor());
CREATE POLICY personal_tokens_delete_actor ON public.personal_access_tokens FOR DELETE USING (tokenable_type = 'App\Models\User' AND tokenable_id = riceflow_private.context_actor());
-- RF_RLS_STEP:rls_postconditions
DO $$
BEGIN
    IF has_database_privilege('__RLS_OWNER__', current_database(), 'CREATE')
       OR has_schema_privilege('__RLS_OWNER__', 'public', 'CREATE')
       OR has_schema_privilege('__APP_ROLE__', 'public', 'CREATE')
       OR has_schema_privilege('__AUTH_ROLE__', 'public', 'CREATE')
       OR has_schema_privilege('__APP_ROLE__', 'riceflow_private', 'CREATE')
       OR has_schema_privilege('__AUTH_ROLE__', 'riceflow_private', 'CREATE')
       OR has_schema_privilege('__APP_ROLE__', 'riceflow_crypto', 'CREATE')
       OR has_schema_privilege('__AUTH_ROLE__', 'riceflow_crypto', 'CREATE')
       OR has_table_privilege('__APP_ROLE__', 'riceflow_private.tenant_context_keys', 'SELECT')
       OR has_table_privilege('__AUTH_ROLE__', 'riceflow_private.tenant_context_keys', 'SELECT')
       OR has_table_privilege('__APP_ROLE__', 'public.personal_access_tokens', 'SELECT')
       OR has_any_column_privilege('__APP_ROLE__', 'public.personal_access_tokens', 'SELECT')
       OR has_table_privilege('__AUTH_ROLE__', 'public.personal_access_tokens', 'SELECT')
       OR has_any_column_privilege('__AUTH_ROLE__', 'public.personal_access_tokens', 'SELECT')
       OR EXISTS (
          SELECT 1 FROM pg_namespace n
          CROSS JOIN LATERAL aclexplode(COALESCE(n.nspacl, acldefault('n', n.nspowner))) acl
          WHERE n.nspname IN ('public', 'riceflow_private', 'riceflow_crypto')
            AND acl.grantee = 0 AND acl.privilege_type = 'CREATE'
       )
       OR EXISTS (
          SELECT 1 FROM pg_namespace n
          CROSS JOIN LATERAL aclexplode(COALESCE(n.nspacl, acldefault('n', n.nspowner))) acl
          WHERE n.nspname = 'public' AND acl.privilege_type = 'CREATE'
            AND acl.grantee NOT IN (0, '__MIGRATOR__'::regrole, '__RLS_OWNER__'::regrole)
            AND NOT (acl.grantee = n.nspowner AND n.nspowner = 'pg_database_owner'::pg_catalog.regrole)
       )
       OR EXISTS (
          SELECT 1 FROM pg_namespace n
          CROSS JOIN LATERAL aclexplode(COALESCE(n.nspacl, acldefault('n', n.nspowner))) acl
          WHERE n.nspname IN ('riceflow_private','riceflow_crypto') AND acl.privilege_type = 'CREATE'
            AND acl.grantee NOT IN (0, '__RLS_OWNER__'::regrole)
       )
       OR EXISTS (
          SELECT 1 FROM pg_database d
          CROSS JOIN LATERAL aclexplode(COALESCE(d.datacl, acldefault('d', d.datdba))) acl
          WHERE d.datname = current_database() AND acl.grantee = 0
            AND acl.privilege_type IN ('CONNECT','CREATE','TEMPORARY')
       )
       OR EXISTS (
          SELECT 1 FROM pg_class c
          CROSS JOIN LATERAL aclexplode(COALESCE(c.relacl, acldefault('S', c.relowner))) acl
          WHERE c.relkind = 'S' AND c.relnamespace = 'public'::regnamespace AND acl.grantee = 0
       )
       OR EXISTS (
          SELECT 1 FROM pg_class c
          CROSS JOIN LATERAL aclexplode(COALESCE(c.relacl, acldefault('r', c.relowner))) acl
          WHERE c.oid IN ('public.users'::regclass, 'public.businesses'::regclass,
                          'public.business_memberships'::regclass, 'public.branches'::regclass,
                          'public.products'::regclass, 'public.suppliers'::regclass,
                          'public.stock_movements'::regclass, 'public.personal_access_tokens'::regclass)
            AND acl.grantee = 0 AND acl.privilege_type IN ('SELECT','INSERT','UPDATE','DELETE','TRUNCATE','REFERENCES','TRIGGER')
       )
       OR EXISTS (
          SELECT 1 FROM pg_attribute a
          CROSS JOIN LATERAL aclexplode(a.attacl) acl
          WHERE a.attrelid = 'public.users'::regclass AND a.attnum > 0 AND NOT a.attisdropped AND acl.grantee = 0
       )
       OR EXISTS (
          SELECT 1 FROM pg_proc p JOIN pg_namespace n ON n.oid = p.pronamespace
          CROSS JOIN LATERAL aclexplode(COALESCE(p.proacl, acldefault('f', p.proowner))) acl
          WHERE n.nspname = 'riceflow_private' AND acl.grantee = 0 AND acl.privilege_type = 'EXECUTE'
       )
       OR (SELECT nspowner FROM pg_namespace WHERE nspname = 'riceflow_private') <> '__RLS_OWNER__'::regrole
       OR (SELECT relowner FROM pg_class WHERE oid = 'riceflow_private.tenant_context_keys'::regclass) <> '__RLS_OWNER__'::regrole
       OR EXISTS (
          SELECT 1 FROM pg_proc p JOIN pg_namespace n ON n.oid = p.pronamespace
          WHERE n.nspname = 'riceflow_private' AND p.proowner <> '__RLS_OWNER__'::regrole
       )
       OR NOT EXISTS (
          SELECT 1 FROM pg_class c
          WHERE c.oid = 'public.personal_access_tokens'::regclass
            AND c.relrowsecurity AND NOT c.relforcerowsecurity AND c.relowner = '__MIGRATOR__'::regrole
       )
       OR NOT EXISTS (
          SELECT 1 FROM pg_policy p
          WHERE p.polrelid = 'public.personal_access_tokens'::regclass
            AND p.polname = 'personal_tokens_select_verifier'
            AND p.polcmd = 'r' AND '__RLS_OWNER__'::regrole = ANY(p.polroles)
            AND pg_get_expr(p.polqual, p.polrelid) = 'true'
       ) THEN
        RAISE EXCEPTION 'Post-migration effective privilege or ownership boundary failed';
    END IF;
    IF EXISTS (
        WITH RECURSIVE role_path(root_oid, role_oid) AS (
            SELECT oid, oid FROM pg_roles WHERE rolname IN ('__APP_ROLE__','__AUTH_ROLE__')
            UNION
            SELECT p.root_oid, m.roleid FROM role_path p JOIN pg_auth_members m ON m.member = p.role_oid
        ) SELECT 1 FROM role_path WHERE role_oid <> root_oid
    ) OR (SELECT count(*) FROM pg_auth_members WHERE member = '__MIGRATOR__'::regrole AND roleid = '__RLS_OWNER__'::regrole AND set_option AND NOT inherit_option AND NOT admin_option) <> 1
      OR EXISTS (SELECT 1 FROM pg_auth_members WHERE member = '__MIGRATOR__'::regrole AND roleid <> '__RLS_OWNER__'::regrole)
      OR EXISTS (SELECT 1 FROM pg_auth_members WHERE member = '__RLS_OWNER__'::regrole)
      OR EXISTS (SELECT 1 FROM pg_auth_members WHERE roleid = '__RLS_OWNER__'::regrole AND member <> '__MIGRATOR__'::regrole)
      OR EXISTS (SELECT 1 FROM pg_auth_members WHERE roleid = '__MIGRATOR__'::regrole) THEN
        RAISE EXCEPTION 'Post-migration role-switch graph changed unexpectedly';
    END IF;
END $$;
SQL;
        $this->executeRlsSteps($sql, $profile);
    }

    public function down(): void
    {
        $profile = $this->verifiedProfile();
        $sql = <<<'SQL'
DO $$ BEGIN
    IF current_database() <> '__DATABASE__' OR current_user <> '__MIGRATOR__' OR session_user <> '__MIGRATOR__'
       OR NOT pg_has_role('__MIGRATOR__', '__RLS_OWNER__', 'SET') THEN
        RAISE EXCEPTION 'Rollback migration identity or role-switch authority is invalid';
    END IF;
    IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = '__RLS_OWNER__' AND NOT rolcanlogin AND NOT rolsuper AND NOT rolbypassrls AND NOT rolcreaterole AND NOT rolcreatedb AND NOT rolinherit)
       OR (SELECT count(*) FROM pg_auth_members WHERE member = '__MIGRATOR__'::regrole AND roleid = '__RLS_OWNER__'::regrole AND set_option AND NOT inherit_option AND NOT admin_option) <> 1
       OR EXISTS (SELECT 1 FROM pg_auth_members WHERE member = '__MIGRATOR__'::regrole AND roleid <> '__RLS_OWNER__'::regrole)
       OR EXISTS (SELECT 1 FROM pg_auth_members WHERE member = '__RLS_OWNER__'::regrole)
       OR EXISTS (SELECT 1 FROM pg_auth_members WHERE roleid = '__RLS_OWNER__'::regrole AND member <> '__MIGRATOR__'::regrole)
       OR EXISTS (SELECT 1 FROM pg_auth_members WHERE roleid = '__MIGRATOR__'::regrole) THEN
        RAISE EXCEPTION 'Rollback verifier-owner membership graph is invalid';
    END IF;
END $$;
ALTER TABLE public.stock_movements DISABLE ROW LEVEL SECURITY;
ALTER TABLE public.suppliers DISABLE ROW LEVEL SECURITY;
ALTER TABLE public.products DISABLE ROW LEVEL SECURITY;
ALTER TABLE public.branches DISABLE ROW LEVEL SECURITY;
ALTER TABLE public.business_memberships DISABLE ROW LEVEL SECURITY;
ALTER TABLE public.businesses DISABLE ROW LEVEL SECURITY;
ALTER TABLE public.personal_access_tokens DISABLE ROW LEVEL SECURITY;
DO $$ BEGIN
    IF EXISTS (SELECT 1 FROM public.businesses) OR EXISTS (SELECT 1 FROM public.business_memberships)
       OR EXISTS (SELECT 1 FROM public.branches) OR EXISTS (SELECT 1 FROM public.products)
       OR EXISTS (SELECT 1 FROM public.suppliers) OR EXISTS (SELECT 1 FROM public.stock_movements)
       OR EXISTS (SELECT 1 FROM public.personal_access_tokens) THEN
        RAISE EXCEPTION 'Tenant RLS rollback refused because protected data exists';
    END IF;
END $$;
SET ROLE __RLS_OWNER__;
DO $$ BEGIN
    IF current_user <> '__RLS_OWNER__' THEN RAISE EXCEPTION 'Verifier-owner role switch failed'; END IF;
END $$;
DO $$ BEGIN
    IF EXISTS (SELECT 1 FROM riceflow_private.tenant_context_keys) THEN
        RAISE EXCEPTION 'Tenant RLS rollback refused because signing keys exist';
    END IF;
END $$;
RESET ROLE;
ALTER TABLE public.stock_movements NO FORCE ROW LEVEL SECURITY;
ALTER TABLE public.suppliers NO FORCE ROW LEVEL SECURITY;
ALTER TABLE public.products NO FORCE ROW LEVEL SECURITY;
ALTER TABLE public.branches NO FORCE ROW LEVEL SECURITY;
ALTER TABLE public.business_memberships NO FORCE ROW LEVEL SECURITY;
ALTER TABLE public.businesses NO FORCE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS movements_delete_deny ON public.stock_movements;
DROP POLICY IF EXISTS movements_update_deny ON public.stock_movements;
DROP POLICY IF EXISTS movements_insert_context ON public.stock_movements;
DROP POLICY IF EXISTS movements_select_context ON public.stock_movements;
DROP POLICY IF EXISTS suppliers_delete_context ON public.suppliers;
DROP POLICY IF EXISTS suppliers_update_context ON public.suppliers;
DROP POLICY IF EXISTS suppliers_insert_context ON public.suppliers;
DROP POLICY IF EXISTS suppliers_select_context ON public.suppliers;
DROP POLICY IF EXISTS products_delete_context ON public.products;
DROP POLICY IF EXISTS products_update_context ON public.products;
DROP POLICY IF EXISTS products_insert_context ON public.products;
DROP POLICY IF EXISTS products_select_context ON public.products;
DROP POLICY IF EXISTS branches_delete_context ON public.branches;
DROP POLICY IF EXISTS branches_update_context ON public.branches;
DROP POLICY IF EXISTS branches_insert_context ON public.branches;
DROP POLICY IF EXISTS branches_select_context ON public.branches;
DROP POLICY IF EXISTS memberships_delete_deny ON public.business_memberships;
DROP POLICY IF EXISTS memberships_update_deny ON public.business_memberships;
DROP POLICY IF EXISTS memberships_insert_deny ON public.business_memberships;
DROP POLICY IF EXISTS memberships_select_actor ON public.business_memberships;
DROP POLICY IF EXISTS businesses_delete_deny ON public.businesses;
DROP POLICY IF EXISTS businesses_update_deny ON public.businesses;
DROP POLICY IF EXISTS businesses_insert_deny ON public.businesses;
DROP POLICY IF EXISTS businesses_select_context ON public.businesses;
DROP POLICY IF EXISTS personal_tokens_delete_actor ON public.personal_access_tokens;
DROP POLICY IF EXISTS personal_tokens_update_actor ON public.personal_access_tokens;
DROP POLICY IF EXISTS personal_tokens_insert_actor ON public.personal_access_tokens;
DROP POLICY IF EXISTS personal_tokens_select_actor ON public.personal_access_tokens;
DROP POLICY IF EXISTS personal_tokens_select_verifier ON public.personal_access_tokens;
REVOKE SELECT ON public.personal_access_tokens FROM __RLS_OWNER__;
REVOKE SELECT ON public.business_memberships FROM __RLS_OWNER__;
REVOKE USAGE ON SCHEMA public FROM __RLS_OWNER__;
SET ROLE __RLS_OWNER__;
DO $$ BEGIN
    IF current_user <> '__RLS_OWNER__' THEN RAISE EXCEPTION 'Verifier-owner role switch failed'; END IF;
END $$;
DROP FUNCTION riceflow_private.lookup_personal_access_token(text);
DROP FUNCTION riceflow_private.context_allows(bigint,text);
DROP FUNCTION riceflow_private.context_matches(bigint,bigint,text);
DROP FUNCTION riceflow_private.context_actor();
DROP FUNCTION riceflow_private.context_claims();
DROP TABLE riceflow_private.tenant_context_keys;
DROP SCHEMA riceflow_private;
RESET ROLE;
DROP INDEX IF EXISTS public.business_memberships_authorization_idx;
DROP INDEX IF EXISTS public.business_memberships_business_authorization_idx;
SQL;
        DB::unprepared($this->applyProfile($sql, $profile));
    }

    /** Resolve role identities from independently checked database identity only. */
    private function verifiedProfile(): array
    {
        $identity = DB::selectOne('SELECT current_database() AS database_name, session_user AS session_role, current_user AS active_role');

        $profiles = [
            'riceflow_dev' => [
                'migrator' => 'riceflow_dev_migrator',
                'app' => 'riceflow_dev_app',
                'auth' => 'riceflow_dev_auth',
                'owner' => 'riceflow_dev_rls_owner',
            ],
            'riceflow_test' => [
                'migrator' => 'riceflow_test_migrator',
                'app' => 'riceflow_test_app',
                'auth' => 'riceflow_test_auth',
                'owner' => 'riceflow_test_rls_owner',
            ],
        ];

        $profile = $profiles[$identity->database_name ?? ''] ?? null;
        if ($profile === null || $identity->session_role !== $profile['migrator'] || $identity->active_role !== $profile['migrator']) {
            throw new RuntimeException('Tenant RLS migration identity is not an allowlisted database profile.');
        }

        return [...$profile, 'database' => $identity->database_name];
    }

    private function applyProfile(string $sql, array $profile): string
    {
        foreach (['database' => '__DATABASE__', 'migrator' => '__MIGRATOR__', 'app' => '__APP_ROLE__', 'auth' => '__AUTH_ROLE__', 'owner' => '__RLS_OWNER__'] as $key => $placeholder) {
            $sql = str_replace($placeholder, $profile[$key], $sql);
        }

        return $sql;
    }

    private function executeRlsSteps(string $sql, array $profile): void
    {
        $parts = preg_split('/^-- RF_RLS_STEP:([a-z_]+)\s*$/m', trim($sql), -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($parts === false || trim($parts[0] ?? '') !== '' || count($parts) < 3 || count($parts) % 2 !== 1) {
            throw new RuntimeException('RLS migration step boundaries are invalid.');
        }

        for ($index = 1; $index < count($parts); $index += 2) {
            $step = $parts[$index];
            $statement = trim($parts[$index + 1] ?? '');
            if (! preg_match('/^[a-z_]+$/', $step) || $statement === '') {
                throw new RuntimeException('RLS migration step definition is invalid.');
            }

            try {
                DB::unprepared($this->applyProfile($statement, $profile));
            } catch (Throwable $error) {
                throw new RuntimeException('RF_RLS_STEP:'.$step, 0, $error);
            }
        }
    }
};
