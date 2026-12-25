<?php

namespace App\Http\Controllers;

use App\Services\BusinessAccess;
use App\Services\InventoryService;
use App\Services\RoleAuthorization;
use App\Services\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

final class InventoryController extends Controller
{
    public function businesses(Request $request, TenantContext $context)
    {
        return $context->run($request->user(), null, fn () => DB::table('businesses')
            ->join('business_memberships', 'businesses.id', '=', 'business_memberships.business_id')
            ->where('business_memberships.user_id', $request->user()->id)
            ->where('business_memberships.status', 'active')
            ->whereRaw('EXISTS (SELECT 1 FROM riceflow_private.effective_business_roles(?, businesses.id))', [$request->user()->id])
            ->select('businesses.id', 'businesses.name', 'businesses.handle', 'businesses.timezone', 'businesses.is_demo')
            ->orderBy('businesses.id')->paginate(20)->through(function (object $business) use ($request): object {
                $business->roles = app(RoleAuthorization::class)->roles($request->user(), (int) $business->id);

                return $business;
            }), 'discover');
    }

    public function catalog(Request $request, int $business, BusinessAccess $access, RoleAuthorization $roles)
    {
        return app(TenantContext::class)->run($request->user(), $business, function () use ($request, $business, $access, $roles) {
            // This is a private seller catalog. Buyer publication is separate.
            $detailed = $roles->allows($request->user(), $business, 'inventory.view');
            $access->require($request->user(), $business, $detailed ? 'inventory.view' : 'pos.products.view');

            if (! $detailed) {
                return DB::table('products')->where('business_id', $business)->where('is_active', true)
                    ->select('id', 'name', 'sack_grams', 'price_centavos')
                    ->selectRaw('(physical_grams - reserved_grams) AS available_grams')->orderBy('id')->paginate(20);
            }

            return DB::table('products')->where('business_id', $business)->where('is_active', true)->select('id', 'name', 'sack_grams', 'price_centavos', 'physical_grams', 'reserved_grams')->selectRaw('(physical_grams - reserved_grams) AS available_grams')->orderBy('id')->paginate(20);
        });
    }

    public function pos(Request $request, int $business, BusinessAccess $access)
    {
        return app(TenantContext::class)->run($request->user(), $business, function () use ($request, $business, $access) {
            $store = $access->require($request->user(), $business, 'pos.products.view');
            $access->require($request->user(), $business, 'pos.sales.create');

            return Inertia::render('Pos', [
                'business' => $store,
                'products' => DB::table('products')->where('business_id', $business)->where('is_active', true)
                    ->select('id', 'name', 'sack_grams', 'price_centavos')
                    ->selectRaw('(physical_grams - reserved_grams) AS available_grams')->orderBy('id')->paginate(20),
                'notice' => $request->session()->get('notice'),
            ]);
        });
    }

    public function dashboard(Request $request, int $business, BusinessAccess $access)
    {
        return app(TenantContext::class)->run($request->user(), $business, function () use ($request, $business, $access) {
            $store = $access->require($request->user(), $business, 'inventory.view');

            $isOwner = in_array('owner', app(RoleAuthorization::class)->roles($request->user(), $business), true);
            $movements = DB::table('stock_movements')->where('business_id', $business)->orderByDesc('id')->limit(10);
            $movementFields = ['id', 'kind', 'grams', 'created_at'];
            if ($isOwner) {
                $movementFields[] = 'total_centavos';
            }

            return Inertia::render('Dashboard', [
                'business' => $store,
                'products' => $this->catalog($request, $business, $access, app(RoleAuthorization::class)),
                'suppliers' => $isOwner ? DB::table('suppliers')->where('business_id', $business)->orderBy('name')->get(['id', 'name']) : [],
                'movements' => $movements->get($movementFields),
                'notice' => $request->session()->get('notice'),
            ]);
        });
    }

    public function receive(Request $request, int $business, InventoryService $service)
    {
        $data = $request->validate(['product_id' => 'required|integer|min:1', 'supplier_id' => 'required|integer|min:1', 'grams' => 'required|integer|min:1|max:1000000000', 'total_centavos' => 'required|integer|min:0|max:1000000000', 'idempotency_key' => 'required|uuid']);

        return app(TenantContext::class)->run($request->user(), $business, function () use ($request, $service, $business, $data) {
            return $this->respond($request, $service->record($request->user(), $business, 'receipt', $data), $business);
        }, 'seller', 3);
    }

    public function sell(Request $request, int $business, InventoryService $service)
    {
        $data = $request->validate(['product_id' => 'required|integer|min:1', 'sacks' => 'required|integer|min:1|max:10000', 'idempotency_key' => 'required|uuid']);

        return app(TenantContext::class)->run($request->user(), $business, function () use ($request, $service, $business, $data) {
            return $this->respond($request, $service->record($request->user(), $business, 'sale', $data), $business);
        }, 'seller', 3);
    }

    private function respond(Request $request, object $movement, int $business)
    {
        if (! $request->is('api/*')) {
            $destination = app(RoleAuthorization::class)->allows($request->user(), $business, 'inventory.view')
                ? "/businesses/$business"
                : "/businesses/$business/pos";

            return redirect($destination)->with('notice', 'Recorded '.$movement->kind.' #'.$movement->id.'.');
        }

        $roles = app(RoleAuthorization::class)->roles($request->user(), $business);
        $isOwner = in_array('owner', $roles, true);
        $data = [
            'id' => $movement->id,
            'business_id' => $movement->business_id,
            'product_id' => $movement->product_id,
            'kind' => $movement->kind,
            'grams' => $movement->grams,
            'created_at' => $movement->created_at,
        ];

        // A sale total is the selling amount. A receipt total is a supplier cost.
        if ($movement->kind === 'sale' && ($isOwner || in_array('cashier', $roles, true))) {
            $data['unit_price_centavos'] = $movement->unit_price_centavos;
            $data['total_centavos'] = $movement->total_centavos;
        } elseif ($movement->kind === 'receipt' && $isOwner) {
            $data['supplier_id'] = $movement->supplier_id;
            $data['total_centavos'] = $movement->total_centavos;
        }

        return response()->json(['data' => $data]);
    }
}
