<?php

namespace App\Models\Catalog;

use Illuminate\Database\Eloquent\Model;

class ExchangeRate extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'base_currency',
        'quote_currency',
        'rate',
        'effective_from',
        'active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rate' => 'float',
            'effective_from' => 'datetime',
            'active' => 'boolean',
        ];
    }

    public static function current(string $base = 'USD', string $quote = 'KHR'): ?self
    {
        return static::query()
            ->where('base_currency', $base)
            ->where('quote_currency', $quote)
            ->where('active', true)
            ->where('effective_from', '<=', now())
            ->orderByDesc('effective_from')
            ->first();
    }
}
