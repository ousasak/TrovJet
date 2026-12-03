<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\Inventory\ExpenseCategoryResource;
use App\Http\Resources\Inventory\ExpenseResource;
use App\Models\Inventory\Expense;
use App\Services\Inventory\ExpenseService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ExpenseController extends Controller
{
    public function __construct(
        private readonly ExpenseService $expenses,
    ) {}

    public function categories(Request $request): JsonResponse
    {
        $categories = $this->expenses->listCategories(
            $request->user(),
            $request->input('restaurant_slug')
        );

        return ApiResponse::success(
            data: ExpenseCategoryResource::collection($categories)->resolve($request),
            message: 'Expense categories retrieved'
        );
    }

    public function storeCategory(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'restaurant_slug' => ['sometimes', 'nullable', 'string'],
            'code' => ['sometimes', 'nullable', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:120'],
            'name_km' => ['sometimes', 'nullable', 'string', 'max:120'],
            'description' => ['sometimes', 'nullable', 'string', 'max:255'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $category = $this->expenses->createCategory($request->user(), $validated);

        return ApiResponse::success(
            data: (new ExpenseCategoryResource($category))->resolve($request),
            message: 'Expense category created',
            status: 201
        );
    }

    public function index(Request $request): JsonResponse
    {
        $paginator = $this->expenses->paginateExpenses(
            $request->user(),
            $request->only(['restaurant_slug', 'expense_category_id', 'status', 'date_from', 'date_to', 'q', 'per_page', 'page'])
        );

        return ApiResponse::success(
            data: ExpenseResource::collection($paginator->getCollection())->resolve($request),
            message: 'Operating expenses retrieved',
            meta: ApiResponse::paginationMeta($paginator)
        );
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'restaurant_slug' => ['sometimes', 'nullable', 'string'],
            'expense_category_id' => ['required', 'integer', 'exists:expense_categories,id'],
            'description' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'currency' => ['sometimes', Rule::in(['USD', 'KHR'])],
            'expense_date' => ['required', 'date'],
            'payment_method' => ['sometimes', 'nullable', 'string', 'max:40'],
            'reference_number' => ['sometimes', 'nullable', 'string', 'max:100'],
            'attachment_url' => ['sometimes', 'nullable', 'string', 'max:500'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'status' => ['sometimes', Rule::in(['DRAFT', 'SUBMITTED', 'APPROVED'])],
        ]);

        $expense = $this->expenses->createExpense($request->user(), $validated);

        return ApiResponse::success(
            data: (new ExpenseResource($expense))->resolve($request),
            message: 'Operating expense recorded',
            status: 201
        );
    }

    public function approve(Request $request, Expense $expense): JsonResponse
    {
        $updated = $this->expenses->approveExpense($request->user(), $expense);

        return ApiResponse::success(
            data: (new ExpenseResource($updated))->resolve($request),
            message: 'Expense approved'
        );
    }

    public function reject(Request $request, Expense $expense): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $updated = $this->expenses->rejectExpense($request->user(), $expense, $validated['reason']);

        return ApiResponse::success(
            data: (new ExpenseResource($updated))->resolve($request),
            message: 'Expense rejected'
        );
    }
}
