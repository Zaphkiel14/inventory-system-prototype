<?php

namespace App\Http\Resources;

use App\Models\PropertyRegistrationRequests;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * What PMSS sees of a registration request. The document line and its number
 * stay hidden until the line's document is finalized.
 *
 * @mixin PropertyRegistrationRequests
 */
class PropertyRegistrationRequestResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $line = $this->line;
        $finalizedLine = $line !== null && $line->document?->isFinalized() ? $line : null;

        return [
            'id' => $this->id,
            'external_ref' => $this->external_ref,
            'equipment_type_code' => $this->equipment_type_code,
            'description' => $this->description,
            'brand' => $this->brand,
            'model' => $this->model,
            'serial_number' => $this->serial_number,
            'property_number_claimed' => $this->property_number_claimed,
            'location_text' => $this->location_text,
            'custodian_name' => $this->custodian_name,
            'inventory_item_id' => $this->inventory_item_id,
            'status' => $this->status->value,
            'reason' => $this->reason,
            'property_document_line_id' => $finalizedLine?->id,
            'property_number' => $finalizedLine?->property_number,
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
