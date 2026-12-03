<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\Auth\StaffPermission;
use App\Enums\Auth\StaffRole;
use App\Enums\Auth\UserRole;
use App\Enums\Order\OrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\Auth\UserResource;
use App\Models\Auth\User;
use App\Support\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        if ($request->user()?->role !== UserRole::Admin) {
            return ApiResponse::error(message: 'Forbidden', status: 403);
        }

        $perPage = min(max((int) $request->input('per_page', 24), 1), 60);
        $page = max((int) $request->input('page', 1), 1);

        $query = User::query()
            ->withCount('orders')
            ->withSum(
                ['orders as total_spent' => fn (Builder $q): Builder => $q->where('status', '!=', OrderStatus::Cancelled->value)],
                'total'
            )
            ->orderBy('id');

        if ($role = UserRole::tryFrom((string) $request->input('role', ''))) {
            $query->where('role', $role->value);
        }

        if (filled($request->input('q'))) {
            $escaped = addcslashes(trim((string) $request->input('q')), '%_\\');
            $pattern = '%'.$escaped.'%';
            $operator = DB::getDriverName() === 'pgsql' ? 'ILIKE' : 'LIKE';

            $query->where(function (Builder $builder) use ($operator, $pattern): void {
                $builder
                    ->where('name', $operator, $pattern)
                    ->orWhere('email', $operator, $pattern)
                    ->orWhere('phone', $operator, $pattern);
            });
        }

        $paginator = $query->paginate(perPage: $perPage, page: $page);

        $data = $paginator->getCollection()->map(static function (User $user) use ($request): array {
            $base = (new UserResource($user))->resolve($request);

            return array_merge($base, [
                'ordersCount' => (int) ($user->orders_count ?? 0),
                'totalSpent' => round((float) ($user->total_spent ?? 0), 2),
            ]);
        })->values()->all();

        return ApiResponse::success(
            data: $data,
            message: 'Admin users loaded',
            meta: ApiResponse::paginationMeta($paginator),
        );
    }

    public function store(Request $request): JsonResponse
    {
        if ($request->user()?->role !== UserRole::Admin) {
            return ApiResponse::error(message: 'Forbidden', status: 403);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'email', 'max:160', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:32'],
            'role' => ['required', 'string', Rule::enum(UserRole::class)],
            'staff_role' => ['nullable', 'string', Rule::enum(StaffRole::class)],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string', Rule::in(StaffPermission::allValues())],
            'restaurant_id' => ['nullable', 'integer', 'exists:restaurants,id'],
            'password' => ['required', 'string', 'min:8', 'max:100'],
        ]);

        $isStaff = $validated['role'] === UserRole::RestaurantStaff->value;
        $user = User::query()->create([
            'name' => trim($validated['name']),
            'email' => strtolower(trim($validated['email'])),
            'phone' => $validated['phone'] ?? null,
            'role' => $validated['role'],
            'staff_role' => $isStaff ? ($validated['staff_role'] ?? null) : null,
            'permissions' => $isStaff && array_key_exists('permissions', $validated) ? $validated['permissions'] : null,
            'restaurant_id' => $isStaff
                ? ($validated['restaurant_id'] ?? null)
                : null,
            'email_verified_at' => now(),
            'password' => $validated['password'],
        ]);

        return ApiResponse::success(
            data: array_merge((new UserResource($user))->resolve($request), [
                'ordersCount' => 0,
                'totalSpent' => 0.0,
            ]),
            message: 'User created',
            status: 201,
        );
    }

    public function update(Request $request, User $user): JsonResponse
    {
        if ($request->user()?->role !== UserRole::Admin) {
            return ApiResponse::error(message: 'Forbidden', status: 403);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'phone' => ['nullable', 'string', 'max:32'],
            'role' => ['required', 'string', Rule::enum(UserRole::class)],
            'staff_role' => ['nullable', 'string', Rule::enum(StaffRole::class)],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string', Rule::in(StaffPermission::allValues())],
            'restaurant_id' => ['nullable', 'integer', 'exists:restaurants,id'],
            'password' => ['nullable', 'string', 'min:8', 'max:100'],
        ]);

        if ($request->user()?->id === $user->id && $validated['role'] !== UserRole::Admin->value) {
            return ApiResponse::error(
                message: 'You cannot change your own administrator role.',
                status: 422,
            );
        }

        $updates = [
            'name' => trim($validated['name']),
            'phone' => $validated['phone'] ?? null,
            'role' => $validated['role'],
        ];

        if ($validated['role'] !== UserRole::RestaurantStaff->value) {
            $updates['restaurant_id'] = null;
            $updates['staff_role'] = null;
            $updates['permissions'] = null;
        } else {
            if (array_key_exists('restaurant_id', $validated)) {
                $updates['restaurant_id'] = $validated['restaurant_id'];
            }
            if (array_key_exists('staff_role', $validated)) {
                $updates['staff_role'] = $validated['staff_role'];
            }
            if (array_key_exists('permissions', $validated)) {
                $updates['permissions'] = $validated['permissions'];
            }
        }

        if (filled($validated['password'] ?? null)) {
            $updates['password'] = $validated['password'];
        }

        $user->update($updates);
        $user->refresh()->loadCount('orders');

        return ApiResponse::success(
            data: array_merge((new UserResource($user))->resolve($request), [
                'ordersCount' => (int) ($user->orders_count ?? 0),
                'totalSpent' => round((float) $user->orders()->where('status', '!=', OrderStatus::Cancelled->value)->sum('total'), 2),
            ]),
            message: 'User updated',
        );
    }
}
