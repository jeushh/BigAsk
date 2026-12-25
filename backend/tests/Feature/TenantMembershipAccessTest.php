<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\BusinessRoleManagement;
use App\Services\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\RequiresRuntimeDatabase;
use Tests\Support\AuthorizationAuditVerifier;
use Tests\Support\RiceFlowFixtureIds;
use Tests\TestCase;

/** Fictional two-business fixtures exercising seller membership boundaries. */
final class TenantMembershipAccessTest extends TestCase
{
    use RequiresRuntimeDatabase;

    private User $ownerA;

    private User $ownerB;

    private User $shared;

    private User $buyer;

    private User $revokedOwner;

    private User $unrelated;

    private int $businessA;

    private int $businessB;

    private int $productA;

    private int $productB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ownerA = User::query()->where('email', 'fixture-owner-a@riceflow.test')->firstOrFail();
        $this->ownerB = User::query()->where('email', 'fixture-owner-b@riceflow.test')->firstOrFail();
        $this->shared = User::query()->where('email', 'fixture-shared@riceflow.test')->firstOrFail();
        $this->buyer = User::query()->where('email', 'fixture-buyer@riceflow.test')->firstOrFail();
        $revoked = User::query()->where('email', 'fixture-revoked@riceflow.test')->firstOrFail();
        $unrelated = User::query()->where('email', 'fixture-unrelated@riceflow.test')->firstOrFail();
        $this->businessA = RiceFlowFixtureIds::BUSINESS_A;
        $this->businessB = RiceFlowFixtureIds::BUSINESS_B;
        $this->productA = RiceFlowFixtureIds::WORKFLOW_PRODUCT_A;
        $this->productB = RiceFlowFixtureIds::WORKFLOW_PRODUCT_B;
        $this->revokedOwner = $revoked;
        $this->unrelated = $unrelated;
    }

    public function test_cashier_web_login_and_pos_access_follow_assigned_role(): void
    {
        $this->withoutVite();
        $roles = app(BusinessRoleManagement::class);
        $this->assertTrue($roles->assign($this->ownerA, $this->businessA, $this->shared->id, 'cashier'));
        try {
            $this->post('/login', ['email' => $this->shared->email, 'password' => 'fictional-only-test-password'])
                ->assertRedirect("/businesses/{$this->businessA}/pos");
            $this->get("/businesses/{$this->businessA}/pos")->assertOk();
            $this->get("/businesses/{$this->businessB}/pos")->assertForbidden();
        } finally {
            $roles->revoke($this->ownerA, $this->businessA, $this->shared->id, 'cashier');
        }
        $this->get("/businesses/{$this->businessA}/pos")->assertForbidden();
    }

    public function test_legacy_generic_staff_membership_is_unassigned_and_denied(): void
    {
        $this->actingAs($this->shared)->getJson("/api/v1/businesses/{$this->businessA}/products")
            ->assertForbidden()->assertJsonMissingPath('data.0.physical_grams');
        $this->getJson("/api/v1/businesses/{$this->businessB}/products")->assertForbidden();
    }

    public function test_owner_receives_detailed_inventory_projection_only_in_their_business(): void
    {
        $this->actingAs($this->ownerA)->getJson("/api/v1/businesses/{$this->businessA}/products")
            ->assertOk()->assertJsonPath('data.0.id', $this->productA)
            ->assertJsonPath('data.0.physical_grams', 0)
            ->assertJsonPath('data.0.reserved_grams', 0)
            ->assertJsonPath('data.0.price_centavos', 125000);
        $this->getJson("/api/v1/businesses/{$this->businessB}/products")->assertForbidden();
    }

    public function test_owner_assigned_cashier_receives_restricted_projection_and_revocation_removes_access(): void
    {
        $roles = app(BusinessRoleManagement::class);

        $this->assertTrue($roles->assign($this->ownerA, $this->businessA, $this->shared->id, 'cashier'));
        try {
            $this->actingAs($this->shared)->getJson("/api/v1/businesses/{$this->businessA}/products")
                ->assertOk()->assertJsonPath('data.0.id', $this->productA)
                ->assertJsonMissingPath('data.0.physical_grams')
                ->assertJsonMissingPath('data.0.reserved_grams')
                ->assertJsonPath('data.0.available_grams', 0)
                ->assertJsonPath('data.0.price_centavos', 125000);
            $this->getJson("/api/v1/businesses/{$this->businessB}/products")->assertForbidden();
        } finally {
            $this->assertTrue($roles->revoke($this->ownerA, $this->businessA, $this->shared->id, 'cashier'));
        }

        $this->actingAs($this->shared)->getJson("/api/v1/businesses/{$this->businessA}/products")->assertForbidden();
    }

    public function test_combined_cashier_and_inventory_staff_roles_grant_combined_view_without_owner_fields(): void
    {
        $roles = app(BusinessRoleManagement::class);
        $this->assertTrue($roles->assign($this->ownerA, $this->businessA, $this->shared->id, 'cashier'));
        $this->assertTrue($roles->assign($this->ownerA, $this->businessA, $this->shared->id, 'inventory_staff'));

        try {
            $businesses = $this->actingAs($this->shared)->getJson('/api/v1/businesses')->assertOk()
                ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $this->businessA)
                ->assertJsonMissingPath('data.0.role');
            $this->assertEqualsCanonicalizing(['cashier', 'inventory_staff'], $businesses->json('data.0.roles'));
            $this->actingAs($this->shared)->getJson("/api/v1/businesses/{$this->businessA}/products")
                ->assertOk()->assertJsonPath('data.0.id', $this->productA)
                ->assertJsonPath('data.0.physical_grams', 0)
                ->assertJsonPath('data.0.reserved_grams', 0)
                ->assertJsonMissingPath('data.0.supplier_cost_centavos');
            $this->get("/businesses/{$this->businessA}")->assertOk()
                ->assertInertia(fn ($page) => $page->where('suppliers', [])->etc());
        } finally {
            $this->assertTrue($roles->revoke($this->ownerA, $this->businessA, $this->shared->id, 'inventory_staff'));
            $this->assertTrue($roles->revoke($this->ownerA, $this->businessA, $this->shared->id, 'cashier'));
        }
    }

    public function test_role_assignment_is_idempotent_and_rejects_escalation_or_cross_business_targets(): void
    {
        $roles = app(BusinessRoleManagement::class);
        $this->assertTrue($roles->assign($this->ownerA, $this->businessA, $this->shared->id, 'cashier'));
        try {
            $this->assertFalse($roles->assign($this->ownerA, $this->businessA, $this->shared->id, 'cashier'));
            $this->assertPermissionDenied(fn () => $roles->assign($this->ownerA, $this->businessA, $this->ownerA->id, 'cashier'));
            $this->assertPermissionDenied(fn () => $roles->revoke($this->ownerA, $this->businessA, $this->ownerA->id, 'cashier'));
            $this->assertPermissionDenied(fn () => $roles->assign($this->ownerA, $this->businessB, $this->shared->id, 'cashier'));
            $this->assertPermissionDenied(fn () => $roles->revoke($this->ownerA, $this->businessB, $this->shared->id, 'cashier'));
            $this->assertPermissionDenied(fn () => $roles->revoke($this->shared, $this->businessA, $this->shared->id, 'cashier'));
            try {
                $roles->assign($this->ownerA, $this->businessA, $this->shared->id, 'owner');
                $this->fail('Owner role assignment must be rejected by the staff role API.');
            } catch (HttpException $exception) {
                $this->assertSame(422, $exception->getStatusCode());
            }
        } finally {
            $roles->revoke($this->ownerA, $this->businessA, $this->shared->id, 'cashier');
        }
    }

    public function test_role_mutation_audit_counts_are_exact_for_assign_and_revoke_retries(): void
    {
        $roles = app(BusinessRoleManagement::class);
        $audit = fn (string $action): int => AuthorizationAuditVerifier::countFor(
            $this->businessA, $this->shared->id, 'cashier', $action, $this->ownerA->id,
        );
        $assignedBefore = $audit('assigned');
        $revokedBefore = $audit('revoked');

        try {
            $this->assertTrue($roles->assign($this->ownerA, $this->businessA, $this->shared->id, 'cashier'));
            $this->assertSame($assignedBefore + 1, $audit('assigned'));
            $this->assertFalse($roles->assign($this->ownerA, $this->businessA, $this->shared->id, 'cashier'));
            $this->assertSame($assignedBefore + 1, $audit('assigned'));

            $this->assertTrue($roles->revoke($this->ownerA, $this->businessA, $this->shared->id, 'cashier'));
            $this->assertSame($revokedBefore + 1, $audit('revoked'));
            $this->assertFalse($roles->revoke($this->ownerA, $this->businessA, $this->shared->id, 'cashier'));
            $this->assertSame($revokedBefore + 1, $audit('revoked'));
        } finally {
            $roles->revoke($this->ownerA, $this->businessA, $this->shared->id, 'cashier');
        }
    }

    public function test_rolled_back_role_assignment_leaves_no_role_or_audit_event(): void
    {
        $roles = app(BusinessRoleManagement::class);
        $assignedBefore = AuthorizationAuditVerifier::countFor(
            $this->businessA, $this->shared->id, 'inventory_staff', 'assigned', $this->ownerA->id,
        );
        $connection = DB::connection();
        $connection->beginTransaction();
        try {
            $this->assertTrue($roles->assign($this->ownerA, $this->businessA, $this->shared->id, 'inventory_staff'));
        } finally {
            $connection->rollBack();
        }

        $this->assertSame($assignedBefore, AuthorizationAuditVerifier::countFor(
            $this->businessA, $this->shared->id, 'inventory_staff', 'assigned', $this->ownerA->id,
        ));
        $this->assertSame(0, app(TenantContext::class)->run(
            $this->shared,
            $this->businessA,
            fn (): int => (int) DB::selectOne(
                'SELECT count(*) AS aggregate FROM riceflow_private.effective_business_roles(?, ?)',
                [$this->shared->id, $this->businessA],
            )->aggregate,
        ));
        $this->assertTrue($roles->assign($this->ownerA, $this->businessA, $this->shared->id, 'inventory_staff'));
        try {
            $this->assertSame($assignedBefore + 1, AuthorizationAuditVerifier::countFor(
                $this->businessA, $this->shared->id, 'inventory_staff', 'assigned', $this->ownerA->id,
            ));
        } finally {
            $roles->revoke($this->ownerA, $this->businessA, $this->shared->id, 'inventory_staff');
        }
    }

    public function test_customer_membership_does_not_grant_seller_inventory_access(): void
    {
        $this->actingAs($this->buyer)->getJson("/api/v1/businesses/{$this->businessA}/products")
            ->assertForbidden()->assertJsonMissingPath('data.0.physical_grams');
    }

    public function test_revoked_owner_membership_is_denied_even_with_a_saved_url(): void
    {
        $this->actingAs($this->revokedOwner)->getJson("/api/v1/businesses/{$this->businessA}/products")->assertForbidden();
        $this->getJson('/api/v1/businesses')->assertJsonMissing(['id' => $this->businessA]);
    }

    public function test_business_discovery_returns_only_authorized_active_seller_fields(): void
    {
        $this->actingAs($this->shared)->getJson('/api/v1/businesses')->assertOk()
            ->assertJsonCount(0, 'data');
        $this->actingAs($this->ownerA)->getJson('/api/v1/businesses')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $this->businessA)
            ->assertJsonPath('data.0.roles', ['owner'])->assertJsonMissingPath('data.0.role')
            ->assertJsonMissingPath('data.0.created_at')->assertJsonMissingPath('data.0.updated_at');
    }

    public function test_unrelated_authenticated_user_cannot_read_private_inventory(): void
    {
        $this->actingAs($this->unrelated)->getJson("/api/v1/businesses/{$this->businessA}/products")->assertForbidden();
    }

    public function test_rls_contains_a_missing_product_tenant_filter(): void
    {
        $rows = app(TenantContext::class)->run($this->ownerA, $this->businessA, fn () => DB::table('products')->get(['business_id', 'id']));

        $this->assertNotEmpty($rows);
        $this->assertSame([$this->businessA], $rows->pluck('business_id')->unique()->map(fn ($id) => (int) $id)->values()->all());
    }

    public function test_business_records_cannot_be_modified_by_seller_runtime_role(): void
    {
        // Fresh CI denies UPDATE at the privilege boundary. Older local fixtures
        // may retain UPDATE permission but must still be denied by RLS.
        $canUpdate = DB::selectOne("SELECT has_column_privilege(current_user, 'public.businesses', 'name', 'UPDATE') AS allowed")->allowed;

        try {
            app(TenantContext::class)->run($this->ownerA, $this->businessA, function () use ($canUpdate): void {
                $changed = DB::table('businesses')->where('id', $this->businessA)->update(['name' => 'Unauthorized edit']);

                // Assert inside the transaction so an unexpected write rolls back.
                $this->assertTrue($canUpdate);
                $this->assertSame(0, $changed);
            });
        } catch (QueryException $exception) {
            $this->assertFalse($canUpdate);
            $this->assertSame('42501', $exception->errorInfo[0] ?? null);
        }
        $name = app(TenantContext::class)->run($this->ownerA, $this->businessA, fn () => DB::table('businesses')->where('id', $this->businessA)->value('name'));
        $this->assertSame('Fixture Rice A', $name);
    }

    public function test_branch_reads_remain_owned_by_the_selected_business(): void
    {
        $branches = app(TenantContext::class)->run($this->ownerA, $this->businessA, fn () => DB::table('branches')->get(['business_id', 'id']));

        $this->assertSame([RiceFlowFixtureIds::BRANCH_A], $branches->pluck('id')->map(fn ($id) => (int) $id)->all());
        $this->assertSame([$this->businessA], $branches->pluck('business_id')->unique()->map(fn ($id) => (int) $id)->values()->all());
    }

    private function assertPermissionDenied(callable $operation): void
    {
        try {
            $operation();
        } catch (QueryException $exception) {
            $this->assertSame('42501', (string) ($exception->errorInfo[0] ?? $exception->getCode()));

            return;
        }
        $this->fail('Expected PostgreSQL authorization denial.');
    }
}
