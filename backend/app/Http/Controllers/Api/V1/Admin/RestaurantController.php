<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\Catalog\RestaurantKind;
use App\Enums\Catalog\RestaurantStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateRestaurantStatusRequest;
use App\Http\Resources\Catalog\RestaurantResource;
use App\Models\Catalog\Restaurant;
use App\Services\Catalog\RestaurantService;
use App\Support\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class RestaurantController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Restaurant::class);

        $perPage = min(max((int) $request->input('per_page', 24), 1), 60);
        $page = max((int) $request->input('page', 1), 1);

        $query = Restaurant::query()
            ->with(['city', 'categories', 'foods'])
            ->withCount('foods')
            ->orderByDesc('created_at');

        if ($status = RestaurantStatus::tryFrom((string) $request->input('status', ''))) {
            $query->where('status', $status->value);
        }

        if ($kind = RestaurantKind::tryFrom((string) $request->input('kind', ''))) {
            $query->where('kind', $kind->value);
        }

        if (filled($request->input('q'))) {
            $escaped = addcslashes(trim((string) $request->input('q')), '%_\\');
            $pattern = '%'.$escaped.'%';
            $operator = DB::getDriverName() === 'pgsql' ? 'ILIKE' : 'LIKE';

            $query->where(function (Builder $builder) use ($operator, $pattern): void {
                $builder
                    ->where('name', $operator, $pattern)
                    ->orWhere('slug', $operator, $pattern)
                    ->orWhere('address', $operator, $pattern)
                    ->orWhereHas('city', fn (Builder $cityQuery) => $cityQuery->where('name', $operator, $pattern));
            });
        }

        $paginator = $query->paginate(perPage: $perPage, page: $page);

        return ApiResponse::success(
            data: RestaurantResource::collection($paginator->getCollection())->resolve($request),
            message: 'Admin restaurants loaded',
            meta: ApiResponse::paginationMeta($paginator),
        );
    }

    public function updateStatus(
        UpdateRestaurantStatusRequest $request,
        Restaurant $restaurant,
        RestaurantService $restaurantService,
    ): JsonResponse {
        Gate::authorize('updateStatus', $restaurant);

        $status = RestaurantStatus::from($request->string('status')->toString());
        $updated = $restaurantService->updateStatus($restaurant, $status, $request->user());
        $updated->load(['city', 'categories', 'foods'])->loadCount('foods');

        return ApiResponse::success(
            data: (new RestaurantResource($updated))->resolve($request),
            message: 'Restaurant status updated',
        );
    }
}
