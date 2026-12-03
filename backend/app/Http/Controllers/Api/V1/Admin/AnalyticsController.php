<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Auth\User;
use App\Services\Analytics\BusinessAnalyticsService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AnalyticsController extends Controller
{
    public function overview(Request $request, BusinessAnalyticsService $analytics): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        return ApiResponse::success(
            data: $analytics->overview($actor, $this->filters($request)),
            message: 'Business analytics overview loaded',
        );
    }

    public function sales(Request $request, BusinessAnalyticsService $analytics): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        return ApiResponse::success(
            data: $analytics->salesReport($actor, $this->filters($request)),
            message: 'Sales analytics loaded',
        );
    }

    public function products(Request $request, BusinessAnalyticsService $analytics): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        return ApiResponse::success(
            data: $analytics->productAnalytics($actor, $this->filters($request)),
            message: 'Product analytics loaded',
        );
    }

    public function customers(Request $request, BusinessAnalyticsService $analytics): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        return ApiResponse::success(
            data: $analytics->customerAnalytics($actor, $this->filters($request)),
            message: 'Customer analytics loaded',
        );
    }

    public function delivery(Request $request, BusinessAnalyticsService $analytics): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        return ApiResponse::success(
            data: $analytics->deliveryAnalytics($actor, $this->filters($request)),
            message: 'Delivery analytics loaded',
        );
    }

    public function loyalty(Request $request, BusinessAnalyticsService $analytics): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        return ApiResponse::success(
            data: $analytics->loyaltyAnalytics($actor, $this->filters($request)),
            message: 'Loyalty analytics loaded',
        );
    }

    public function promotions(Request $request, BusinessAnalyticsService $analytics): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        return ApiResponse::success(
            data: $analytics->promotionAnalytics($actor, $this->filters($request)),
            message: 'Promotion analytics loaded',
        );
    }

    public function profit(Request $request, BusinessAnalyticsService $analytics): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        return ApiResponse::success(
            data: $analytics->profitAnalytics($actor, $this->filters($request)),
            message: 'Profit analytics loaded',
        );
    }

    public function export(Request $request, BusinessAnalyticsService $analytics): Response
    {
        /** @var User $actor */
        $actor = $request->user();
        $type = preg_replace('/[^a-z]/', '', strtolower((string) $request->query('type', 'sales'))) ?: 'sales';
        $csv = $analytics->exportCsv($actor, $type, $this->filters($request));

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="trovjet-analytics-'.$type.'-'.now('Asia/Phnom_Penh')->format('Ymd-His').'.csv"',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function filters(Request $request): array
    {
        return $request->only(['restaurant_slug', 'preset', 'date_from', 'date_to', 'inactive_days']);
    }
}
