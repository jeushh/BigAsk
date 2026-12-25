\set ON_ERROR_STOP on
\pset pager off
\pset null '(none)'
\x on

BEGIN READ ONLY;
SET LOCAL search_path = pg_catalog;
DO $guard$
BEGIN
  IF current_database() IS DISTINCT FROM 'riceflow_test'
     OR current_user IS DISTINCT FROM 'riceflow_test_migrator'
     OR session_user IS DISTINCT FROM 'riceflow_test_migrator'
     OR inet_server_addr() IS DISTINCT FROM '127.0.0.1'::inet
     OR inet_server_port() IS DISTINCT FROM 5432
     OR current_setting('server_version_num')::integer NOT BETWEEN 180000 AND 189999
     OR current_setting('transaction_read_only') IS DISTINCT FROM 'on' THEN
    RAISE EXCEPTION 'Unexpected guarded PostgreSQL 18 test database identity';
  END IF;
END
$guard$;

-- Both the previous verifier expectations and the source-derived correction
-- are shown to distinguish a rendering mismatch from a catalog deviation.
WITH expected(relation_name, constraint_name, kind, key_columns, approved_predicate, h5_definition, h6_definition) AS (
  VALUES
    ('authorization_audits', 'authorization_audits_action_check', 'c', NULL::text[], 'action IN (''assigned'',''revoked'')', 'CHECK (((action)::text = ANY ((ARRAY[''assigned''::character varying, ''revoked''::character varying])::text[])))', 'CHECK (((action)::text = ANY ((ARRAY[''assigned''::character varying, ''revoked''::character varying])::text[])))'),
    ('authorization_audits', 'authorization_audits_action_not_null', 'n', ARRAY['action']::text[], NULL, NULL, NULL),
    ('authorization_audits', 'authorization_audits_assignment_source_check', 'c', NULL::text[], 'assignment_source IN (''migration'',''authorized'')', 'CHECK (((assignment_source)::text = ANY ((ARRAY[''migration''::character varying, ''authorized''::character varying])::text[])))', 'CHECK (((assignment_source)::text = ANY ((ARRAY[''migration''::character varying, ''authorized''::character varying])::text[])))'),
    ('authorization_audits', 'authorization_audits_assignment_source_not_null', 'n', ARRAY['assignment_source']::text[], NULL, NULL, NULL),
    ('authorization_audits', 'authorization_audits_business_id_actor_membership_id_fkey', 'f', ARRAY['business_id', 'actor_membership_id']::text[], NULL, NULL, NULL),
    ('authorization_audits', 'authorization_audits_business_id_not_null', 'n', ARRAY['business_id']::text[], NULL, NULL, NULL),
    ('authorization_audits', 'authorization_audits_business_id_target_membership_id_fkey', 'f', ARRAY['business_id', 'target_membership_id']::text[], NULL, NULL, NULL),
    ('authorization_audits', 'authorization_audits_check', 'c', NULL::text[], '(assignment_source = ''migration'' AND actor_membership_id IS NULL AND role = ''owner'' AND action = ''assigned'') OR (assignment_source = ''authorized'' AND actor_membership_id IS NOT NULL)', 'CHECK ((((assignment_source)::text = ''migration''::text AND actor_membership_id IS NULL AND (role)::text = ''owner''::text AND (action)::text = ''assigned''::text) OR ((assignment_source)::text = ''authorized''::text AND actor_membership_id IS NOT NULL)))', 'CHECK (((((assignment_source)::text = ''migration''::text) AND (actor_membership_id IS NULL) AND ((role)::text = ''owner''::text) AND ((action)::text = ''assigned''::text)) OR (((assignment_source)::text = ''authorized''::text) AND (actor_membership_id IS NOT NULL))))'),
    ('authorization_audits', 'authorization_audits_id_not_null', 'n', ARRAY['id']::text[], NULL, NULL, NULL),
    ('authorization_audits', 'authorization_audits_occurred_at_not_null', 'n', ARRAY['occurred_at']::text[], NULL, NULL, NULL),
    ('authorization_audits', 'authorization_audits_pkey', 'p', ARRAY['id']::text[], NULL, NULL, NULL),
    ('authorization_audits', 'authorization_audits_role_check', 'c', NULL::text[], 'role IN (''owner'',''inventory_staff'',''cashier'')', 'CHECK (((role)::text = ANY ((ARRAY[''owner''::character varying, ''inventory_staff''::character varying, ''cashier''::character varying])::text[])))', 'CHECK (((role)::text = ANY ((ARRAY[''owner''::character varying, ''inventory_staff''::character varying, ''cashier''::character varying])::text[])))'),
    ('authorization_audits', 'authorization_audits_role_not_null', 'n', ARRAY['role']::text[], NULL, NULL, NULL),
    ('authorization_audits', 'authorization_audits_target_membership_id_not_null', 'n', ARRAY['target_membership_id']::text[], NULL, NULL, NULL),
    ('business_membership_roles', 'business_membership_roles_assigned_at_not_null', 'n', ARRAY['assigned_at']::text[], NULL, NULL, NULL),
    ('business_membership_roles', 'business_membership_roles_assignment_source_check', 'c', NULL::text[], 'assignment_source IN (''migration'',''authorized'')', 'CHECK (((assignment_source)::text = ANY ((ARRAY[''migration''::character varying, ''authorized''::character varying])::text[])))', 'CHECK (((assignment_source)::text = ANY ((ARRAY[''migration''::character varying, ''authorized''::character varying])::text[])))'),
    ('business_membership_roles', 'business_membership_roles_assignment_source_not_null', 'n', ARRAY['assignment_source']::text[], NULL, NULL, NULL),
    ('business_membership_roles', 'business_membership_roles_business_id_membership_id_fkey', 'f', ARRAY['business_id', 'membership_id']::text[], NULL, NULL, NULL),
    ('business_membership_roles', 'business_membership_roles_business_id_not_null', 'n', ARRAY['business_id']::text[], NULL, NULL, NULL),
    ('business_membership_roles', 'business_membership_roles_check', 'c', NULL::text[], 'assignment_source <> ''migration'' OR role = ''owner''', 'CHECK (((assignment_source)::text <> ''migration''::text) OR ((role)::text = ''owner''::text))', 'CHECK ((((assignment_source)::text <> ''migration''::text) OR ((role)::text = ''owner''::text)))'),
    ('business_membership_roles', 'business_membership_roles_membership_id_not_null', 'n', ARRAY['membership_id']::text[], NULL, NULL, NULL),
    ('business_membership_roles', 'business_membership_roles_pkey', 'p', ARRAY['business_id', 'membership_id', 'role']::text[], NULL, NULL, NULL),
    ('business_membership_roles', 'business_membership_roles_role_check', 'c', NULL::text[], 'role IN (''owner'',''inventory_staff'',''cashier'')', 'CHECK (((role)::text = ANY ((ARRAY[''owner''::character varying, ''inventory_staff''::character varying, ''cashier''::character varying])::text[])))', 'CHECK (((role)::text = ANY ((ARRAY[''owner''::character varying, ''inventory_staff''::character varying, ''cashier''::character varying])::text[])))'),
    ('business_membership_roles', 'business_membership_roles_role_not_null', 'n', ARRAY['role']::text[], NULL, NULL, NULL),
    ('business_memberships', 'business_memberships_business_id_id_unique', 'u', ARRAY['business_id', 'id']::text[], NULL, NULL, NULL)
), actual AS (
  SELECT r.relname::text AS relation_name, c.conname::text AS constraint_name,
    c.oid, c.contype::text AS kind, c.convalidated, c.conenforced, c.condeferrable, c.condeferred, c.conperiod,
    ARRAY(SELECT a.attname::text FROM unnest(c.conkey) WITH ORDINALITY AS k(attnum, ord)
          JOIN pg_attribute a ON a.attrelid = c.conrelid AND a.attnum = k.attnum ORDER BY k.ord) AS key_columns,
    CASE WHEN c.contype = 'f' THEN c.confrelid::regclass::text END AS referenced_relation,
    ARRAY(SELECT a.attname::text FROM unnest(c.confkey) WITH ORDINALITY AS k(attnum, ord)
          JOIN pg_attribute a ON a.attrelid = c.confrelid AND a.attnum = k.attnum ORDER BY k.ord) AS referenced_columns,
    c.confdeltype, c.confupdtype, c.confmatchtype,
    CASE WHEN c.contype = 'c' THEN pg_get_expr(c.conbin, c.conrelid, false) END AS expression,
    pg_get_constraintdef(c.oid, false) AS definition
  FROM pg_constraint c
  JOIN pg_class r ON r.oid = c.conrelid
  JOIN pg_namespace n ON n.oid = r.relnamespace
  WHERE n.nspname = 'public'
    AND (r.relname IN ('business_membership_roles', 'authorization_audits')
      OR (r.relname = 'business_memberships' AND c.conname = 'business_memberships_business_id_id_unique'))
)
SELECT relation_name, constraint_name, e.kind AS expected_kind, a.kind AS actual_kind,
  e.key_columns AS expected_columns, a.key_columns AS actual_columns,
  a.convalidated, a.conenforced, a.condeferrable, a.condeferred, a.conperiod,
  a.referenced_relation, a.referenced_columns, a.confdeltype, a.confupdtype, a.confmatchtype,
  e.approved_predicate,
  CASE WHEN e.kind = 'c' THEN a.expression END AS actual_deparsed_expression,
  CASE WHEN e.kind = 'c' THEN a.definition END AS actual_definition,
  e.h5_definition, e.h6_definition,
  CASE WHEN e.kind = 'c' THEN a.definition IS NOT DISTINCT FROM e.h5_definition END AS matches_h5_definition,
  array_remove(ARRAY[
    CASE WHEN e.kind IS NULL THEN 'unexpected constraint' END,
    CASE WHEN a.oid IS NULL THEN 'missing constraint' END,
    CASE WHEN a.oid IS NOT NULL AND a.kind IS DISTINCT FROM e.kind THEN 'constraint type' END,
    CASE WHEN a.oid IS NOT NULL AND (NOT a.convalidated OR NOT a.conenforced
               OR a.condeferrable OR a.condeferred OR a.conperiod) THEN 'constraint flags' END,
    CASE WHEN e.key_columns IS NOT NULL AND a.key_columns IS DISTINCT FROM e.key_columns THEN 'key columns' END,
    CASE WHEN e.kind = 'f' AND (a.referenced_relation IS DISTINCT FROM 'public.business_memberships'
               OR a.referenced_columns IS DISTINCT FROM ARRAY['business_id','id']
               OR a.confdeltype IS DISTINCT FROM 'r' OR a.confupdtype IS DISTINCT FROM 'a'
               OR a.confmatchtype IS DISTINCT FROM 's') THEN 'foreign-key target or actions' END,
    CASE WHEN e.kind = 'c' AND a.definition IS DISTINCT FROM e.h6_definition THEN 'CHECK rendering differs from H6 expectation' END
  ], NULL) AS differences
