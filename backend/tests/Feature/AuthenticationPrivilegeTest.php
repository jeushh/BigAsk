<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\RequiresRuntimeDatabase;
use Tests\Support\RiceFlowFixtureIds;
use Tests\TestCase;

/** These checks run only under the restricted runtime identity in CI. */
final class AuthenticationPrivilegeTest extends TestCase
{
    use RequiresRuntimeDatabase;

    public function test_token_functions_reject_unsigned_context(): void
    {
        $this->assertPermissionDenied(fn () => DB::selectOne('SELECT riceflow_private.issue_personal_token(?, ?)', ['test', str_repeat('a', 64)]));
    }

    public function test_runtime_role_cannot_read_token_ids(): void
    {
        $this->assertPermissionDenied(fn () => DB::table('personal_access_tokens')->select('id')->get());
    }

    public function test_runtime_role_cannot_enumerate_user_records_or_password_hashes(): void
    {
        $this->assertPermissionDenied(fn () => DB::table('users')->select(['id', 'email', 'password'])->get());
    }

    public function test_runtime_role_cannot_read_a_password_hash_by_known_user_id(): void
    {
        $this->assertPermissionDenied(fn () => DB::table('users')->where('id', RiceFlowFixtureIds::OWNER_A)->value('password'));
    }

    public function test_runtime_role_cannot_modify_another_users_credentials(): void
    {
        $this->assertPermissionDenied(fn () => DB::table('users')->where('id', RiceFlowFixtureIds::OWNER_A)->update(['password' => 'unusable-test-value']));
    }

    public function test_runtime_role_cannot_elevate_its_own_business_membership(): void
    {
        $this->assertPermissionDenied(fn () => DB::table('business_memberships')->where('business_id', RiceFlowFixtureIds::BUSINESS_A)
            ->where('user_id', RiceFlowFixtureIds::SHARED_STAFF)->update(['role' => 'owner', 'status' => 'active']));
    }

    public function test_runtime_role_cannot_read_or_modify_role_assignments_or_audit_history(): void
    {
        $this->assertPermissionDenied(fn () => DB::table('business_membership_roles')->select('role')->get());
        $this->assertPermissionDenied(fn () => DB::table('authorization_audits')->select('id')->get());
        $this->assertPermissionDenied(fn () => DB::table('authorization_audits')->delete());
    }

    public function test_post_grant_membership_role_boundaries_are_effective_for_both_runtime_roles(): void
    {
        $result = DB::selectOne(<<<'SQL'
            WITH identities AS (
                SELECT 'riceflow_test_app'::regrole::oid AS app,
                       'riceflow_test_auth'::regrole::oid AS auth,
                       'riceflow_test_rls_owner'::regrole::oid AS helper
            ), objects (id) AS (
                VALUES ('public.business_membership_roles'::regclass),
                       ('public.authorization_audits'::regclass)
            ), functions (id) AS (
                VALUES ('riceflow_private.effective_business_roles(bigint,bigint)'::regprocedure),
                       ('riceflow_private.assign_business_role(bigint,bigint,text)'::regprocedure),
                       ('riceflow_private.revoke_business_role(bigint,bigint,text)'::regprocedure),
                       ('riceflow_private.context_allows(bigint,text)'::regprocedure)
            )
            SELECT current_database() = 'riceflow_test' AND current_user = 'riceflow_test_app'
                    AND session_user = current_user AS identity_ok,
                (SELECT count(*) = 2 FROM objects o JOIN pg_class c ON c.oid = o.id
                    WHERE c.relowner = i.helper AND c.relrowsecurity AND c.relforcerowsecurity) AS tables_ok,
                (SELECT count(*) = 4 FROM objects o CROSS JOIN (VALUES (i.app), (i.auth)) AS r(id)
                    WHERE NOT has_table_privilege(r.id, o.id, 'SELECT, INSERT, UPDATE, DELETE, TRUNCATE, REFERENCES, TRIGGER, MAINTAIN')
                      AND NOT has_any_column_privilege(r.id, o.id, 'SELECT, INSERT, UPDATE, REFERENCES')) AS access_ok,
                (SELECT count(*) = 4 FROM functions f JOIN pg_proc p ON p.oid = f.id
                    WHERE p.proowner = i.helper AND p.prosecdef
                      AND has_function_privilege(i.app, p.oid, 'EXECUTE')
                      AND NOT has_function_privilege(i.auth, p.oid, 'EXECUTE')) AS functions_ok,
                NOT has_sequence_privilege(i.app, 'public.authorization_audits_id_seq', 'USAGE, SELECT, UPDATE')
                    AND NOT has_sequence_privilege(i.auth, 'public.authorization_audits_id_seq', 'USAGE, SELECT, UPDATE') AS sequence_ok,
                NOT has_any_column_privilege(i.helper, 'public.business_memberships', 'REFERENCES')
                    AND NOT has_schema_privilege(i.helper, 'public', 'CREATE')
                    AND NOT has_database_privilege(i.helper, current_database(), 'CREATE') AS temporary_grants_removed
            FROM identities i
            SQL);

        $this->assertTrue($result->identity_ok);
        $this->assertTrue($result->tables_ok);
        $this->assertTrue($result->access_ok);
        $this->assertTrue($result->functions_ok);
        $this->assertTrue($result->sequence_ok);
        $this->assertTrue($result->temporary_grants_removed);
    }

    public function test_runtime_cannot_advance_token_sequence(): void
    {
        $this->assertPermissionDenied(fn () => DB::selectOne("SELECT nextval('public.personal_access_tokens_id_seq')"));
    }

    public function test_token_writes_are_actor_bound(): void
    {
        $owner = User::query()->findOrFail(RiceFlowFixtureIds::OWNER_A);
        $other = User::query()->findOrFail(RiceFlowFixtureIds::OWNER_B);
        $context = app(TenantContext::class);
        $hash = hash('sha256', random_bytes(32));
        $id = $context->run($owner, null, fn () => DB::selectOne('SELECT riceflow_private.issue_personal_token(?, ?) AS id', ['actor-bound-test', $hash])->id, 'actor');
        try {
            $this->assertFalse($context->run($other, null, fn () => DB::selectOne('SELECT riceflow_private.touch_personal_token(?) AS result', [$id])->result, 'actor'));
            $this->assertFalse($context->run($other, null, fn () => DB::selectOne('SELECT riceflow_private.revoke_personal_token(?) AS result', [$id])->result, 'actor'));
            $this->assertTrue($context->run($owner, null, fn () => DB::selectOne('SELECT riceflow_private.touch_personal_token(?) AS result', [$id])->result, 'actor'));
            $this->assertTrue($context->run($owner, null, fn () => DB::selectOne('SELECT riceflow_private.revoke_personal_token(?) AS result', [$id])->result, 'actor'));
            $this->assertFalse($context->run($owner, null, fn () => DB::selectOne('SELECT riceflow_private.touch_personal_token(?) AS result', [$id])->result, 'actor'));
        } finally {
            $context->run($owner, null, fn () => DB::selectOne('SELECT riceflow_private.revoke_personal_token(?)', [$id]), 'actor');
        }
    }

    private function assertPermissionDenied(callable $operation): void
    {
        try {
            $operation();
        } catch (QueryException $exception) {
            $this->assertSame('42501', (string) ($exception->errorInfo[0] ?? $exception->getCode()));

            return;
        }
        $this->fail('Expected PostgreSQL permission denial.');
    }
}
