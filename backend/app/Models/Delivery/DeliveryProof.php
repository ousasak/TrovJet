<?php

namespace App\Models\Delivery;

use App\Enums\Delivery\DeliveryProofType;
use App\Models\Auth\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeliveryProof extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'delivery_id',
        'driver_user_id',
        'proof_type',
        'photo_path',
        'recipient_name',
        'signature_note',
        'pin_verified',
        'latitude',
        'longitude',
        'captured_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'proof_type' => DeliveryProofType::class,
            'pin_verified' => 'boolean',
            'latitude' => 'float',
            'longitude' => 'float',
            'captured_at' => 'datetime',
        ];
    }

    public function delivery(): BelongsTo
    {
        return $this->belongsTo(Delivery::class);
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'driver_user_id');
    }
}