FROM expected e FULL JOIN actual a USING (relation_name, constraint_name)
ORDER BY relation_name, constraint_name;

\x off
WITH expected(relation_name, column_name, not_null) AS (
  VALUES
    ('authorization_audits', 'id', true),
    ('authorization_audits', 'business_id', true),
    ('authorization_audits', 'target_membership_id', true),
    ('authorization_audits', 'actor_membership_id', false),
    ('authorization_audits', 'role', true),
    ('authorization_audits', 'action', true),
    ('authorization_audits', 'assignment_source', true),
    ('authorization_audits', 'occurred_at', true),
    ('business_membership_roles', 'business_id', true),
    ('business_membership_roles', 'membership_id', true),
    ('business_membership_roles', 'role', true),
    ('business_membership_roles', 'assigned_at', true),
    ('business_membership_roles', 'assignment_source', true),
    ('business_memberships', 'business_id', true),
    ('business_memberships', 'id', true)
)
SELECT e.relation_name, e.column_name, e.not_null AS expected_not_null,
  a.attnotnull AS actual_not_null, format_type(a.atttypid, a.atttypmod) AS column_type,
  a.attnotnull IS DISTINCT FROM e.not_null AS differs
FROM expected e
LEFT JOIN pg_attribute a ON a.attrelid = to_regclass('public.' || e.relation_name)
  AND a.attname = e.column_name AND a.attnum > 0 AND NOT a.attisdropped
