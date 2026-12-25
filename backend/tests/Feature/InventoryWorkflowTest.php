<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\BusinessRoleManagement;
use App\Services\TenantContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\RequiresRuntimeDatabase;
use Tests\Support\RiceFlowFixtureIds;
use Tests\TestCase;

class InventoryWorkflowTest extends TestCase
{
    use DatabaseTransactions;
    use RequiresRuntimeDatabase;

    private User $owner;

    private User $buyer;

    private User $sharedStaff;

    private int $business;

    private int $other;

    private int $product;

    private int $foreignProduct;

    private int $supplier;

    private int $foreignSupplier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::query()->where('email', 'fixture-owner-a@riceflow.test')->firstOrFail();
        $this->buyer = User::query()->where('email', 'fixture-buyer@riceflow.test')->firstOrFail();
        $this->sharedStaff = User::query()->where('email', 'fixture-shared@riceflow.test')->firstOrFail();
        $context = app(TenantContext::class);
        $this->business = RiceFlowFixtureIds::BUSINESS_A;
        $this->other = RiceFlowFixtureIds::BUSINESS_B;
        $this->foreignProduct = RiceFlowFixtureIds::WORKFLOW_PRODUCT_B;
        $this->foreignSupplier = RiceFlowFixtureIds::SUPPLIER_B;
        $context->establish($this->owner, $this->business);
        $this->product = RiceFlowFixtureIds::WORKFLOW_PRODUCT_A;
        $this->supplier = RiceFlowFixtureIds::SUPPLIER_A;
    }

    private function receipt(): array
    {
        return ['product_id' => $this->product, 'supplier_id' => $this->supplier, 'grams' => 50000, 'total_centavos' => 200000, 'idempotency_key' => (string) Str::uuid()];
    }

    private function sale(): array
    {
        return ['product_id' => $this->product, 'sacks' => 1, 'idempotency_key' => (string) Str::uuid()];
    }

    public function test_receiving_and_sale_update_the_private_seller_catalog(): void
    {
        $this->actingAs($this->owner)->postJson("/api/v1/businesses/$this->business/receipts", $this->receipt())->assertOk()->assertJsonPath('data.grams', 50000);
        $this->postJson("/api/v1/businesses/$this->business/sales", $this->sale() + ['price_centavos' => 1])
            ->assertOk()
            ->assertExactJsonStructure(['data' => ['id', 'business_id', 'product_id', 'kind', 'grams', 'created_at', 'unit_price_centavos', 'total_centavos']])
            ->assertJsonPath('data.unit_price_centavos', 125000)
            ->assertJsonPath('data.total_centavos', 125000);
        $this->actingAs($this->owner)->getJson("/api/v1/businesses/$this->business/products")
            ->assertOk()->assertJsonPath('data.0.available_grams', 25000)
            ->assertJsonPath('data.0.physical_grams', 25000)
            ->assertJsonPath('data.0.reserved_grams', 0);
        $this->actingAs($this->buyer)->getJson("/api/v1/businesses/$this->business/products")
            ->assertForbidden()->assertJsonMissingPath('data.0.physical_grams');
        $this->assertDatabaseHas('products', ['id' => $this->product, 'physical_grams' => 25000, 'reserved_grams' => 0]);
        $this->assertSame(25000, (int) DB::table('stock_movements')->where('product_id', $this->product)->sum('grams'));
    }

    public function test_retries_return_original_receipt_and_changed_payload_conflicts(): void
    {
        $data = $this->receipt();
        $first = $this->actingAs($this->owner)->postJson("/api/v1/businesses/$this->business/receipts", $data)->assertOk()->json('data.id');
        $this->postJson("/api/v1/businesses/$this->business/receipts", $data)->assertOk()->assertJsonPath('data.id', $first);
        $data['grams'] = 75000;
        $this->postJson("/api/v1/businesses/$this->business/receipts", $data)->assertStatus(409);
        $this->assertSame(1, DB::table('stock_movements')->where('product_id', $this->product)->count());
        $this->assertDatabaseHas('products', ['id' => $this->product, 'physical_grams' => 50000]);
    }

    public function test_receipt_api_response_hides_cost_and_supplier_fields_from_inventory_staff(): void
    {
        $roles = app(BusinessRoleManagement::class);
        $roles->assign($this->owner, $this->business, $this->sharedStaff->id, 'inventory_staff');
        $data = $this->receipt();

        try {
            $this->clearTenantContext();
            $staffResponse = $this->actingAs($this->sharedStaff)
                ->postJson("/api/v1/businesses/$this->business/receipts", $data)->assertOk();
            $staffResponse->assertExactJsonStructure(['data' => ['id', 'business_id', 'product_id', 'kind', 'grams', 'created_at']])
                ->assertJsonMissingPath('data.total_centavos')
                ->assertJsonMissingPath('data.unit_price_centavos')
                ->assertJsonMissingPath('data.supplier_id');

            $this->assertReceiptState(1, 50000);

            // The actor is part of the retry identity, so another user cannot replay this key.
            $this->clearTenantContext();
            $this->actingAs($this->owner)
                ->postJson("/api/v1/businesses/$this->business/receipts", $data)->assertStatus(409);

            $this->assertReceiptState(1, 50000);
            $this->assertDatabaseHas('stock_movements', [
                'id' => $staffResponse->json('data.id'),
                'business_id' => $this->business,
                'product_id' => $this->product,
                'actor_id' => $this->sharedStaff->id,
                'kind' => 'receipt',
                'grams' => 50000,
                'idempotency_key' => $data['idempotency_key'],
            ]);

            $this->clearTenantContext();
            $ownerResponse = $this->actingAs($this->owner)
                ->postJson("/api/v1/businesses/$this->business/receipts", $this->receipt())->assertOk();
            $ownerResponse->assertExactJsonStructure(['data' => ['id', 'business_id', 'product_id', 'kind', 'grams', 'created_at', 'supplier_id', 'total_centavos']])
                ->assertJsonPath('data.total_centavos', 200000)
                ->assertJsonPath('data.supplier_id', $this->supplier);
            $this->assertNotSame($staffResponse->json('data.id'), $ownerResponse->json('data.id'));
            $this->assertReceiptState(2, 100000);
        } finally {
            $this->clearTenantContext();
            $roles->revoke($this->owner, $this->business, $this->sharedStaff->id, 'inventory_staff');
        }
    }

    private function assertReceiptState(int $count, int $grams): void
    {
        $movements = DB::table('stock_movements')->where('business_id', $this->business)
            ->where('product_id', $this->product);
        $this->assertSame($count, $movements->count());
        $this->assertSame($grams, (int) $movements->sum('grams'));
        $this->assertDatabaseHas('products', [
            'business_id' => $this->business,
            'id' => $this->product,
            'physical_grams' => $grams,
            'reserved_grams' => 0,
        ]);
    }

    public function test_cashier_sale_and_retry_return_selling_amounts_without_supplier_or_internal_fields(): void
    {
        $roles = app(BusinessRoleManagement::class);
        $this->actingAs($this->owner)->postJson("/api/v1/businesses/$this->business/receipts", $this->receipt())->assertOk();
        $this->assertTrue($roles->assign($this->owner, $this->business, $this->sharedStaff->id, 'cashier'));

        try {
            $this->clearTenantContext();
            $this->actingAs($this->sharedStaff)
                ->postJson("/api/v1/businesses/$this->business/receipts", $this->receipt())->assertForbidden();
            $data = array_replace($this->sale(), ['sacks' => 2, 'unit_price_centavos' => 1, 'total_centavos' => 2]);
            $url = "/api/v1/businesses/$this->business/sales";
            $first = $this->postJson($url, $data)->assertOk()
                ->assertExactJsonStructure(['data' => ['id', 'business_id', 'product_id', 'kind', 'grams', 'created_at', 'unit_price_centavos', 'total_centavos']])
                ->assertJsonPath('data.kind', 'sale')
                ->assertJsonPath('data.grams', -50000)
                ->assertJsonPath('data.unit_price_centavos', 125000)
                ->assertJsonPath('data.total_centavos', 250000)
                ->assertJsonMissingPath('data.supplier_id')
                ->assertJsonMissingPath('data.supplier_cost_centavos');
            $this->postJson($url, $data)->assertOk()->assertExactJson($first->json());
            $this->assertSame(1, DB::table('stock_movements')->where('business_id', $this->business)
                ->where('product_id', $this->product)->where('kind', 'sale')->count());
            $this->assertDatabaseHas('products', ['id' => $this->product, 'business_id' => $this->business, 'physical_grams' => 0]);
        } finally {
            $this->clearTenantContext();
            $roles->revoke($this->owner, $this->business, $this->sharedStaff->id, 'cashier');
        }
    }

    public function test_combined_roles_do_not_expose_supplier_cost_on_receipts(): void
    {
        $roles = app(BusinessRoleManagement::class);
        $this->assertTrue($roles->assign($this->owner, $this->business, $this->sharedStaff->id, 'inventory_staff'));
        $this->assertTrue($roles->assign($this->owner, $this->business, $this->sharedStaff->id, 'cashier'));
        $this->clearTenantContext();
        $this->actingAs($this->sharedStaff)
            ->postJson("/api/v1/businesses/$this->business/receipts", $this->receipt())->assertOk()
            ->assertExactJsonStructure(['data' => ['id', 'business_id', 'product_id', 'kind', 'grams', 'created_at']]);
    }

    private function clearTenantContext(): void
    {
        DB::selectOne("SELECT set_config('riceflow.tenant_context', '', true)");
    }

    public function test_sale_retry_does_not_deduct_twice_and_reprices_only_new_sales(): void
    {
        $this->actingAs($this->owner)->postJson("/api/v1/businesses/$this->business/receipts", $this->receipt())->assertOk();
        $data = $this->sale();
        $this->postJson("/api/v1/businesses/$this->business/sales", $data)->assertOk();
        app(TenantContext::class)->run($this->owner, $this->business, fn () => DB::table('products')->where('id', $this->product)->update(['price_centavos' => 130000]));
        $this->postJson("/api/v1/businesses/$this->business/sales", $data)->assertOk()->assertJsonPath('data.total_centavos', 125000);
        $this->assertSame(2, DB::table('stock_movements')->where('product_id', $this->product)->count());
        $this->assertDatabaseHas('products', ['id' => $this->product, 'physical_grams' => 25000]);
    }

    public function test_customer_cannot_write_and_roles_are_business_specific(): void
    {
        $this->actingAs($this->buyer)->postJson("/api/v1/businesses/$this->business/receipts", $this->receipt())->assertForbidden();
        $this->actingAs($this->owner)->postJson("/api/v1/businesses/$this->other/sales", $this->sale())->assertForbidden();
        $this->assertSame(0, DB::table('stock_movements')->where('product_id', $this->product)->count());
    }

    public function test_cross_business_product_and_supplier_are_rejected(): void
    {
        $data = $this->receipt();
        $data['product_id'] = $this->foreignProduct;
        $this->actingAs($this->owner)->postJson("/api/v1/businesses/$this->business/receipts", $data)->assertNotFound();
        $data = $this->receipt();
        $data['supplier_id'] = $this->foreignSupplier;
        $this->postJson("/api/v1/businesses/$this->business/receipts", $data)->assertNotFound();
        $this->actingAs($this->buyer)->getJson("/api/v1/businesses/$this->other/products")->assertForbidden();
        $this->assertSame(0, DB::table('stock_movements')->where('product_id', $this->product)->count());
    }

    public function test_insufficient_stock_is_atomic(): void
    {
        $this->actingAs($this->owner)->postJson("/api/v1/businesses/$this->business/sales", $this->sale())->assertUnprocessable();
        $this->assertSame(0, DB::table('stock_movements')->where('product_id', $this->product)->count());
        $this->assertDatabaseHas('products', ['id' => $this->product, 'physical_grams' => 0]);
    }

    public function test_invalid_quantities_and_keys_fail_before_writing(): void
    {
        $data = $this->receipt();
        $data['grams'] = 1.5;
        $this->actingAs($this->owner)->postJson("/api/v1/businesses/$this->business/receipts", $data)->assertUnprocessable();
        $data = $this->sale();
        $data['sacks'] = 0;
        $data['idempotency_key'] = 'invalid';
        $this->postJson("/api/v1/businesses/$this->business/sales", $data)->assertUnprocessable();
        $this->assertSame(0, DB::table('stock_movements')->where('product_id', $this->product)->count());
    }

    public function test_anonymous_catalog_is_protected(): void
    {
        $this->getJson("/api/v1/businesses/$this->business/products")->assertUnauthorized();
    }

    public function test_malformed_business_identifiers_are_not_routes(): void
    {
        foreach (['not-a-number', '0', '999999999999999999999'] as $business) {
            $this->getJson("/api/v1/businesses/$business/products")->assertNotFound();
        }
    }

    public function test_cashier_web_pos_is_restricted_and_sale_returns_to_pos(): void
    {
        $this->withoutVite();
        $this->actingAs($this->owner)->post("/businesses/$this->business/receipts", $this->receipt())->assertRedirect();
        $this->clearTenantContext();
        $roles = app(BusinessRoleManagement::class);
        $this->assertTrue($roles->assign($this->owner, $this->business, $this->sharedStaff->id, 'cashier'));
        try {
            $this->clearTenantContext();
            $this->actingAs($this->sharedStaff)->get("/businesses/$this->business/pos")
                ->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Pos')->has('products.data.0.available_grams')->has('products.data.0.price_centavos')
                ->missing('products.data.0.physical_grams')->missing('products.data.0.reserved_grams')
                ->missing('suppliers')->missing('movements'));
            $this->clearTenantContext();
            $this->get("/businesses/$this->business")->assertForbidden();
            $this->clearTenantContext();
            $this->post("/businesses/$this->business/sales", $this->sale())->assertRedirect("/businesses/$this->business/pos");
        } finally {
            $this->clearTenantContext();
            $roles->revoke($this->owner, $this->business, $this->sharedStaff->id, 'cashier');
        }
    }

    public function test_staff_dashboard_and_web_write_share_inventory_service(): void
    {
        $this->withoutVite();
        $this->actingAs($this->owner)->get("/businesses/$this->business")->assertOk();
        $this->post("/businesses/$this->business/receipts", $this->receipt())->assertRedirect("/businesses/$this->business");
        $this->post("/businesses/$this->business/sales", $this->sale())->assertRedirect("/businesses/$this->business");
        $this->assertDatabaseHas('products', ['id' => $this->product, 'physical_grams' => 25000]);
    }
}
