<?php

namespace App\Http\Resources\Table;

use App\Models\Table\TableMerge;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin TableMerge
 */
class TableMergeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'primarySessionId' => $this->primary_session_id,
            'primarySessionNumber' => $this->relationLoaded('primarySession') ? $this->primarySession?->session_number : null,
            'primaryTableId' => $this->primary_table_id,
            'primaryTableNumber' => $this->relationLoaded('primaryTable') ? $this->primaryTable?->table_number : null,
            'secondaryTableIds' => $this->secondary_table_ids ?? [],
            'absorbedSessionIds' => $this->absorbed_session_ids ?? [],
            'mergedByName' => $this->relationLoaded('mergedBy') ? $this->mergedBy?->name : null,
            'reason' => $this->reason,
            'details' => $this->details ?? [],
            'mergedAt' => $this->merged_at?->toIso8601String(),
        ];
    }
}
