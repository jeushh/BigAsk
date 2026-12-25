<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::transactionLevel() < 1) {
            throw new RuntimeException('Membership-role migration requires a PostgreSQL transaction.');
        }
        $identity = DB::selectOne('SELECT current_database() AS db, current_user AS active, session_user AS login');
        $profiles = [
            'riceflow_test' => ['app' => 'riceflow_test_app', 'owner' => 'riceflow_test_rls_owner', 'migrator' => 'riceflow_test_migrator'],
            'riceflow_dev' => ['app' => 'riceflow_dev_app', 'owner' => 'riceflow_dev_rls_owner', 'migrator' => 'riceflow_dev_migrator'],
        ];
        $profile = $profiles[$identity->db ?? ''] ?? null;
        if ($profile === null || $identity->active !== $profile['migrator'] || $identity->login !== $profile['migrator']) {
            throw new RuntimeException('Unexpected membership-role migration identity.');
        }

        $sql = <<<'SQL'
DO $$ BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_catalog.pg_class WHERE oid = 'public.business_memberships'::regclass AND relrowsecurity AND relforcerowsecurity)
       OR (SELECT relowner FROM pg_catalog.pg_class WHERE oid = 'public.business_memberships'::regclass) <> current_user::regrole
       OR NOT EXISTS (SELECT 1 FROM pg_catalog.pg_proc WHERE oid = 'riceflow_private.context_matches(bigint,bigint,text)'::regprocedure)
       OR NOT EXISTS (SELECT 1 FROM pg_catalog.pg_namespace WHERE nspname = 'riceflow_private' AND nspowner = '__OWNER__'::regrole)
       OR has_any_column_privilege('__APP__', 'public.business_memberships', 'UPDATE') THEN
        RAISE EXCEPTION 'Membership-role migration security prerequisites are not satisfied';
    END IF;
END $$;

GRANT CREATE ON DATABASE __DATABASE__ TO __OWNER__;
GRANT CREATE ON SCHEMA public TO __OWNER__;
GRANT SELECT ON public.business_memberships TO __OWNER__;
GRANT REFERENCES (business_id, id) ON public.business_memberships TO __OWNER__;
CREATE POLICY business_memberships_trusted_verifier_read ON public.business_memberships FOR SELECT TO __OWNER__ USING (true);
ALTER TABLE public.business_memberships ADD CONSTRAINT business_memberships_business_id_id_unique UNIQUE (business_id, id);
SET LOCAL ROLE __OWNER__;
CREATE TABLE public.business_membership_roles (
    business_id bigint NOT NULL,
    membership_id bigint NOT NULL,
    role varchar(32) NOT NULL CHECK (role IN ('owner','inventory_staff','cashier')),
    assigned_at timestamptz NOT NULL DEFAULT statement_timestamp(),
    assignment_source varchar(16) NOT NULL CHECK (assignment_source IN ('migration','authorized')),
    CHECK (assignment_source <> 'migration' OR role = 'owner'),
    PRIMARY KEY (business_id, membership_id, role),
    FOREIGN KEY (business_id, membership_id) REFERENCES public.business_memberships (business_id, id) ON DELETE RESTRICT
);
CREATE INDEX business_membership_roles_lookup_idx ON public.business_membership_roles (membership_id, business_id, role);

CREATE TABLE public.authorization_audits (
    id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    business_id bigint NOT NULL,
    target_membership_id bigint NOT NULL,
    actor_membership_id bigint NULL,
    role varchar(32) NOT NULL CHECK (role IN ('owner','inventory_staff','cashier')),
    action varchar(16) NOT NULL CHECK (action IN ('assigned','revoked')),
    assignment_source varchar(16) NOT NULL CHECK (assignment_source IN ('migration','authorized')),
    occurred_at timestamptz NOT NULL DEFAULT statement_timestamp(),
    FOREIGN KEY (business_id, target_membership_id) REFERENCES public.business_memberships (business_id, id) ON DELETE RESTRICT,
    FOREIGN KEY (business_id, actor_membership_id) REFERENCES public.business_memberships (business_id, id) ON DELETE RESTRICT,
    CHECK ((assignment_source = 'migration' AND actor_membership_id IS NULL AND role = 'owner' AND action = 'assigned') OR (assignment_source = 'authorized' AND actor_membership_id IS NOT NULL))
);
-- The migration role granted these temporary column privileges and owns the
-- referenced table, so it must revoke them before returning to the helper role.
RESET ROLE;
REVOKE REFERENCES (business_id, id) ON public.business_memberships FROM __OWNER__;
SET LOCAL ROLE __OWNER__;
CREATE INDEX authorization_audits_business_time_idx ON public.authorization_audits (business_id, occurred_at, id);

