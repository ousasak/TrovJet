<?php

namespace App\Http\Resources\Table;

use App\Models\Table\TableTransfer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin TableTransfer
 */
class TableTransferResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'diningSessionId' => $this->dining_session_id,
            'sessionNumber' => $this->relationLoaded('session') ? $this->session?->session_number : null,
            'fromTableId' => $this->from_table_id,
            'fromTableNumber' => $this->relationLoaded('fromTable') ? $this->fromTable?->table_number : null,
            'toTableId' => $this->to_table_id,
            'toTableNumber' => $this->relationLoaded('toTable') ? $this->toTable?->table_number : null,
            'transferredByName' => $this->relationLoaded('transferredBy') ? $this->transferredBy?->name : null,
            'reason' => $this->reason,
            'transferredAt' => $this->transferred_at?->toIso8601String(),
        ];
    }
}
