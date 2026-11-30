<?php

namespace Tests\Unit\Catalog;

use App\Enums\Catalog\CouponDiscountType;
use App\Models\Catalog\Coupon;
use App\Rules\CambodianPhoneRule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class EnumAndRuleTest extends TestCase
{
    use RefreshDatabase;

    public function test_coupon_observer_normalizes_code_to_uppercase(): void
    {
        $coupon = Coupon::query()->create([
            'code' => '  khmer24  ',
            'discount_type' => CouponDiscountType::Percent->value,
            'value' => 15,
            'minimum_order' => 10,
            'active' => true,
        ]);

        $this->assertSame('KHMER24', $coupon->code);
    }

    public function test_cambodian_phone_rule_validates_local_and_international_formats(): void
    {
        $valid = Validator::make(
            ['phone' => '+855 12 345 678'],
            ['phone' => ['required', new CambodianPhoneRule]]
        );
        $this->assertFalse($valid->fails());

        $local = Validator::make(
            ['phone' => '092345678'],
            ['phone' => ['required', new CambodianPhoneRule]]
        );
        $this->assertFalse($local->fails());

        $invalid = Validator::make(
            ['phone' => '12345'],
            ['phone' => ['required', new CambodianPhoneRule]]
        );
        $this->assertTrue($invalid->fails());
    }
}