ALTER TABLE public.business_membership_roles ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.authorization_audits ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.business_membership_roles FORCE ROW LEVEL SECURITY;
ALTER TABLE public.authorization_audits FORCE ROW LEVEL SECURITY;
CREATE POLICY membership_roles_owner_access ON public.business_membership_roles TO __OWNER__ USING (true) WITH CHECK (true);
CREATE POLICY authorization_audits_owner_access ON public.authorization_audits TO __OWNER__ USING (true) WITH CHECK (true);
REVOKE ALL ON public.business_membership_roles, public.authorization_audits FROM PUBLIC, __APP__;
REVOKE ALL ON SEQUENCE public.authorization_audits_id_seq FROM PUBLIC, __APP__;

ALTER TABLE public.business_membership_roles OWNER TO __OWNER__;
ALTER TABLE public.authorization_audits OWNER TO __OWNER__;
ALTER SEQUENCE public.authorization_audits_id_seq OWNER TO __OWNER__;

-- Preserve active legacy owners. Generic staff and customers are intentionally
-- left unassigned. Migration-created assignments have no fabricated actor.
INSERT INTO public.business_membership_roles (business_id, membership_id, role, assignment_source)
SELECT business_id, id, 'owner', 'migration'
FROM public.business_memberships WHERE status = 'active' AND role = 'owner'
ON CONFLICT DO NOTHING;
INSERT INTO public.authorization_audits (business_id, target_membership_id, actor_membership_id, role, action, assignment_source)
SELECT business_id, id, NULL, 'owner', 'assigned', 'migration'
FROM public.business_memberships WHERE status = 'active' AND role = 'owner'
  AND EXISTS (SELECT 1 FROM public.business_membership_roles r WHERE r.business_id = business_memberships.business_id AND r.membership_id = business_memberships.id AND r.role = 'owner' AND r.assignment_source = 'migration');

CREATE FUNCTION riceflow_private.effective_business_roles(p_actor bigint, p_business bigint)
RETURNS TABLE(role text) LANGUAGE sql VOLATILE SECURITY DEFINER
SET search_path = pg_catalog, riceflow_private, pg_temp
AS $$
    SELECT r.role::text
    FROM public.business_memberships m
    JOIN public.business_membership_roles r ON r.business_id = m.business_id AND r.membership_id = m.id
    WHERE m.user_id = p_actor AND m.business_id = p_business AND m.status = 'active'
      AND (riceflow_private.context_matches(p_actor, p_business, 'seller') IS TRUE
           OR riceflow_private.context_matches(p_actor, NULL, 'discover') IS TRUE)
$$;

CREATE OR REPLACE FUNCTION riceflow_private.context_allows(target_business bigint, required_scope text)
RETURNS boolean LANGUAGE sql VOLATILE SECURITY DEFINER
SET search_path = pg_catalog, riceflow_private, pg_temp
AS $$
 SELECT CASE
   WHEN c IS NULL THEN false
   WHEN required_scope = 'discover' THEN c->>'scope' = 'discover' AND c->'business' = 'null'::jsonb AND EXISTS (
       SELECT 1 FROM public.business_memberships m JOIN public.business_membership_roles r ON r.business_id = m.business_id AND r.membership_id = m.id
       WHERE m.user_id = (c->>'actor')::bigint AND m.business_id = target_business AND m.status = 'active' AND r.role IN ('owner','inventory_staff','cashier'))
   WHEN required_scope = 'seller' THEN c->>'scope' = 'seller' AND (c->>'business')::bigint = target_business AND EXISTS (
       SELECT 1 FROM public.business_memberships m JOIN public.business_membership_roles r ON r.business_id = m.business_id AND r.membership_id = m.id
       WHERE m.user_id = (c->>'actor')::bigint AND m.business_id = target_business AND m.status = 'active' AND r.role IN ('owner','inventory_staff','cashier'))
   ELSE false END FROM (SELECT riceflow_private.context_claims() c) q
