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
