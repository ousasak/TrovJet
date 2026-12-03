<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\Inventory\GoodsReceiptResource;
use App\Http\Resources\Inventory\PurchaseOrderResource;
use App\Models\Inventory\PurchaseOrder;
use App\Services\Inventory\PurchasingService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PurchaseOrderController extends Controller
{
    public function __construct(
        private readonly PurchasingService $purchasing,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $paginator = $this->purchasing->paginatePurchaseOrders(
            $request->user(),
            $request->only(['restaurant_slug', 'status', 'supplier_id', 'date_from', 'date_to', 'q', 'per_page', 'page'])
        );

        return ApiResponse::success(
            data: PurchaseOrderResource::collection($paginator->getCollection())->resolve($request),
            message: 'Purchase orders retrieved',
            meta: ApiResponse::paginationMeta($paginator)
        );
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'restaurant_slug' => ['sometimes', 'nullable', 'string'],
            'supplier_id' => ['required', 'integer', 'exists:suppliers,id'],
            'inventory_location_id' => ['sometimes', 'nullable', 'integer', 'exists:inventory_locations,id'],
            'order_date' => ['sometimes', 'nullable', 'date'],
            'expected_date' => ['sometimes', 'nullable', 'date'],
            'discount_amount' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'additional_charges' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'submit_immediately' => ['sometimes', 'boolean'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.ingredient_id' => ['required', 'integer', 'exists:ingredients,id'],
            'items.*.purchase_unit_id' => ['sometimes', 'nullable', 'integer', 'exists:measurement_units,id'],
            'items.*.ordered_qty' => ['required', 'numeric', 'gt:0'],
            'items.*.unit_cost' => ['required', 'numeric', 'min:0'],
            'items.*.notes' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        $po = $this->purchasing->createPurchaseOrder($request->user(), $validated);

        return ApiResponse::success(
            data: (new PurchaseOrderResource($po))->resolve($request),
            message: 'Purchase order created',
            status: 201
        );
    }

    public function show(Request $request, PurchaseOrder $purchaseOrder): JsonResponse
    {
        $po = $this->purchasing->getDetail($request->user(), $purchaseOrder);

        return ApiResponse::success(
            data: (new PurchaseOrderResource($po))->resolve($request),
            message: 'Purchase order detail retrieved'
        );
    }

    public function update(Request $request, PurchaseOrder $purchaseOrder): JsonResponse
    {
        $validated = $request->validate([
            'supplier_id' => ['sometimes', 'integer', 'exists:suppliers,id'],
            'inventory_location_id' => ['sometimes', 'nullable', 'integer', 'exists:inventory_locations,id'],
            'order_date' => ['sometimes', 'nullable', 'date'],
            'expected_date' => ['sometimes', 'nullable', 'date'],
            'discount_amount' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'additional_charges' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.ingredient_id' => ['required', 'integer', 'exists:ingredients,id'],
            'items.*.purchase_unit_id' => ['sometimes', 'nullable', 'integer', 'exists:measurement_units,id'],
            'items.*.ordered_qty' => ['required', 'numeric', 'gt:0'],
            'items.*.unit_cost' => ['required', 'numeric', 'min:0'],
            'items.*.notes' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        $updated = $this->purchasing->updatePurchaseOrder($request->user(), $purchaseOrder, $validated);

        return ApiResponse::success(
            data: (new PurchaseOrderResource($updated))->resolve($request),
            message: 'Purchase order updated'
        );
    }

    public function submit(Request $request, PurchaseOrder $purchaseOrder): JsonResponse
    {
        $updated = $this->purchasing->submitPurchaseOrder($request->user(), $purchaseOrder);

        return ApiResponse::success(
            data: (new PurchaseOrderResource($updated))->resolve($request),
            message: 'Purchase order submitted'
        );
    }

    public function approve(Request $request, PurchaseOrder $purchaseOrder): JsonResponse
    {
        $validated = $request->validate([
            'notes' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);

        $updated = $this->purchasing->approvePurchaseOrder($request->user(), $purchaseOrder, $validated['notes'] ?? null);

        return ApiResponse::success(
            data: (new PurchaseOrderResource($updated))->resolve($request),
            message: 'Purchase order approved'
        );
    }

    public function reject(Request $request, PurchaseOrder $purchaseOrder): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $updated = $this->purchasing->rejectPurchaseOrder($request->user(), $purchaseOrder, $validated['reason']);

        return ApiResponse::success(
            data: (new PurchaseOrderResource($updated))->resolve($request),
            message: 'Purchase order rejected'
        );
    }

    public function cancel(Request $request, PurchaseOrder $purchaseOrder): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $updated = $this->purchasing->cancelPurchaseOrder($request->user(), $purchaseOrder, $validated['reason']);

        return ApiResponse::success(
            data: (new PurchaseOrderResource($updated))->resolve($request),
            message: 'Purchase order cancelled'
        );
    }

    public function close(Request $request, PurchaseOrder $purchaseOrder): JsonResponse
    {
        $validated = $request->validate([
            'notes' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);

        $updated = $this->purchasing->closePurchaseOrder($request->user(), $purchaseOrder, $validated['notes'] ?? null);

        return ApiResponse::success(
            data: (new PurchaseOrderResource($updated))->resolve($request),
            message: 'Purchase order closed'
        );
    }

    public function receive(Request $request, PurchaseOrder $purchaseOrder): JsonResponse
    {
        $validated = $request->validate([
            'idempotency_key' => ['sometimes', 'nullable', 'string', 'max:120'],
            'inventory_location_id' => ['sometimes', 'nullable', 'integer', 'exists:inventory_locations,id'],
            'received_at' => ['sometimes', 'nullable', 'date'],
            'supplier_invoice_number' => ['sometimes', 'nullable', 'string', 'max:100'],
            'discrepancy_notes' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'allow_over_receipt' => ['sometimes', 'boolean'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.purchase_order_item_id' => ['required', 'integer', 'exists:purchase_order_items,id'],
            'items.*.received_qty' => ['required', 'numeric', 'min:0'],
            'items.*.rejected_qty' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'items.*.damaged_qty' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'items.*.actual_unit_cost' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'items.*.batch_number' => ['sometimes', 'nullable', 'string', 'max:80'],
            'items.*.expiry_date' => ['sometimes', 'nullable', 'date'],
            'items.*.discrepancy_note' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        $receipt = $this->purchasing->receiveGoods($request->user(), $purchaseOrder, $validated);

        return ApiResponse::success(
            data: (new GoodsReceiptResource($receipt))->resolve($request),
            message: 'Goods received and inventory updated',
            status: 201
        );
    }
}