ORDER BY e.relation_name, e.column_name;

SELECT c.relname, pg_get_userbyid(c.relowner) AS owner, c.relrowsecurity, c.relforcerowsecurity,
  p.polname, p.polcmd, p.polpermissive,
  ARRAY(SELECT CASE WHEN r = 0 THEN 'PUBLIC' ELSE pg_get_userbyid(r)::text END
        FROM unnest(p.polroles) AS roles(r)) AS policy_roles,
  pg_get_expr(p.polqual, p.polrelid, false) IS NOT DISTINCT FROM 'true' AS using_is_true,
  pg_get_expr(p.polwithcheck, p.polrelid, false) IS NOT DISTINCT FROM 'true' AS with_check_is_true
FROM pg_class c LEFT JOIN pg_policy p ON p.polrelid = c.oid
WHERE c.oid IN (to_regclass('public.business_memberships'),
  to_regclass('public.business_membership_roles'), to_regclass('public.authorization_audits'),
  to_regclass('public.authorization_audits_id_seq'))
ORDER BY c.relname, p.polname;

SELECT has_table_privilege('riceflow_test_rls_owner', to_regclass('public.business_memberships'), 'SELECT')
  AS helper_can_select_memberships,
  has_any_column_privilege('riceflow_test_rls_owner', to_regclass('public.business_memberships'), 'UPDATE')
  AS helper_can_update_memberships,
  has_column_privilege('riceflow_test_rls_owner', to_regclass('public.business_memberships'), 'business_id', 'REFERENCES')
  AS helper_can_reference_business_id,
  has_column_privilege('riceflow_test_rls_owner', to_regclass('public.business_memberships'), 'id', 'REFERENCES')
  AS helper_can_reference_membership_id;

COMMIT;
