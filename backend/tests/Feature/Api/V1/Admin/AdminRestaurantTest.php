<?php

namespace Tests\Feature\Api\V1\Admin;

use App\Enums\Catalog\CouponDiscountType;
use App\Enums\Catalog\RestaurantStatus;
use App\Events\Admin\RestaurantStatusUpdated;
use App\Models\Auth\User;
use App\Models\Catalog\Coupon;
use App\Models\Catalog\Restaurant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class AdminRestaurantTest extends TestCase
{
    use RefreshDatabase;

    public function test_non_admin_cannot_access_admin_endpoints(): void
    {
        $customer = User::factory()->create();

        $this->getJson('/api/v1/admin/overview')->assertUnauthorized();

        $this->actingAs($customer)
            ->getJson('/api/v1/admin/overview')
            ->assertForbidden();

        $this->actingAs($customer)
            ->getJson('/api/v1/admin/coupons')
            ->assertForbidden();

        $this->actingAs($customer)
            ->getJson('/api/v1/admin/users')
            ->assertForbidden();
    }

    public function test_admin_can_view_overview_search_restaurants_and_approve_restaurant(): void
    {
        Event::fake([RestaurantStatusUpdated::class]);

        $admin = User::factory()->admin()->create();
        Restaurant::factory()->pending()->create([
            'slug' => 'new-bistro',
            'name' => 'New Bistro',
        ]);
        Restaurant::factory()->create([
            'slug' => 'approved-shop',
            'name' => 'Approved Shop',
        ]);

        $this->actingAs($admin)
            ->getJson('/api/v1/admin/overview')
            ->assertOk()
            ->assertJsonPath('data.restaurants.pending', 1)
            ->assertJsonPath('data.restaurants.approved', 1)
            ->assertJsonPath('data.orders.total', 0);

        $this->actingAs($admin)
            ->getJson('/api/v1/admin/restaurants?status=pending&q=Bistro')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.slug', 'new-bistro')
            ->assertJsonPath('data.0.status', RestaurantStatus::Pending->value);

        $this->actingAs($admin)
            ->patchJson('/api/v1/admin/restaurants/new-bistro/status', [
                'status' => RestaurantStatus::Approved->value,
            ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.slug', 'new-bistro')
            ->assertJsonPath('data.status', RestaurantStatus::Approved->value);

        $this->assertDatabaseHas('restaurants', [
            'slug' => 'new-bistro',
            'status' => RestaurantStatus::Approved->value,
        ]);

        Event::assertDispatched(RestaurantStatusUpdated::class);
    }

    public function test_admin_can_list_and_toggle_coupons_and_list_users(): void
    {
        $admin = User::factory()->admin()->create(['email' => 'boss@gmail.com']);
        User::factory()->create(['name' => 'Sophea Customer', 'email' => 'sophea@example.com']);

        $coupon = Coupon::query()->create([
            'code' => 'ADMIN10',
            'description' => '10% off',
            'discount_type' => CouponDiscountType::Percent->value,
            'value' => 10,
            'minimum_order' => 5,
            'active' => true,
        ]);

        $this->actingAs($admin)
            ->getJson('/api/v1/admin/coupons')
            ->assertOk()
            ->assertJsonPath('data.0.code', 'ADMIN10')
            ->assertJsonPath('data.0.active', true);

        $this->actingAs($admin)
            ->patchJson("/api/v1/admin/coupons/{$coupon->id}/toggle")
            ->assertOk()
            ->assertJsonPath('data.active', false);

        $this->actingAs($admin)
            ->getJson('/api/v1/admin/users?q=Sophea')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.email', 'sophea@example.com');
    }
}
