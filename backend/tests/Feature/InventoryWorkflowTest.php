<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\TenantContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\RequiresRuntimeDatabase;
use Tests\Support\RiceFlowFixtureIds;
use Tests\TestCase;

class InventoryWorkflowTest extends TestCase
{
    use DatabaseTransactions;
    use RequiresRuntimeDatabase;

    private User $owner;

    private User $buyer;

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
        $this->postJson("/api/v1/businesses/$this->business/sales", $this->sale() + ['price_centavos' => 1])->assertOk()->assertJsonPath('data.total_centavos', 125000);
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

    public function test_staff_dashboard_and_web_write_share_inventory_service(): void
    {
        $this->withoutVite();
        $this->actingAs($this->owner)->get("/businesses/$this->business")->assertOk();
        $this->post("/businesses/$this->business/receipts", $this->receipt())->assertRedirect("/businesses/$this->business");
        $this->post("/businesses/$this->business/sales", $this->sale())->assertRedirect("/businesses/$this->business");
        $this->assertDatabaseHas('products', ['id' => $this->product, 'physical_grams' => 25000]);
    }
}
