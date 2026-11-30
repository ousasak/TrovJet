<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\Auth\UserRole;
use App\Enums\Order\OrderChannel;
use App\Enums\Order\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Order\OrderStatusHistory;
use App\Support\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ActivityLogController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        if ($request->user()?->role !== UserRole::Admin) {
            return ApiResponse::error(message: 'Forbidden', status: 403);
        }

        $perPage = min(max((int) $request->input('per_page', 25), 1), 60);
        $page = max((int) $request->input('page', 1), 1);

        $query = OrderStatusHistory::query()
            ->with(['order:id,order_number,channel', 'changedBy:id,name,email,role'])
            ->orderByDesc('occurred_at')
            ->orderByDesc('id');

        if (filled($request->input('q'))) {
            $escaped = addcslashes(trim((string) $request->input('q')), '%_\\');
            $pattern = '%'.$escaped.'%';
            $operator = DB::getDriverName() === 'pgsql' ? 'ILIKE' : 'LIKE';

            $query->where(function (Builder $builder) use ($operator, $pattern): void {
                $builder
                    ->where('note', $operator, $pattern)
                    ->orWhere('status', $operator, $pattern)
                    ->orWhereHas('order', fn (Builder $oq): Builder => $oq->where('order_number', $operator, $pattern))
                    ->orWhereHas('changedBy', fn (Builder $uq): Builder => $uq->where('name', $operator, $pattern));
            });
        }

        $paginator = $query->paginate(perPage: $perPage, page: $page);

        $items = $paginator->getCollection()->map(static function (OrderStatusHistory $entry): array {
            $actorRole = $entry->changedBy?->role instanceof UserRole
                ? $entry->changedBy->role->value
                : ($entry->changedBy?->role !== null ? (string) $entry->changedBy->role : null);

            return [
                'id' => $entry->id,
                'orderNumber' => $entry->order?->order_number,
                'channel' => $entry->order?->channel instanceof OrderChannel
                    ? $entry->order->channel->value
                    : ($entry->order?->channel !== null ? (string) $entry->order->channel : null),
                'status' => $entry->status instanceof OrderStatus ? $entry->status->value : (string) $entry->status,
                'note' => $entry->note,
                'actorName' => $entry->changedBy?->name,
                'actorRole' => $actorRole,
                'occurredAt' => $entry->occurred_at?->toIso8601String(),
            ];
        })->values()->all();

        return ApiResponse::success(
            data: $items,
            message: 'Activity logs loaded',
            meta: ApiResponse::paginationMeta($paginator),
        );
    }
}
