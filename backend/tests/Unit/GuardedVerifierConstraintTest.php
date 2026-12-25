<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

final class GuardedVerifierConstraintTest extends TestCase
{
    public function test_owner_verifier_matches_postgresql_18_constraint_inventory_and_nullability(): void
    {
        $script = file_get_contents(dirname(__DIR__, 2).'/bin/verify-rf003-test.sh');
        $this->assertIsString($script);

        $expectedNames = [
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
            'business_memberships_business_id_id_unique',
        ];

        $this->assertSame(25, count($expectedNames));
        $sortedExpectedNames = $expectedNames;
        sort($sortedExpectedNames, SORT_STRING);
        $this->assertSame($sortedExpectedNames, $expectedNames);
        $this->assertSame($expectedNames, $this->extractNames(
            $script,
            '/expected_constraint_names text\[\] := ARRAY\[(.*?)\];/s',
        ));
        $this->assertSame('25', $this->extractOne(
            $script,
            '/\(SELECT count\(\*\) = (\d+) FROM pg_constraint WHERE conrelid IN \(/',
        ));
        $stateNames = $this->extractNames(
            $script,
            '/\(SELECT count\(\*\) = 25 FROM pg_constraint WHERE conrelid IN \(.*?AND conname IN \((.*?)\)\) AS role_constraints_exist/s',
        );
        sort($stateNames, SORT_STRING);
        $this->assertSame($expectedNames, $stateNames);

        $expectedNotNull = [
            ['role_table', 'business_id', 'business_membership_roles_business_id_not_null'],
            ['role_table', 'membership_id', 'business_membership_roles_membership_id_not_null'],
            ['role_table', 'role', 'business_membership_roles_role_not_null'],
            ['role_table', 'assigned_at', 'business_membership_roles_assigned_at_not_null'],
            ['role_table', 'assignment_source', 'business_membership_roles_assignment_source_not_null'],
            ['audit_table', 'business_id', 'authorization_audits_business_id_not_null'],
            ['audit_table', 'target_membership_id', 'authorization_audits_target_membership_id_not_null'],
            ['audit_table', 'role', 'authorization_audits_role_not_null'],
            ['audit_table', 'action', 'authorization_audits_action_not_null'],
            ['audit_table', 'assignment_source', 'authorization_audits_assignment_source_not_null'],
            ['audit_table', 'occurred_at', 'authorization_audits_occurred_at_not_null'],
            ['audit_table', 'id', 'authorization_audits_id_not_null'],
        ];
        $this->assertSame($expectedNotNull, $this->extractNotNullMappings($script));
        $this->assertStringContainsString("c.contype <> 'n'", $script);
        $this->assertStringContainsString('NOT c.convalidated OR NOT c.conenforced', $script);
        $this->assertStringContainsString('c.conkey IS DISTINCT FROM ARRAY[a.attnum]::smallint[]', $script);
        $this->assertStringContainsString("WHERE attrelid = audit_table AND attname = 'actor_membership_id'", $script);
        $this->assertStringContainsString("attrelid = 'public.business_memberships'::regclass AND attname = 'business_id'", $script);
        $this->assertStringContainsString("attrelid = 'public.business_memberships'::regclass AND attname = 'id'", $script);
        $this->assertStringContainsString('IS DISTINCT FROM false', $script);

        foreach ([
            'pg_get_constraintdef(c.oid, false)',
            'WITH ORDINALITY',
            'c.confkey',
            "c.confdeltype <> 'r'",
            "c.confupdtype <> 'a'",
            "c.confmatchtype <> 's'",
            'OR conperiod',
        ] as $strictStructuralCheck) {
            $this->assertStringContainsString($strictStructuralCheck, $script);
        }
    }

    public function test_already_applied_migration_state_runs_verification_without_reapplying(): void
    {
        $script = file_get_contents(dirname(__DIR__, 2).'/bin/verify-rf003-test.sh');
        $this->assertIsString($script);
        $this->assertSame('applied', $this->extractOne($script, "/WHEN migration_recorded AND role_table IS NOT NULL.*?THEN '([^']+)'/s"));
        $this->assertSame('already applied; continuing verification only.', $this->extractOne($script, "/echo 'RF-003 membership-role migration is (already applied; continuing verification only\.)'/"));

        preg_match('/^\s*applied\)\s*(.*?)^\s*\*\)/ms', $script, $appliedBranch);
        $this->assertArrayHasKey(1, $appliedBranch);
        $this->assertStringNotContainsString('migrate-rls', $appliedBranch[1]);
        $this->assertStringContainsString('migrate-rls', $script);
    }

