<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Services\Inventory\InventoryReportingService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InventoryReportController extends Controller
{
    public function __construct(
        private readonly InventoryReportingService $reports,
    ) {}

    public function dashboard(Request $request): JsonResponse
    {
        $data = $this->reports->getDashboard(
            $request->user(),
            $request->only(['restaurant_slug', 'date_from', 'date_to'])
        );

        return ApiResponse::success(
            data: $data,
            message: 'Inventory dashboard retrieved'
        );
    }

    public function menuProfitability(Request $request): JsonResponse
    {
        $data = $this->reports->getMenuProfitability(
            $request->user(),
            $request->only(['restaurant_slug', 'date_from', 'date_to', 'menu_category_id', 'food_id', 'available'])
        );

        return ApiResponse::success(
            data: $data,
            message: 'Menu profitability report retrieved'
        );
    }

    public function ingredientUsage(Request $request): JsonResponse
    {
        $data = $this->reports->getIngredientUsageReport(
            $request->user(),
            $request->only(['restaurant_slug', 'date_from', 'date_to', 'ingredient_id'])
        );

        return ApiResponse::success(
            data: $data,
            message: 'Ingredient usage report retrieved'
        );
    }

    public function profitReport(Request $request): JsonResponse
    {
        $data = $this->reports->getProfitReport(
            $request->user(),
            $request->only(['restaurant_slug', 'date_from', 'date_to'])
        );

        return ApiResponse::success(
            data: $data,
            message: 'Profit & food cost report retrieved'
        );
    }
}
