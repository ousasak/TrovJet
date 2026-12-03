<?php

namespace App\Services\Order;

use App\Enums\Auth\UserRole;
use App\Enums\Order\OrderChannel;
use App\Enums\Order\OrderStatus;
use App\Models\Auth\User;
use App\Models\Catalog\Restaurant;
use App\Models\Order\Order;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class OrderQueryService
{
    public function paginateForConsole(Request $request, ?User $actor = null): LengthAwarePaginator
    {
        $query = Order::query()
            ->with([
                'restaurant',
                'user',
                'items',
                'statusHistories',
                'kitchenTicket.items.station',
                'payments',
                'refundRequests',
                'diningSession.primaryTable',
                'diningTable',
                'originTable',
            ])
            ->latest('placed_at');

        if ($actor !== null && $actor->role === UserRole::RestaurantOwner) {
            $restaurantIds = Restaurant::query()->where('owner_id', $actor->id)->pluck('id');
            $query->whereIn('restaurant_id', $restaurantIds);
        } elseif ($actor !== null && $actor->role === UserRole::RestaurantStaff) {
            if ($actor->restaurant_id === null) {
                $query->whereRaw('1 = 0');
            } else {
                $query->where('restaurant_id', $actor->restaurant_id);
            }
        }

        if ($restaurantSlug = $request->input('restaurant_slug')) {
            $query->whereHas('restaurant', fn (Builder $q): Builder => $q->where('slug', trim((string) $restaurantSlug)));
        }

        if ($status = OrderStatus::tryFrom((string) $request->input('status', ''))) {
            $query->where('status', $status->value);
        }

        if ($channel = OrderChannel::tryFrom((string) $request->input('channel', ''))) {
            $query->where('channel', $channel->value);
        }

        $tz = (string) config('app.timezone', 'Asia/Phnom_Penh');

        if (filled($request->input('date_from'))) {
            try {
                $from = Carbon::parse((string) $request->input('date_from'), $tz)->timezone($tz)->startOfDay();
                $query->where('placed_at', '>=', $from);
            } catch (\Throwable) {
                // Ignore malformed date filter gracefully
            }
        }

        if (filled($request->input('date_to'))) {
            try {
                $to = Carbon::parse((string) $request->input('date_to'), $tz)->timezone($tz)->endOfDay();
                $query->where('placed_at', '<=', $to);
            } catch (\Throwable) {
                // Ignore malformed date filter gracefully
            }
        }

        if (filled($request->input('q'))) {
            $escaped = addcslashes(trim((string) $request->input('q')), '%_\\');
            $pattern = '%'.$escaped.'%';
            $operator = DB::getDriverName() === 'pgsql' ? 'ILIKE' : 'LIKE';

            $query->where(function (Builder $builder) use ($operator, $pattern): void {
                $builder
                    ->where('order_number', $operator, $pattern)
                    ->orWhere('customer_name', $operator, $pattern)
                    ->orWhere('customer_phone', $operator, $pattern)
                    ->orWhereHas('user', fn (Builder $userQuery): Builder => $userQuery
                        ->where('name', $operator, $pattern)
                        ->orWhere('email', $operator, $pattern)
                        ->orWhere('phone', $operator, $pattern))
                    ->orWhereHas('restaurant', fn (Builder $restQuery): Builder => $restQuery->where('name', $operator, $pattern));
            });
        }

        $perPage = min(max((int) $request->input('per_page', 20), 1), 60);
        $page = max((int) $request->input('page', 1), 1);

        return $query->paginate(perPage: $perPage, page: $page);
    }
}