$$;

CREATE FUNCTION riceflow_private.assign_business_role(p_business bigint, p_target_user bigint, p_role text)
RETURNS boolean LANGUAGE plpgsql VOLATILE SECURITY DEFINER
SET search_path = pg_catalog, riceflow_private, pg_temp
AS $$
DECLARE actor bigint := riceflow_private.context_actor(); actor_membership bigint; target_membership bigint; inserted integer;
BEGIN
    IF actor IS NULL OR p_business IS NULL OR p_target_user IS NULL OR p_role IS NULL OR p_role NOT IN ('inventory_staff','cashier') OR riceflow_private.context_matches(actor, p_business, 'seller') IS NOT TRUE THEN
        RAISE EXCEPTION 'Unauthorized role assignment' USING ERRCODE = '42501';
    END IF;
    -- Membership rows are immutable to runtime roles. Advisory locks serialize
    -- role changes for the actor/target pair without requiring membership DML.
    -- Any future membership status mutation must acquire the target's same key.
    PERFORM pg_advisory_xact_lock(hashtextextended('riceflow:membership-role:' || p_business::text || ':' || LEAST(actor, p_target_user)::text, 0));
    IF actor <> p_target_user THEN
        PERFORM pg_advisory_xact_lock(hashtextextended('riceflow:membership-role:' || p_business::text || ':' || GREATEST(actor, p_target_user)::text, 0));
    END IF;
    SELECT id INTO actor_membership FROM public.business_memberships WHERE business_id = p_business AND user_id = actor AND status = 'active';
    IF actor_membership IS NULL THEN RAISE EXCEPTION 'Active owner membership required' USING ERRCODE = '42501'; END IF;
    IF NOT EXISTS (SELECT 1 FROM public.business_membership_roles WHERE business_id = p_business AND membership_id = actor_membership AND role = 'owner') THEN
        RAISE EXCEPTION 'Owner permission required' USING ERRCODE = '42501';
    END IF;
    SELECT id INTO target_membership FROM public.business_memberships WHERE business_id = p_business AND user_id = p_target_user AND status = 'active' AND role = 'staff';
    IF target_membership IS NULL THEN RAISE EXCEPTION 'Active same-business staff membership required' USING ERRCODE = '42501'; END IF;
    INSERT INTO public.business_membership_roles (business_id, membership_id, role, assignment_source)
    VALUES (p_business, target_membership, p_role, 'authorized') ON CONFLICT DO NOTHING;
    GET DIAGNOSTICS inserted = ROW_COUNT;
    IF inserted = 1 THEN
        INSERT INTO public.authorization_audits (business_id, target_membership_id, actor_membership_id, role, action, assignment_source)
        VALUES (p_business, target_membership, actor_membership, p_role, 'assigned', 'authorized');
    END IF;
    RETURN inserted = 1;
END $$;

CREATE FUNCTION riceflow_private.revoke_business_role(p_business bigint, p_target_user bigint, p_role text)
RETURNS boolean LANGUAGE plpgsql VOLATILE SECURITY DEFINER
SET search_path = pg_catalog, riceflow_private, pg_temp
AS $$
DECLARE actor bigint := riceflow_private.context_actor(); actor_membership bigint; target_membership bigint; removed integer;
BEGIN
    IF actor IS NULL OR p_business IS NULL OR p_target_user IS NULL OR p_role IS NULL OR p_role NOT IN ('inventory_staff','cashier') OR riceflow_private.context_matches(actor, p_business, 'seller') IS NOT TRUE THEN
        RAISE EXCEPTION 'Unauthorized role revocation' USING ERRCODE = '42501';
    END IF;
    PERFORM pg_advisory_xact_lock(hashtextextended('riceflow:membership-role:' || p_business::text || ':' || LEAST(actor, p_target_user)::text, 0));
    IF actor <> p_target_user THEN
        PERFORM pg_advisory_xact_lock(hashtextextended('riceflow:membership-role:' || p_business::text || ':' || GREATEST(actor, p_target_user)::text, 0));
    END IF;
    SELECT id INTO actor_membership FROM public.business_memberships WHERE business_id = p_business AND user_id = actor AND status = 'active';
    SELECT id INTO target_membership FROM public.business_memberships WHERE business_id = p_business AND user_id = p_target_user AND status = 'active' AND role = 'staff';
    IF actor_membership IS NULL OR target_membership IS NULL OR NOT EXISTS (SELECT 1 FROM public.business_membership_roles WHERE business_id = p_business AND membership_id = actor_membership AND role = 'owner') THEN
        RAISE EXCEPTION 'Owner permission required' USING ERRCODE = '42501';
    END IF;
    DELETE FROM public.business_membership_roles WHERE business_id = p_business AND membership_id = target_membership AND role = p_role;
    GET DIAGNOSTICS removed = ROW_COUNT;
    IF removed = 1 THEN
        INSERT INTO public.authorization_audits (business_id, target_membership_id, actor_membership_id, role, action, assignment_source)
        VALUES (p_business, target_membership, actor_membership, p_role, 'revoked', 'authorized');
    END IF;
    RETURN removed = 1;
