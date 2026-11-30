<?php

namespace App\Http\Resources\Customer;

use App\Models\Customer\CustomerAddress;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin CustomerAddress
 */
class CustomerAddressResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'label' => $this->label,
            'recipientName' => $this->recipient_name,
            'phone' => $this->phone,
            'province' => $this->province,
            'city' => $this->city,
            'district' => $this->district,
            'commune' => (string) $this->commune,
            'street' => $this->street,
            'houseNumber' => (string) $this->house_number,
            'additionalInfo' => (string) ($this->additional_info ?? ''),
            'latitude' => $this->latitude !== null ? (float) $this->latitude : null,
            'longitude' => $this->longitude !== null ? (float) $this->longitude : null,
            'isDefault' => (bool) $this->is_default,
        ];
    }
}
