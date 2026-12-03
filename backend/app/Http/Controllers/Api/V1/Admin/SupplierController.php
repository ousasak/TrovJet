<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\Inventory\SupplierResource;
use App\Models\Inventory\Ingredient;
use App\Models\Inventory\Supplier;
use App\Services\Inventory\SupplierService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SupplierController extends Controller
{
    public function __construct(
        private readonly SupplierService $suppliers,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $paginator = $this->suppliers->paginateSuppliers(
            $request->user(),
            $request->only(['restaurant_slug', 'status', 'q', 'per_page', 'page'])
        );

        return ApiResponse::success(
            data: SupplierResource::collection($paginator->getCollection())->resolve($request),
            message: 'Suppliers retrieved',
            meta: ApiResponse::paginationMeta($paginator)
        );
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'restaurant_slug' => ['sometimes', 'nullable', 'string'],
            'code' => ['sometimes', 'nullable', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:160'],
            'contact_person' => ['sometimes', 'nullable', 'string', 'max:120'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:60'],
            'email' => ['sometimes', 'nullable', 'email', 'max:160'],
            'address' => ['sometimes', 'nullable', 'string', 'max:500'],
            'tax_id' => ['sometimes', 'nullable', 'string', 'max:80'],
            'payment_terms' => ['sometimes', 'nullable', 'string', 'max:120'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ]);

        $supplier = $this->suppliers->createSupplier($request->user(), $validated);

        return ApiResponse::success(
            data: (new SupplierResource($supplier))->resolve($request),
            message: 'Supplier created',
            status: 201
        );
    }

    public function show(Request $request, Supplier $supplier): JsonResponse
    {
        $detail = $this->suppliers->getDetail($request->user(), $supplier);

        return ApiResponse::success(
            data: [
                'supplier' => (new SupplierResource($detail['supplier']))->resolve($request),
                'outstandingPurchaseOrdersCount' => $detail['outstandingPurchaseOrdersCount'],
                'priceHistory' => $detail['priceHistory'],
            ],
            message: 'Supplier detail retrieved'
        );
    }

    public function update(Request $request, Supplier $supplier): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['sometimes', 'nullable', 'string', 'max:50'],
            'name' => ['sometimes', 'string', 'max:160'],
            'contact_person' => ['sometimes', 'nullable', 'string', 'max:120'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:60'],
            'email' => ['sometimes', 'nullable', 'email', 'max:160'],
            'address' => ['sometimes', 'nullable', 'string', 'max:500'],
            'tax_id' => ['sometimes', 'nullable', 'string', 'max:80'],
            'payment_terms' => ['sometimes', 'nullable', 'string', 'max:120'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ]);

        $updated = $this->suppliers->updateSupplier($request->user(), $supplier, $validated);

        return ApiResponse::success(
            data: (new SupplierResource($updated))->resolve($request),
            message: 'Supplier updated'
        );
    }

    public function archive(Request $request, Supplier $supplier): JsonResponse
    {
        $updated = $this->suppliers->archiveSupplier($request->user(), $supplier);

        return ApiResponse::success(
            data: (new SupplierResource($updated))->resolve($request),
            message: 'Supplier status updated'
        );
    }

    public function linkIngredient(Request $request, Supplier $supplier): JsonResponse
    {
        $validated = $request->validate([
            'ingredient_id' => ['required', 'integer', 'exists:ingredients,id'],
            'purchase_unit_id' => ['sometimes', 'nullable', 'integer', 'exists:measurement_units,id'],
            'supplier_sku' => ['sometimes', 'nullable', 'string', 'max:80'],
            'last_unit_price' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'lead_time_days' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:365'],
            'is_preferred' => ['sometimes', 'boolean'],
        ]);

        $link = $this->suppliers->linkIngredient($request->user(), $supplier, $validated);

        return ApiResponse::success(
            data: [
                'id' => $link->id,
                'supplierId' => (int) $link->supplier_id,
                'ingredientId' => (int) $link->ingredient_id,
                'ingredientName' => $link->ingredient?->name,
                'purchaseUnitId' => $link->purchase_unit_id,
                'purchaseUnitCode' => $link->purchaseUnit?->code,
                'supplierSku' => $link->supplier_sku,
                'lastUnitPrice' => $link->last_unit_price !== null ? (float) $link->last_unit_price : null,
                'leadTimeDays' => $link->lead_time_days,
                'isPreferred' => (bool) $link->is_preferred,
            ],
            message: 'Supplier ingredient linked',
            status: 201
        );
    }

    public function unlinkIngredient(Request $request, Supplier $supplier, Ingredient $ingredient): JsonResponse
    {
        $this->suppliers->unlinkIngredient($request->user(), $supplier, $ingredient);

        return ApiResponse::success(
            data: null,
            message: 'Supplier ingredient unlinked'
        );
    }
}