END $$;

REVOKE ALL ON FUNCTION riceflow_private.effective_business_roles(bigint,bigint) FROM PUBLIC;
REVOKE ALL ON FUNCTION riceflow_private.assign_business_role(bigint,bigint,text) FROM PUBLIC;
REVOKE ALL ON FUNCTION riceflow_private.revoke_business_role(bigint,bigint,text) FROM PUBLIC;
REVOKE ALL ON FUNCTION riceflow_private.context_allows(bigint,text) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION riceflow_private.effective_business_roles(bigint,bigint) TO __APP__;
GRANT EXECUTE ON FUNCTION riceflow_private.assign_business_role(bigint,bigint,text) TO __APP__;
GRANT EXECUTE ON FUNCTION riceflow_private.revoke_business_role(bigint,bigint,text) TO __APP__;
GRANT EXECUTE ON FUNCTION riceflow_private.context_allows(bigint,text) TO __APP__;
RESET ROLE;
REVOKE CREATE ON SCHEMA public FROM __OWNER__;
REVOKE CREATE ON DATABASE __DATABASE__ FROM __OWNER__;

DO $$ BEGIN
    IF has_any_column_privilege('__APP__', 'public.business_membership_roles', 'SELECT') THEN
        RAISE EXCEPTION 'RF003_PRIVILEGE_ASSERT:app:business_membership_roles:SELECT:unexpected';
    END IF;
    IF has_any_column_privilege('__APP__', 'public.business_membership_roles', 'INSERT') THEN
        RAISE EXCEPTION 'RF003_PRIVILEGE_ASSERT:app:business_membership_roles:INSERT:unexpected';
    END IF;
    IF has_any_column_privilege('__APP__', 'public.business_membership_roles', 'UPDATE') THEN
        RAISE EXCEPTION 'RF003_PRIVILEGE_ASSERT:app:business_membership_roles:UPDATE:unexpected';
    END IF;
    IF has_table_privilege('__APP__', 'public.business_membership_roles', 'DELETE') THEN
        RAISE EXCEPTION 'RF003_PRIVILEGE_ASSERT:app:business_membership_roles:DELETE:unexpected';
    END IF;
    IF has_any_column_privilege('__APP__', 'public.authorization_audits', 'SELECT') THEN
        RAISE EXCEPTION 'RF003_PRIVILEGE_ASSERT:app:authorization_audits:SELECT:unexpected';
    END IF;
    IF has_any_column_privilege('__APP__', 'public.authorization_audits', 'INSERT') THEN
        RAISE EXCEPTION 'RF003_PRIVILEGE_ASSERT:app:authorization_audits:INSERT:unexpected';
    END IF;
    IF has_any_column_privilege('__APP__', 'public.authorization_audits', 'UPDATE') THEN
        RAISE EXCEPTION 'RF003_PRIVILEGE_ASSERT:app:authorization_audits:UPDATE:unexpected';
    END IF;
    IF has_table_privilege('__APP__', 'public.authorization_audits', 'DELETE') THEN
        RAISE EXCEPTION 'RF003_PRIVILEGE_ASSERT:app:authorization_audits:DELETE:unexpected';
    END IF;
    IF NOT EXISTS (SELECT 1 FROM pg_catalog.pg_class WHERE oid = 'public.business_membership_roles'::regclass AND relrowsecurity) THEN
        RAISE EXCEPTION 'RF003_PRIVILEGE_ASSERT:business_membership_roles:row_security:missing';
    END IF;
    IF NOT EXISTS (SELECT 1 FROM pg_catalog.pg_class WHERE oid = 'public.authorization_audits'::regclass AND relrowsecurity) THEN
        RAISE EXCEPTION 'RF003_PRIVILEGE_ASSERT:authorization_audits:row_security:missing';
    END IF;
    IF NOT EXISTS (SELECT 1 FROM pg_catalog.pg_class WHERE oid = 'public.business_membership_roles'::regclass AND relforcerowsecurity) THEN
        RAISE EXCEPTION 'RF003_PRIVILEGE_ASSERT:business_membership_roles:force_row_security:missing';
    END IF;
    IF NOT EXISTS (SELECT 1 FROM pg_catalog.pg_class WHERE oid = 'public.authorization_audits'::regclass AND relforcerowsecurity) THEN
        RAISE EXCEPTION 'RF003_PRIVILEGE_ASSERT:authorization_audits:force_row_security:missing';
    END IF;
    IF has_database_privilege('__OWNER__', '__DATABASE__', 'CREATE') THEN
        RAISE EXCEPTION 'RF003_PRIVILEGE_ASSERT:rls_owner:database:CREATE:unexpected';
    END IF;
    IF has_schema_privilege('__OWNER__', 'public', 'CREATE') THEN
        RAISE EXCEPTION 'RF003_PRIVILEGE_ASSERT:rls_owner:public_schema:CREATE:unexpected';
    END IF;
    IF has_any_column_privilege('__OWNER__', 'public.business_memberships', 'UPDATE') THEN
        RAISE EXCEPTION 'RF003_PRIVILEGE_ASSERT:rls_owner:business_memberships:UPDATE:unexpected';
    END IF;
    IF has_column_privilege('__OWNER__', 'public.business_memberships', 'business_id', 'REFERENCES') THEN
        RAISE EXCEPTION 'RF003_PRIVILEGE_ASSERT:rls_owner:business_memberships.business_id:REFERENCES:unexpected';
    END IF;
    IF has_column_privilege('__OWNER__', 'public.business_memberships', 'id', 'REFERENCES') THEN
        RAISE EXCEPTION 'RF003_PRIVILEGE_ASSERT:rls_owner:business_memberships.id:REFERENCES:unexpected';
    END IF;
    IF NOT has_table_privilege('__OWNER__', 'public.business_memberships', 'SELECT') THEN
        RAISE EXCEPTION 'RF003_PRIVILEGE_ASSERT:rls_owner:business_memberships:SELECT:missing';
    END IF;
    IF (SELECT relowner FROM pg_catalog.pg_class WHERE oid = 'public.business_memberships'::regclass) <> '__MIGRATOR__'::regrole THEN
        RAISE EXCEPTION 'RF003_PRIVILEGE_ASSERT:migration_role:business_memberships:OWNER:mismatch';
    END IF;
    IF NOT has_function_privilege('__APP__', 'riceflow_private.effective_business_roles(bigint,bigint)', 'EXECUTE') THEN
        RAISE EXCEPTION 'RF003_PRIVILEGE_ASSERT:app:effective_business_roles:EXECUTE:missing';
    END IF;
    IF NOT has_function_privilege('__APP__', 'riceflow_private.assign_business_role(bigint,bigint,text)', 'EXECUTE') THEN
        RAISE EXCEPTION 'RF003_PRIVILEGE_ASSERT:app:assign_business_role:EXECUTE:missing';
    END IF;
    IF NOT has_function_privilege('__APP__', 'riceflow_private.revoke_business_role(bigint,bigint,text)', 'EXECUTE') THEN
        RAISE EXCEPTION 'RF003_PRIVILEGE_ASSERT:app:revoke_business_role:EXECUTE:missing';
    END IF;
    IF NOT has_function_privilege('__APP__', 'riceflow_private.context_allows(bigint,text)', 'EXECUTE') THEN
        RAISE EXCEPTION 'RF003_PRIVILEGE_ASSERT:app:context_allows:EXECUTE:missing';
    END IF;

    IF EXISTS (SELECT 1 FROM pg_catalog.pg_proc p WHERE p.oid = 'riceflow_private.effective_business_roles(bigint,bigint)'::regprocedure AND p.proowner <> '__OWNER__'::regrole) THEN
        RAISE EXCEPTION 'RF003_PRIVILEGE_ASSERT:rls_owner:effective_business_roles:OWNER:unexpected';
    END IF;
    IF EXISTS (SELECT 1 FROM pg_catalog.pg_proc p WHERE p.oid = 'riceflow_private.effective_business_roles(bigint,bigint)'::regprocedure AND NOT p.prosecdef) THEN
        RAISE EXCEPTION 'RF003_PRIVILEGE_ASSERT:rls_owner:effective_business_roles:SECURITY_DEFINER:missing';
    END IF;
    IF EXISTS (SELECT 1 FROM pg_catalog.pg_proc p WHERE p.oid = 'riceflow_private.effective_business_roles(bigint,bigint)'::regprocedure AND p.proconfig IS DISTINCT FROM ARRAY['search_path=pg_catalog, riceflow_private, pg_temp']::text[]) THEN
        RAISE EXCEPTION 'RF003_PRIVILEGE_ASSERT:rls_owner:effective_business_roles:SEARCH_PATH:unexpected';
    END IF;
    IF EXISTS (SELECT 1 FROM pg_catalog.pg_proc p WHERE p.oid = 'riceflow_private.assign_business_role(bigint,bigint,text)'::regprocedure AND p.proowner <> '__OWNER__'::regrole) THEN
        RAISE EXCEPTION 'RF003_PRIVILEGE_ASSERT:rls_owner:assign_business_role:OWNER:unexpected';
    END IF;
    IF EXISTS (SELECT 1 FROM pg_catalog.pg_proc p WHERE p.oid = 'riceflow_private.assign_business_role(bigint,bigint,text)'::regprocedure AND NOT p.prosecdef) THEN
        RAISE EXCEPTION 'RF003_PRIVILEGE_ASSERT:rls_owner:assign_business_role:SECURITY_DEFINER:missing';
    END IF;
    IF EXISTS (SELECT 1 FROM pg_catalog.pg_proc p WHERE p.oid = 'riceflow_private.assign_business_role(bigint,bigint,text)'::regprocedure AND p.proconfig IS DISTINCT FROM ARRAY['search_path=pg_catalog, riceflow_private, pg_temp']::text[]) THEN
        RAISE EXCEPTION 'RF003_PRIVILEGE_ASSERT:rls_owner:assign_business_role:SEARCH_PATH:unexpected';
    END IF;
    IF EXISTS (SELECT 1 FROM pg_catalog.pg_proc p WHERE p.oid = 'riceflow_private.revoke_business_role(bigint,bigint,text)'::regprocedure AND p.proowner <> '__OWNER__'::regrole) THEN
        RAISE EXCEPTION 'RF003_PRIVILEGE_ASSERT:rls_owner:revoke_business_role:OWNER:unexpected';
    END IF;
    IF EXISTS (SELECT 1 FROM pg_catalog.pg_proc p WHERE p.oid = 'riceflow_private.revoke_business_role(bigint,bigint,text)'::regprocedure AND NOT p.prosecdef) THEN
        RAISE EXCEPTION 'RF003_PRIVILEGE_ASSERT:rls_owner:revoke_business_role:SECURITY_DEFINER:missing';
    END IF;
    IF EXISTS (SELECT 1 FROM pg_catalog.pg_proc p WHERE p.oid = 'riceflow_private.revoke_business_role(bigint,bigint,text)'::regprocedure AND p.proconfig IS DISTINCT FROM ARRAY['search_path=pg_catalog, riceflow_private, pg_temp']::text[]) THEN
        RAISE EXCEPTION 'RF003_PRIVILEGE_ASSERT:rls_owner:revoke_business_role:SEARCH_PATH:unexpected';
    END IF;
    IF EXISTS (SELECT 1 FROM pg_catalog.pg_proc p WHERE p.oid = 'riceflow_private.context_allows(bigint,text)'::regprocedure AND p.proowner <> '__OWNER__'::regrole) THEN
        RAISE EXCEPTION 'RF003_PRIVILEGE_ASSERT:rls_owner:context_allows:OWNER:unexpected';
    END IF;
    IF EXISTS (SELECT 1 FROM pg_catalog.pg_proc p WHERE p.oid = 'riceflow_private.context_allows(bigint,text)'::regprocedure AND NOT p.prosecdef) THEN
        RAISE EXCEPTION 'RF003_PRIVILEGE_ASSERT:rls_owner:context_allows:SECURITY_DEFINER:missing';
    END IF;
    IF EXISTS (SELECT 1 FROM pg_catalog.pg_proc p WHERE p.oid = 'riceflow_private.context_allows(bigint,text)'::regprocedure AND p.proconfig IS DISTINCT FROM ARRAY['search_path=pg_catalog, riceflow_private, pg_temp']::text[]) THEN
        RAISE EXCEPTION 'RF003_PRIVILEGE_ASSERT:rls_owner:context_allows:SEARCH_PATH:unexpected';
    END IF;
    IF EXISTS (SELECT 1 FROM pg_catalog.pg_proc p CROSS JOIN LATERAL pg_catalog.aclexplode(coalesce(p.proacl, pg_catalog.acldefault('f', p.proowner))) acl WHERE p.oid = 'riceflow_private.effective_business_roles(bigint,bigint)'::regprocedure AND acl.grantee NOT IN ('__OWNER__'::regrole, '__APP__'::regrole)) THEN
        RAISE EXCEPTION 'RF003_PRIVILEGE_ASSERT:app_and_rls_owner:effective_business_roles:ACL_GRANTEE:unapproved';
    END IF;
    IF EXISTS (SELECT 1 FROM pg_catalog.pg_proc p CROSS JOIN LATERAL pg_catalog.aclexplode(coalesce(p.proacl, pg_catalog.acldefault('f', p.proowner))) acl WHERE p.oid = 'riceflow_private.effective_business_roles(bigint,bigint)'::regprocedure AND acl.grantee = 0) THEN
        RAISE EXCEPTION 'RF003_PRIVILEGE_ASSERT:PUBLIC:effective_business_roles:EXECUTE:unexpected';
    END IF;
    IF EXISTS (SELECT 1 FROM pg_catalog.pg_proc p CROSS JOIN LATERAL pg_catalog.aclexplode(coalesce(p.proacl, pg_catalog.acldefault('f', p.proowner))) acl WHERE p.oid = 'riceflow_private.effective_business_roles(bigint,bigint)'::regprocedure AND acl.privilege_type <> 'EXECUTE') THEN
        RAISE EXCEPTION 'RF003_PRIVILEGE_ASSERT:app_and_rls_owner:effective_business_roles:NON_EXECUTE_PRIVILEGE:unexpected';
    END IF;
    IF EXISTS (SELECT 1 FROM pg_catalog.pg_proc p CROSS JOIN LATERAL pg_catalog.aclexplode(coalesce(p.proacl, pg_catalog.acldefault('f', p.proowner))) acl WHERE p.oid = 'riceflow_private.assign_business_role(bigint,bigint,text)'::regprocedure AND acl.grantee NOT IN ('__OWNER__'::regrole, '__APP__'::regrole)) THEN
        RAISE EXCEPTION 'RF003_PRIVILEGE_ASSERT:app_and_rls_owner:assign_business_role:ACL_GRANTEE:unapproved';
    END IF;
    IF EXISTS (SELECT 1 FROM pg_catalog.pg_proc p CROSS JOIN LATERAL pg_catalog.aclexplode(coalesce(p.proacl, pg_catalog.acldefault('f', p.proowner))) acl WHERE p.oid = 'riceflow_private.assign_business_role(bigint,bigint,text)'::regprocedure AND acl.grantee = 0) THEN
        RAISE EXCEPTION 'RF003_PRIVILEGE_ASSERT:PUBLIC:assign_business_role:EXECUTE:unexpected';
    END IF;
    IF EXISTS (SELECT 1 FROM pg_catalog.pg_proc p CROSS JOIN LATERAL pg_catalog.aclexplode(coalesce(p.proacl, pg_catalog.acldefault('f', p.proowner))) acl WHERE p.oid = 'riceflow_private.assign_business_role(bigint,bigint,text)'::regprocedure AND acl.privilege_type <> 'EXECUTE') THEN
        RAISE EXCEPTION 'RF003_PRIVILEGE_ASSERT:app_and_rls_owner:assign_business_role:NON_EXECUTE_PRIVILEGE:unexpected';
    END IF;
    IF EXISTS (SELECT 1 FROM pg_catalog.pg_proc p CROSS JOIN LATERAL pg_catalog.aclexplode(coalesce(p.proacl, pg_catalog.acldefault('f', p.proowner))) acl WHERE p.oid = 'riceflow_private.revoke_business_role(bigint,bigint,text)'::regprocedure AND acl.grantee NOT IN ('__OWNER__'::regrole, '__APP__'::regrole)) THEN
        RAISE EXCEPTION 'RF003_PRIVILEGE_ASSERT:app_and_rls_owner:revoke_business_role:ACL_GRANTEE:unapproved';
    END IF;
    IF EXISTS (SELECT 1 FROM pg_catalog.pg_proc p CROSS JOIN LATERAL pg_catalog.aclexplode(coalesce(p.proacl, pg_catalog.acldefault('f', p.proowner))) acl WHERE p.oid = 'riceflow_private.revoke_business_role(bigint,bigint,text)'::regprocedure AND acl.grantee = 0) THEN
        RAISE EXCEPTION 'RF003_PRIVILEGE_ASSERT:PUBLIC:revoke_business_role:EXECUTE:unexpected';
    END IF;
    IF EXISTS (SELECT 1 FROM pg_catalog.pg_proc p CROSS JOIN LATERAL pg_catalog.aclexplode(coalesce(p.proacl, pg_catalog.acldefault('f', p.proowner))) acl WHERE p.oid = 'riceflow_private.revoke_business_role(bigint,bigint,text)'::regprocedure AND acl.privilege_type <> 'EXECUTE') THEN
        RAISE EXCEPTION 'RF003_PRIVILEGE_ASSERT:app_and_rls_owner:revoke_business_role:NON_EXECUTE_PRIVILEGE:unexpected';
    END IF;
    IF EXISTS (SELECT 1 FROM pg_catalog.pg_proc p CROSS JOIN LATERAL pg_catalog.aclexplode(coalesce(p.proacl, pg_catalog.acldefault('f', p.proowner))) acl WHERE p.oid = 'riceflow_private.context_allows(bigint,text)'::regprocedure AND acl.grantee NOT IN ('__OWNER__'::regrole, '__APP__'::regrole)) THEN
        RAISE EXCEPTION 'RF003_PRIVILEGE_ASSERT:app_and_rls_owner:context_allows:ACL_GRANTEE:unapproved';
    END IF;
    IF EXISTS (SELECT 1 FROM pg_catalog.pg_proc p CROSS JOIN LATERAL pg_catalog.aclexplode(coalesce(p.proacl, pg_catalog.acldefault('f', p.proowner))) acl WHERE p.oid = 'riceflow_private.context_allows(bigint,text)'::regprocedure AND acl.grantee = 0) THEN
        RAISE EXCEPTION 'RF003_PRIVILEGE_ASSERT:PUBLIC:context_allows:EXECUTE:unexpected';
    END IF;
    IF EXISTS (SELECT 1 FROM pg_catalog.pg_proc p CROSS JOIN LATERAL pg_catalog.aclexplode(coalesce(p.proacl, pg_catalog.acldefault('f', p.proowner))) acl WHERE p.oid = 'riceflow_private.context_allows(bigint,text)'::regprocedure AND acl.privilege_type <> 'EXECUTE') THEN
        RAISE EXCEPTION 'RF003_PRIVILEGE_ASSERT:app_and_rls_owner:context_allows:NON_EXECUTE_PRIVILEGE:unexpected';
    END IF;
END $$;
SQL;
        $sql = str_replace(['__APP__', '__OWNER__', '__DATABASE__', '__MIGRATOR__'], [$profile['app'], $profile['owner'], $identity->db, $profile['migrator']], $sql);
        DB::unprepared($sql);
    }

    public function down(): void
    {
        throw new RuntimeException('Membership roles and authorization audit history are forward-only.');
    }
};