    public function test_check_gate_requires_the_complete_postgresql_18_definitions(): void
    {
        $script = file_get_contents(dirname(__DIR__, 2).'/bin/verify-rf003-test.sh');
        $this->assertIsString($script);
        $this->assertSame(7, preg_match_all(
            "/\((role_table|audit_table), '([a-z_]+)', '((?:[^']|'')*)'\)/",
            $script,
            $rows,
            PREG_SET_ORDER,
        ));
        $definitions = [];
        $diagnostic = file_get_contents(dirname(__DIR__, 2).'/bin/diagnose-rf003-catalog.sql');
        $this->assertIsString($diagnostic);
        foreach ($rows as [, $table, $name, $definition]) {
            $definitions[$table.'/'.$name] = str_replace("''", "'", $definition);
            $this->assertMatchesRegularExpression(
                "/^    \('(?:authorization_audits|business_membership_roles)', '{$name}', 'c', .*?, '".preg_quote($definition, '/')."'\),?$/m",
                $diagnostic,
            );
        }

        $role = "CHECK (((role)::text = ANY ((ARRAY['owner'::character varying, 'inventory_staff'::character varying, 'cashier'::character varying])::text[])))";
        $source = "CHECK (((assignment_source)::text = ANY ((ARRAY['migration'::character varying, 'authorized'::character varying])::text[])))";
        $roleSource = "CHECK ((((assignment_source)::text <> 'migration'::text) OR ((role)::text = 'owner'::text)))";
        $audit = "CHECK (((((assignment_source)::text = 'migration'::text) AND (actor_membership_id IS NULL) AND ((role)::text = 'owner'::text) AND ((action)::text = 'assigned'::text)) OR (((assignment_source)::text = 'authorized'::text) AND (actor_membership_id IS NOT NULL))))";
        $this->assertSame([
            'audit_table/authorization_audits_action_check' => "CHECK (((action)::text = ANY ((ARRAY['assigned'::character varying, 'revoked'::character varying])::text[])))",
            'audit_table/authorization_audits_assignment_source_check' => $source,
            'audit_table/authorization_audits_check' => $audit,
            'audit_table/authorization_audits_role_check' => $role,
            'role_table/business_membership_roles_assignment_source_check' => $source,
            'role_table/business_membership_roles_check' => $roleSource,
            'role_table/business_membership_roles_role_check' => $role,
        ], $definitions);

        $this->assertStringContainsString('ON c.conrelid = expected.relid AND c.conname = expected.constraint_name', $script);
        $this->assertStringContainsString("WHERE c.oid IS NULL OR c.contype <> 'c' OR NOT c.convalidated OR NOT c.conenforced\n       OR pg_get_constraintdef(c.oid, false) IS DISTINCT FROM expected.definition", $script);

        foreach ([
            str_replace("'cashier'", "'admin'", $role),
            str_replace(" OR ((role)::text = 'owner'::text)", '', $roleSource),
            str_replace("'authorized'", "'migration'", $audit),
            str_replace(' AND (actor_membership_id IS NULL)', '', $audit),
            str_replace('actor_membership_id IS NOT NULL', 'actor_membership_id IS NULL', $audit),
            'CHECK (true)',
        ] as $alteredDefinition) {
            $this->assertNotContains($alteredDefinition, $definitions);
        }
    }

    public function test_catalog_report_guards_identity_and_keeps_missing_and_unexpected_constraints(): void
    {
        $diagnostic = file_get_contents(dirname(__DIR__, 2).'/bin/diagnose-rf003-catalog.sql');
        $this->assertIsString($diagnostic);
        $this->assertMatchesRegularExpression(
            "/BEGIN READ ONLY;.*?current_database\(\) IS DISTINCT FROM 'riceflow_test'.*?"
            ."current_user IS DISTINCT FROM 'riceflow_test_migrator'.*?session_user IS DISTINCT FROM 'riceflow_test_migrator'.*?"
            ."inet_server_addr\(\) IS DISTINCT FROM '127\.0\.0\.1'::inet.*?inet_server_port\(\) IS DISTINCT FROM 5432.*?"
            ."NOT BETWEEN 180000 AND 189999.*?FULL JOIN actual a USING \(relation_name, constraint_name\)/s",
            $diagnostic,
        );
        $this->assertStringContainsString("THEN 'unexpected constraint'", $diagnostic);
        $this->assertStringContainsString("THEN 'missing constraint'", $diagnostic);
        $this->assertStringNotContainsString('migrate-rls', $diagnostic);
    }

    public function test_backfill_gate_requires_full_parent_visibility_before_counting_missing_rows(): void
    {
        $script = file_get_contents(dirname(__DIR__, 2).'/bin/verify-rf003-test.sh');
        $this->assertIsString($script);
        $this->assertMatchesRegularExpression(
            "/SET LOCAL ROLE riceflow_test_rls_owner;.*?has_table_privilege\(current_user, 'public.business_memberships', 'SELECT'\).*?polcmd = 'r' AND polpermissive.*?pg_get_expr\(polqual, polrelid, false\) = 'true'.*?NOT p.polpermissive.*?SELECT count\(\*\) INTO missing_owner_assignments/s",
            $script,
        );
    }

    /** @return list<string> */
    private function extractNames(string $script, string $pattern): array
    {
        $this->assertSame(1, preg_match($pattern, $script, $matches));
        preg_match_all("/'([a-z0-9_]+)'/", $matches[1], $names);

        return $names[1];
    }

    private function extractOne(string $script, string $pattern): string
    {
        $this->assertSame(1, preg_match($pattern, $script, $matches));

        return $matches[1];
    }

    /** @return list<array{string, string, string}> */
    private function extractNotNullMappings(string $script): array
    {
        $this->assertSame(1, preg_match('/FROM \(VALUES(.*?)\) AS expected_not_null/s', $script, $matches));
        preg_match_all("/\((role_table|audit_table), '([a-z0-9_]+)'::name, '([a-z0-9_]+)'::name\)/", $matches[1], $rows, PREG_SET_ORDER);

        return array_map(static fn (array $row): array => [$row[1], $row[2], $row[3]], $rows);
    }
}
