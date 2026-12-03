<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\Inventory\WasteCategory;
use App\Http\Controllers\Controller;
use App\Http\Resources\Inventory\InventoryAdjustmentResource;
use App\Http\Resources\Inventory\InventoryTransactionResource;
use App\Http\Resources\Inventory\InventoryWasteResource;
use App\Http\Resources\Inventory\StockCountResource;
use App\Http\Resources\Inventory\StockTransferResource;
use App\Models\Inventory\InventoryWaste;
use App\Models\Inventory\StockCount;
use App\Models\Inventory\StockTransfer;
use App\Models\Order\Order;
use App\Services\Inventory\StockCountService;
use App\Services\Inventory\StockDeductionService;
use App\Services\Inventory\StockTransferService;
use App\Services\Inventory\WasteAndAdjustmentService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class InventoryOperationsController extends Controller
{
    public function __construct(
        private readonly WasteAndAdjustmentService $wasteAndAdjustments,
        private readonly StockCountService $stockCounts,
        private readonly StockTransferService $transfers,
        private readonly StockDeductionService $deductions,
    ) {}

    // -------------------------------------------------------------------------
    // WASTE
    // -------------------------------------------------------------------------

    public function wasteIndex(Request $request): JsonResponse
    {
        $paginator = $this->wasteAndAdjustments->paginateWaste(
            $request->user(),
            $request->only(['restaurant_slug', 'status', 'waste_category', 'ingredient_id', 'date_from', 'date_to', 'per_page', 'page'])
        );

        return ApiResponse::success(
            data: InventoryWasteResource::collection($paginator->getCollection())->resolve($request),
            message: 'Ingredient waste logs retrieved',
            meta: ApiResponse::paginationMeta($paginator)
        );
    }

    public function wasteStore(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'restaurant_slug' => ['sometimes', 'nullable', 'string'],
            'ingredient_id' => ['required', 'integer', 'exists:ingredients,id'],
            'inventory_location_id' => ['sometimes', 'nullable', 'integer', 'exists:inventory_locations,id'],
            'unit_id' => ['sometimes', 'nullable', 'integer', 'exists:measurement_units,id'],
            'quantity' => ['required', 'numeric', 'gt:0'],
            'waste_category' => ['required', Rule::in(array_map(static fn (WasteCategory $c): string => $c->value, WasteCategory::cases()))],
            'waste_date' => ['sometimes', 'nullable', 'date'],
            'batch_number' => ['sometimes', 'nullable', 'string', 'max:80'],
            'reason' => ['required', 'string', 'max:255'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'attachment_url' => ['sometimes', 'nullable', 'string', 'max:500'],
            'submit' => ['sometimes', 'boolean'],
            'approve_immediately' => ['sometimes', 'boolean'],
        ]);

        $waste = $this->wasteAndAdjustments->createWaste($request->user(), $validated);

        return ApiResponse::success(
            data: (new InventoryWasteResource($waste))->resolve($request),
            message: 'Ingredient waste recorded',
            status: 201
        );
    }

    public function wasteSubmit(Request $request, InventoryWaste $waste): JsonResponse
    {
        $updated = $this->wasteAndAdjustments->submitWaste($request->user(), $waste);

        return ApiResponse::success(
            data: (new InventoryWasteResource($updated))->resolve($request),
            message: 'Waste log submitted for approval'
        );
    }

    public function wasteApprove(Request $request, InventoryWaste $waste): JsonResponse
    {
        $validated = $request->validate([
            'notes' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);

        $updated = $this->wasteAndAdjustments->approveWaste($request->user(), $waste, $validated['notes'] ?? null);

        return ApiResponse::success(
            data: (new InventoryWasteResource($updated))->resolve($request),
            message: 'Waste approved and stock deducted'
        );
    }

    public function wasteReject(Request $request, InventoryWaste $waste): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $updated = $this->wasteAndAdjustments->rejectWaste($request->user(), $waste, $validated['reason']);

        return ApiResponse::success(
            data: (new InventoryWasteResource($updated))->resolve($request),
            message: 'Waste rejected'
        );
    }

    // -------------------------------------------------------------------------
    // STOCK ADJUSTMENTS
    // -------------------------------------------------------------------------

    public function adjustmentIndex(Request $request): JsonResponse
    {
        $paginator = $this->wasteAndAdjustments->paginateAdjustments(
            $request->user(),
            $request->only(['restaurant_slug', 'ingredient_id', 'adjustment_type', 'date_from', 'date_to', 'per_page', 'page'])
        );

        return ApiResponse::success(
            data: InventoryAdjustmentResource::collection($paginator->getCollection())->resolve($request),
            message: 'Stock adjustments retrieved',
            meta: ApiResponse::paginationMeta($paginator)
        );
    }

    public function adjustmentStore(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'restaurant_slug' => ['sometimes', 'nullable', 'string'],
            'ingredient_id' => ['required', 'integer', 'exists:ingredients,id'],
            'inventory_location_id' => ['sometimes', 'nullable', 'integer', 'exists:inventory_locations,id'],
            'unit_id' => ['sometimes', 'nullable', 'integer', 'exists:measurement_units,id'],
            'adjustment_type' => ['required', Rule::in(['IN', 'OUT', 'in', 'out'])],
            'adjusted_qty' => ['required', 'numeric', 'gt:0'],
            'unit_cost' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'reason' => ['required', 'string', 'max:255'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'attachment_url' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);

        $adjustment = $this->wasteAndAdjustments->createAdjustment($request->user(), $validated);

        return ApiResponse::success(
            data: (new InventoryAdjustmentResource($adjustment))->resolve($request),
            message: 'Stock adjustment recorded',
            status: 201
        );
    }

    // -------------------------------------------------------------------------
    // STOCK COUNTS
    // -------------------------------------------------------------------------

    public function countIndex(Request $request): JsonResponse
    {
        $paginator = $this->stockCounts->paginateCounts(
            $request->user(),
            $request->only(['restaurant_slug', 'status', 'per_page', 'page'])
        );

        return ApiResponse::success(
            data: StockCountResource::collection($paginator->getCollection())->resolve($request),
            message: 'Stock counts retrieved',
            meta: ApiResponse::paginationMeta($paginator)
        );
    }

    public function countStore(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'restaurant_slug' => ['sometimes', 'nullable', 'string'],
            'inventory_location_id' => ['sometimes', 'nullable', 'integer', 'exists:inventory_locations,id'],
            'title' => ['sometimes', 'nullable', 'string', 'max:160'],
            'count_date' => ['sometimes', 'nullable', 'date'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'ingredient_ids' => ['sometimes', 'array'],
            'ingredient_ids.*' => ['integer', 'exists:ingredients,id'],
        ]);

        $count = $this->stockCounts->createCount($request->user(), $validated);

        return ApiResponse::success(
            data: (new StockCountResource($count))->resolve($request),
            message: 'Stock count session created',
            status: 201
        );
    }

    public function countShow(Request $request, StockCount $stockCount): JsonResponse
    {
        $detail = $this->stockCounts->getDetail($request->user(), $stockCount);

        return ApiResponse::success(
            data: (new StockCountResource($detail))->resolve($request),
            message: 'Stock count detail retrieved'
        );
    }

    public function countUpdateItems(Request $request, StockCount $stockCount): JsonResponse
    {
        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.id' => ['sometimes', 'integer', 'exists:stock_count_items,id'],
            'items.*.ingredient_id' => ['sometimes', 'integer', 'exists:ingredients,id'],
            'items.*.counted_qty' => ['required', 'numeric', 'min:0'],
            'items.*.notes' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        $updated = $this->stockCounts->updateCountItems($request->user(), $stockCount, $validated['items']);

        return ApiResponse::success(
            data: (new StockCountResource($updated))->resolve($request),
            message: 'Stock count items updated'
        );
    }

    public function countSubmit(Request $request, StockCount $stockCount): JsonResponse
    {
        $updated = $this->stockCounts->submitCount($request->user(), $stockCount);

        return ApiResponse::success(
            data: (new StockCountResource($updated))->resolve($request),
            message: 'Stock count submitted for approval'
        );
    }

    public function countApprove(Request $request, StockCount $stockCount): JsonResponse
    {
        $validated = $request->validate([
            'apply_immediately' => ['sometimes', 'boolean'],
        ]);

        $updated = $this->stockCounts->approveAndApplyCount(
            $request->user(),
            $stockCount,
            (bool) ($validated['apply_immediately'] ?? true)
        );

        return ApiResponse::success(
            data: (new StockCountResource($updated))->resolve($request),
            message: 'Stock count approved and variances reconciled'
        );
    }

    public function countReject(Request $request, StockCount $stockCount): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $updated = $this->stockCounts->rejectCount($request->user(), $stockCount, $validated['reason']);

        return ApiResponse::success(
            data: (new StockCountResource($updated))->resolve($request),
            message: 'Stock count rejected'
        );
    }

    // -------------------------------------------------------------------------
    // STOCK TRANSFERS
    // -------------------------------------------------------------------------

    public function transferIndex(Request $request): JsonResponse
    {
        $paginator = $this->transfers->paginateTransfers(
            $request->user(),
            $request->only(['restaurant_slug', 'status', 'per_page', 'page'])
        );

        return ApiResponse::success(
            data: StockTransferResource::collection($paginator->getCollection())->resolve($request),
            message: 'Stock transfers retrieved',
            meta: ApiResponse::paginationMeta($paginator)
        );
    }

    public function transferStore(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'restaurant_slug' => ['sometimes', 'nullable', 'string'],
            'to_restaurant_id' => ['sometimes', 'nullable', 'integer', 'exists:restaurants,id'],
            'from_location_id' => ['sometimes', 'nullable', 'integer', 'exists:inventory_locations,id'],
            'to_location_id' => ['sometimes', 'nullable', 'integer', 'exists:inventory_locations,id'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'submit_immediately' => ['sometimes', 'boolean'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.from_ingredient_id' => ['sometimes', 'integer', 'exists:ingredients,id'],
            'items.*.ingredient_id' => ['sometimes', 'integer', 'exists:ingredients,id'],
            'items.*.to_ingredient_id' => ['sometimes', 'nullable', 'integer', 'exists:ingredients,id'],
            'items.*.unit_id' => ['sometimes', 'nullable', 'integer', 'exists:measurement_units,id'],
            'items.*.requested_qty' => ['sometimes', 'numeric', 'gt:0'],
            'items.*.quantity' => ['sometimes', 'numeric', 'gt:0'],
        ]);

        $transfer = $this->transfers->createTransfer($request->user(), $validated);

        return ApiResponse::success(
            data: (new StockTransferResource($transfer))->resolve($request),
            message: 'Stock transfer created',
            status: 201
        );
    }

    public function transferShow(Request $request, StockTransfer $stockTransfer): JsonResponse
    {
        $detail = $this->transfers->getDetail($request->user(), $stockTransfer);

        return ApiResponse::success(
            data: (new StockTransferResource($detail))->resolve($request),
            message: 'Stock transfer detail retrieved'
        );
    }

    public function transferSubmit(Request $request, StockTransfer $stockTransfer): JsonResponse
    {
        $updated = $this->transfers->transition($request->user(), $stockTransfer, 'submit');

        return ApiResponse::success(
            data: (new StockTransferResource($updated))->resolve($request),
            message: 'Stock transfer submitted'
        );
    }

    public function transferApprove(Request $request, StockTransfer $stockTransfer): JsonResponse
    {
        $updated = $this->transfers->transition($request->user(), $stockTransfer, 'approve');

        return ApiResponse::success(
            data: (new StockTransferResource($updated))->resolve($request),
            message: 'Stock transfer approved'
        );
    }

    public function transferDispatch(Request $request, StockTransfer $stockTransfer): JsonResponse
    {
        $validated = $request->validate([
            'items' => ['sometimes', 'array'],
            'items.*.id' => ['required', 'integer', 'exists:stock_transfer_items,id'],
            'items.*.dispatched_qty' => ['required', 'numeric', 'gt:0'],
        ]);

        $updated = $this->transfers->transition($request->user(), $stockTransfer, 'dispatch', $validated);

        return ApiResponse::success(
            data: (new StockTransferResource($updated))->resolve($request),
            message: 'Stock transfer dispatched'
        );
    }

    public function transferReceive(Request $request, StockTransfer $stockTransfer): JsonResponse
    {
        $validated = $request->validate([
            'discrepancy_notes' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'items' => ['sometimes', 'array'],
            'items.*.id' => ['required', 'integer', 'exists:stock_transfer_items,id'],
            'items.*.received_qty' => ['required', 'numeric', 'min:0'],
            'items.*.discrepancy_note' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        $updated = $this->transfers->transition($request->user(), $stockTransfer, 'receive', $validated);

        return ApiResponse::success(
            data: (new StockTransferResource($updated))->resolve($request),
            message: 'Stock transfer received'
        );
    }

    public function transferCancel(Request $request, StockTransfer $stockTransfer): JsonResponse
    {
        $updated = $this->transfers->transition($request->user(), $stockTransfer, 'cancel');

        return ApiResponse::success(
            data: (new StockTransferResource($updated))->resolve($request),
            message: 'Stock transfer cancelled'
        );
    }

    public function recoverOrderStock(Request $request, Order $order): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.ingredient_id' => ['required', 'integer', 'exists:ingredients,id'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.unit_id' => ['sometimes', 'nullable', 'integer', 'exists:measurement_units,id'],
        ]);

        $txs = $this->deductions->recoverConsumedStock(
            $request->user(),
            $order,
            $validated['items'],
            $validated['reason']
        );

        return ApiResponse::success(
            data: InventoryTransactionResource::collection(collect($txs))->resolve($request),
            message: 'Recovered ingredients recorded to inventory ledger',
            status: 201
        );
    }
}
