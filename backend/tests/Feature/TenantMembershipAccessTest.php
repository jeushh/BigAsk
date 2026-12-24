<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\RequiresRuntimeDatabase;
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

    public function test_active_staff_can_read_only_their_private_business_inventory(): void
    {
        $this->actingAs($this->shared)->getJson("/api/v1/businesses/{$this->businessA}/products")
            ->assertOk()->assertJsonPath('data.0.id', $this->productA)
            ->assertJsonPath('data.0.physical_grams', 0)
            ->assertJsonPath('data.0.price_centavos', 125000);
        $this->getJson("/api/v1/businesses/{$this->businessB}/products")->assertForbidden();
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
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $this->businessA)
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
}
