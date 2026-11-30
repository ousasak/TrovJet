<?php

namespace Tests\Feature\Api\V1\Customer;

use App\Enums\Order\OrderStatus;
use App\Models\Auth\User;
use App\Models\Catalog\Coupon;
use App\Models\Catalog\Restaurant;
use App\Models\Customer\CustomerAddress;
use Database\Seeders\SingleShopSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerStorefrontContractTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_coupon_validation_calculates_discount_and_rejects_invalid_cases(): void
    {
        $this->seed(SingleShopSeeder::class);

        $this->getJson('/api/v1/coupons/validate?code=trov15&subtotal=20')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.code', 'TROV15')
            ->assertJsonPath('data.discountType', 'percent')
            ->assertJsonPath('data.estimatedDiscount', 3);

        $this->getJson('/api/v1/coupons/validate?code=TROV15&subtotal=2')
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        Coupon::query()->create([
            'code' => 'EXPIRED10',
            'description' => 'Expired offer',
            'discount_type' => 'fixed',
            'value' => 10,
            'minimum_order' => 0,
            'ends_at' => now()->subDay(),
            'active' => true,
        ]);

        $this->getJson('/api/v1/coupons/validate?code=EXPIRED10&subtotal=20')
            ->assertStatus(422)
            ->assertJsonPath('success', false);
    }

    public function test_customer_can_crud_addresses_and_enforce_single_default_and_ownership(): void
    {
        $this->seed(SingleShopSeeder::class);

        $customer = User::factory()->create(['email' => 'fresh-customer@gmail.com']);
        $otherUser = User::factory()->create(['email' => 'other-customer@gmail.com']);

        $first = $this->actingAs($customer)
            ->postJson('/api/v1/customer/addresses', [
                'label' => 'Home',
                'recipientName' => 'Bopha Chea',
                'phone' => '012345678',
                'province' => 'Phnom Penh',
                'city' => 'Phnom Penh',
                'district' => 'Chamkar Mon',
                'commune' => '',
                'street' => 'St. 288',
                'houseNumber' => '',
                'additionalInfo' => 'Yellow gate',
                'isDefault' => false,
            ])
            ->assertCreated()
            ->assertJsonPath('data.isDefault', true);

        $firstId = $first->json('data.id');

        $second = $this->actingAs($customer)
            ->postJson('/api/v1/customer/addresses', [
                'label' => 'Work',
                'recipientName' => 'Bopha Chea',
                'phone' => '012345678',
                'province' => 'Phnom Penh',
                'city' => 'Phnom Penh',
                'district' => 'Daun Penh',
                'commune' => 'Phsar Thmei',
                'street' => 'St. 13',
                'houseNumber' => '22A',
                'additionalInfo' => '',
                'isDefault' => true,
            ])
            ->assertCreated()
            ->assertJsonPath('data.isDefault', true);

        $secondId = $second->json('data.id');

        $this->assertFalse((bool) CustomerAddress::query()->findOrFail($firstId)->is_default);

        $this->actingAs($customer)
            ->patchJson("/api/v1/customer/addresses/{$firstId}", ['isDefault' => true])
            ->assertOk()
            ->assertJsonPath('data.isDefault', true);

        $this->assertFalse((bool) CustomerAddress::query()->findOrFail($secondId)->is_default);

        $this->actingAs($otherUser)
            ->deleteJson("/api/v1/customer/addresses/{$firstId}")
            ->assertForbidden();

        $this->actingAs($customer)
            ->deleteJson("/api/v1/customer/addresses/{$firstId}")
            ->assertOk();

        $this->assertTrue((bool) CustomerAddress::query()->findOrFail($secondId)->is_default);
    }

    public function test_foods_endpoint_supports_only_available_and_category_id_filters_and_patch_cancel(): void
    {
        $this->seed(SingleShopSeeder::class);

        $shopResponse = $this->getJson('/api/v1/shop')
            ->assertOk()
            ->assertJsonPath('data.name', 'TrovJet');

        $this->assertNotEmpty($shopResponse->json('data.coupons'));

        $categoryId = $shopResponse->json('data.categories.0.id');

        $this->getJson("/api/v1/foods?only_available=true&category_id={$categoryId}")
            ->assertOk()
            ->assertJsonPath('data.0.menuCategoryId', $categoryId);

        $customer = User::query()->where('email', 'customer@gmail.com')->firstOrFail();

        $created = $this->actingAs($customer)
            ->postJson('/api/v1/customer/orders', [
                'fulfilment' => 'pickup',
                'payment_method' => 'cash',
                'items' => [
                    [
                        'food_id' => 'sovann-khmer-kitchen--amok-trey',
                        'quantity' => 1,
                        'selections' => [
                            ['group_id' => 'portion', 'choice_id' => 'regular'],
                            ['group_id' => 'spice', 'choice_id' => 'mild'],
                        ],
                    ],
                ],
            ])
            ->assertCreated();

        $orderId = $created->json('data.id');

        $this->actingAs($customer)
            ->patchJson("/api/v1/customer/orders/{$orderId}/cancel")
            ->assertOk()
            ->assertJsonPath('data.status', OrderStatus::Cancelled->value);

        $this->assertNotNull(Restaurant::query()->where('is_primary', true)->first());
    }
}
