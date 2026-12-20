<?php

namespace App\Http\Controllers;

use App\Services\BusinessAccess;
use App\Services\InventoryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

final class InventoryController extends Controller
{
    public function businesses(Request $request)
    {
        return DB::table('businesses')->join('business_memberships', 'businesses.id', '=', 'business_memberships.business_id')->where('user_id', $request->user()->id)->select('businesses.*', 'role')->paginate(20);
    }

    public function catalog(Request $request, int $business, BusinessAccess $access)
    {
        $access->require($request->user(), $business);

        return DB::table('products')->where('business_id', $business)->where('is_active', true)->select('id', 'name', 'sack_grams', 'price_centavos', 'physical_grams', 'reserved_grams')->selectRaw('(physical_grams - reserved_grams) AS available_grams')->orderBy('id')->paginate(20);
    }

    public function dashboard(Request $request, int $business, BusinessAccess $access)
    {
        $store = $access->require($request->user(), $business, true);

        return Inertia::render('Dashboard', [
            'business' => $store,
            'products' => $this->catalog($request, $business, $access),
            'suppliers' => DB::table('suppliers')->where('business_id', $business)->orderBy('name')->get(['id', 'name']),
            'movements' => DB::table('stock_movements')->where('business_id', $business)->orderByDesc('id')->limit(10)->get(['id', 'kind', 'grams', 'total_centavos', 'created_at']),
            'notice' => $request->session()->get('notice'),
        ]);
    }

    public function receive(Request $request, int $business, InventoryService $service)
    {
        $data = $request->validate(['product_id' => 'required|integer|min:1', 'supplier_id' => 'required|integer|min:1', 'grams' => 'required|integer|min:1|max:1000000000', 'total_centavos' => 'required|integer|min:0|max:1000000000', 'idempotency_key' => 'required|uuid']);

        return $this->respond($request, $service->record($request->user(), $business, 'receipt', $data), $business);
    }

    public function sell(Request $request, int $business, InventoryService $service)
    {
        $data = $request->validate(['product_id' => 'required|integer|min:1', 'sacks' => 'required|integer|min:1|max:10000', 'idempotency_key' => 'required|uuid']);

        return $this->respond($request, $service->record($request->user(), $business, 'sale', $data), $business);
    }

    private function respond(Request $request, object $movement, int $business)
    {
        return $request->is('api/*') ? response()->json(['data' => $movement]) : redirect("/businesses/$business")->with('notice', 'Recorded '.$movement->kind.' #'.$movement->id.'.');
    }
}
