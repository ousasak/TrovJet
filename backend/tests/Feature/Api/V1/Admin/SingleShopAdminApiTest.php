<?php

namespace Tests\Feature\Api\V1\Admin;

use App\Enums\Auth\UserRole;
use App\Models\Auth\User;
use App\Models\Catalog\MenuCategory;
use Database\Seeders\Core\CoreSeeder;
use Database\Seeders\SingleShopSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SingleShopAdminApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_manage_categories_foods_coupons_users_settings_and_reports(): void
    {
        Storage::fake('public');
        $this->seed([CoreSeeder::class, SingleShopSeeder::class]);

        $admin = User::query()->where('email', 'admin@gmail.com')->firstOrFail();
        $staff = User::query()->where('email', 'cashier@gmail.com')->firstOrFail();

        // Staff cannot access /admin endpoints
        $this->actingAs($staff)
            ->getJson('/api/v1/admin/shop')
            ->assertForbidden();

        // 1. Overview & Reports & Activity logs
        $this->actingAs($admin)
            ->getJson('/api/v1/admin/overview')
            ->assertOk()
            ->assertJsonPath('data.shop.slug', 'sovann-khmer-kitchen')
            ->assertJsonPath('data.foods.total', 13)
            ->assertJsonPath('data.categories', 4)
            ->assertJsonPath('data.orders.total', 3);

        $this->actingAs($admin)
            ->getJson('/api/v1/admin/reports')
            ->assertOk()
            ->assertJsonPath('data.summary.totalOrders', 3);

        $this->actingAs($admin)
            ->getJson('/api/v1/admin/activity-logs')
            ->assertOk()
            ->assertJsonPath('success', true);

        // 2. Upload image
        $uploadRes = $this->actingAs($admin)
            ->postJson('/api/v1/admin/uploads/image', [
                'image' => UploadedFile::fake()->image('dish.jpg', 200, 200),
                'folder' => 'foods',
            ]);
        $uploadRes->assertCreated()->assertJsonPath('success', true);
        $uploadedPath = $uploadRes->json('data.path');
        $this->assertNotEmpty($uploadedPath);

        // 3. Category CRUD + delete safeguard
        $catCreate = $this->actingAs($admin)
            ->postJson('/api/v1/admin/categories', [
                'name' => 'Seasonal Specials',
                'active' => true,
            ])
            ->assertCreated();
        $newCategoryId = $catCreate->json('data.id');

        $existingCategory = MenuCategory::query()->where('name', 'Signature Khmer')->firstOrFail();
        $this->actingAs($admin)
            ->deleteJson("/api/v1/admin/categories/{$existingCategory->id}")
            ->assertUnprocessable();

        $this->actingAs($admin)
            ->patchJson("/api/v1/admin/categories/{$newCategoryId}", [
                'name' => 'Chef Specials',
                'active' => true,
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Chef Specials');

        // 4. Product CRUD with options & addons
        $foodCreate = $this->actingAs($admin)
            ->postJson('/api/v1/admin/foods', [
                'menu_category_id' => $newCategoryId,
                'name' => 'Roasted Duck Curry',
                'sku' => 'SKK-099',
                'description' => 'Rich red curry with roasted duck.',
                'price' => 7.50,
                'discount_price' => 6.80,
                'image_url' => $uploadedPath,
                'popular' => true,
                'available' => true,
                'prep_minutes' => 18,
                'option_groups' => [
                    [
                        'name' => 'Spice',
                        'choices' => [
                            ['name' => 'Mild', 'price_delta' => 0],
                            ['name' => 'Spicy', 'price_delta' => 0.5],
                        ],
                    ],
                ],
                'addons' => [
                    ['name' => 'Steamed Baguette', 'price' => 1.0],
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('data.sku', 'SKK-099')
            ->assertJsonPath('data.optionGroups.0.choices.1.priceDelta', 0.5)
            ->assertJsonPath('data.addons.0.name', 'Steamed Baguette');

        $foodSlug = $foodCreate->json('data.id');

        $this->actingAs($admin)
            ->patchJson("/api/v1/admin/foods/{$foodSlug}/toggle-available")
            ->assertOk()
            ->assertJsonPath('data.available', false);

        $this->actingAs($admin)
            ->deleteJson("/api/v1/admin/foods/{$foodSlug}")
            ->assertOk();

        // Can now delete empty category
        $this->actingAs($admin)
            ->deleteJson("/api/v1/admin/categories/{$newCategoryId}")
            ->assertOk();

        // 5. Coupon CRUD
        $couponCreate = $this->actingAs($admin)
            ->postJson('/api/v1/admin/coupons', [
                'code' => 'THESIS20',
                'description' => '20% off celebration',
                'discount_type' => 'percent',
                'value' => 20,
                'minimum_order' => 5,
                'maximum_discount' => 6,
                'usage_limit' => 100,
                'usage_limit_per_user' => 2,
                'active' => true,
            ])
            ->assertCreated()
            ->assertJsonPath('data.code', 'THESIS20')
            ->assertJsonPath('data.usageLimitPerUser', 2);

        $couponId = $couponCreate->json('data.id');

        $this->actingAs($admin)
            ->patchJson("/api/v1/admin/coupons/{$couponId}", [
                'code' => 'THESIS25',
                'discount_type' => 'percent',
                'value' => 25,
                'minimum_order' => 6,
                'active' => true,
            ])
            ->assertOk()
            ->assertJsonPath('data.code', 'THESIS25');

        $this->actingAs($admin)
            ->deleteJson("/api/v1/admin/coupons/{$couponId}")
            ->assertOk();

        // 6. Shop Settings Update
        $this->actingAs($admin)
            ->putJson('/api/v1/admin/shop', [
                'name' => 'Sovann Khmer Kitchen - Flagship',
                'phone' => '+85512345678',
                'email' => 'contact@sovannkhmer.example',
                'address' => 'Street 310, Phnom Penh',
                'delivery_fee' => 1.50,
                'free_delivery_threshold' => 20.00,
                'minimum_order' => 4.00,
                'service_fee' => 0.30,
                'delivery_enabled' => true,
                'pickup_enabled' => true,
                'pos_enabled' => true,
                'payment_methods' => ['cash', 'khqr', 'aba'],
                'opening_time' => '08:00',
                'closing_time' => '21:30',
                'business_days' => ['mon', 'tue', 'wed', 'thu', 'fri', 'sat'],
                'enforce_opening_hours' => false,
                'temporarily_closed' => false,
                'exchange_rate' => 4050,
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Sovann Khmer Kitchen - Flagship')
            ->assertJsonPath('data.exchangeRate', 4050);

        // Public /shop reflects saved updates
        $this->getJson('/api/v1/shop')
            ->assertOk()
            ->assertJsonPath('data.name', 'Sovann Khmer Kitchen - Flagship')
            ->assertJsonPath('data.serviceFee', 0.3);

        // 7. Users create/update + self-demotion protection
        $createdUser = $this->actingAs($admin)
            ->postJson('/api/v1/admin/users', [
                'name' => 'Sokha Cashier',
                'email' => 'sokha.staff@gmail.com',
                'phone' => '+85512999888',
                'role' => UserRole::RestaurantStaff->value,
                'password' => '12345678',
            ])
            ->assertCreated()
            ->assertJsonPath('data.role', UserRole::RestaurantStaff->value);

        $this->actingAs($admin)
            ->patchJson("/api/v1/admin/users/{$admin->id}", [
                'name' => $admin->name,
                'role' => UserRole::Customer->value,
            ])
            ->assertUnprocessable();

        $this->actingAs($admin)
            ->patchJson('/api/v1/admin/users/'.$createdUser->json('data.id'), [
                'name' => 'Sokha Senior',
                'role' => UserRole::RestaurantOwner->value,
            ])
            ->assertOk()
            ->assertJsonPath('data.role', UserRole::RestaurantOwner->value);
    }
}
