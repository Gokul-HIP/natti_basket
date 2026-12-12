<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\CustomerRole;
use App\Enums\UnitOfMeasure;
use App\Livewire\Storefront\Wishlist as StorefrontWishlist;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Models\Wishlist;
use App\Services\WishlistService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class StorefrontWishlistTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_authenticated_customer_can_add_and_remove_published_product(): void
    {
        $customer = $this->customer();
        $product = $this->publishableProduct();

        $this->actingAs($customer)
            ->postJson(route('storefront.wishlist.toggle', ['product' => $product->slug]))
            ->assertOk()
            ->assertJson(['saved' => true, 'slug' => $product->slug, 'count' => 1]);

        $this->assertDatabaseHas('wishlists', [
            'user_id' => $customer->id,
            'product_id' => $product->id,
        ]);

        $this->actingAs($customer)
            ->postJson(route('storefront.wishlist.toggle', ['product' => $product->slug]))
            ->assertOk()
            ->assertJson(['saved' => false, 'count' => 0]);

        $this->assertDatabaseMissing('wishlists', [
            'user_id' => $customer->id,
            'product_id' => $product->id,
        ]);
    }

    public function test_duplicate_wishlist_entries_are_prevented_and_guest_is_rejected(): void
    {
        $customer = $this->customer();
        $product = $this->publishableProduct();
        $service = app(WishlistService::class);

        $service->add($customer, $product);
        $service->add($customer, $product);

        $this->assertSame(1, Wishlist::query()->where('user_id', $customer->id)->count());

        $this->postJson(route('storefront.wishlist.toggle', ['product' => $product->slug]))
            ->assertUnauthorized();
    }

    public function test_customer_cannot_view_or_remove_another_customers_wishlist(): void
    {
        $owner = $this->customer('owner@example.com');
        $intruder = $this->customer('intruder@example.com');
        $product = $this->publishableProduct();

        app(WishlistService::class)->add($owner, $product);

        $this->actingAs($intruder)
            ->get(route('storefront.wishlist'))
            ->assertOk()
            ->assertDontSee($product->name)
            ->assertDontSee('data-testid="wishlist-product-'.$product->slug.'"', false);

        $this->actingAs($intruder)
            ->deleteJson(route('storefront.wishlist.destroy', ['product' => $product->slug]))
            ->assertOk()
            ->assertJson(['saved' => false, 'count' => 0]);

        $this->assertDatabaseHas('wishlists', [
            'user_id' => $owner->id,
            'product_id' => $product->id,
        ]);
    }

    public function test_wishlist_page_lists_saved_publishable_products_and_hides_unpublished(): void
    {
        $customer = $this->customer();
        $published = $this->publishableProduct(['name' => 'Saved Tomato', 'slug' => 'saved-tomato']);
        $unpublished = $this->publishableProduct([
            'name' => 'Hidden Bean',
            'slug' => 'hidden-bean',
            'is_active' => false,
        ]);

        Wishlist::query()->create(['user_id' => $customer->id, 'product_id' => $published->id]);
        Wishlist::query()->create(['user_id' => $customer->id, 'product_id' => $unpublished->id]);

        $this->actingAs($customer)
            ->get(route('storefront.wishlist'))
            ->assertOk()
            ->assertSee('Saved Tomato')
            ->assertSee('data-testid="wishlist-product-saved-tomato"', false)
            ->assertDontSee('Hidden Bean')
            ->assertSee('"count":1', false);

        $this->actingAs($customer)
            ->get(route('storefront.wishlist.status'))
            ->assertOk()
            ->assertJson([
                'count' => 1,
                'slugs' => ['saved-tomato'],
            ]);
    }

    public function test_guest_wishlist_page_redirects_to_login_and_unpublished_cannot_be_added(): void
    {
        $this->get(route('storefront.wishlist'))
            ->assertRedirect();

        Livewire::test(StorefrontWishlist::class)
            ->assertRedirect(route('login', ['redirect' => route('storefront.wishlist')]));

        $customer = $this->customer();
        $unpublished = $this->publishableProduct([
            'slug' => 'draft-wish',
            'is_active' => false,
        ]);

        $this->actingAs($customer)
            ->postJson(route('storefront.wishlist.toggle', ['product' => $unpublished->slug]))
            ->assertNotFound();
    }

    public function test_livewire_remove_updates_list_and_count_immediately(): void
    {
        $customer = $this->customer();
        $first = $this->publishableProduct(['name' => 'Keep Carrot', 'slug' => 'keep-carrot']);
        $second = $this->publishableProduct(['name' => 'Drop Bean', 'slug' => 'drop-bean']);

        app(WishlistService::class)->add($customer, $first);
        app(WishlistService::class)->add($customer, $second);

        Livewire::actingAs($customer)
            ->test(StorefrontWishlist::class)
            ->assertSee('Keep Carrot')
            ->assertSee('Drop Bean')
            ->assertSee('2 Saved Items')
            ->assertSee('data-testid="wishlist-product-drop-bean"', false)
            ->call('remove', 'drop-bean')
            ->assertDontSee('Drop Bean')
            ->assertDontSee('data-testid="wishlist-product-drop-bean"', false)
            ->assertSee('Keep Carrot')
            ->assertSee('1 Saved Item')
            ->call('remove', 'keep-carrot')
            ->assertDontSee('Keep Carrot')
            ->assertSee('Your wishlist is waiting!')
            ->assertSee('data-testid="wishlist-empty"', false);

        $this->assertDatabaseMissing('wishlists', [
            'user_id' => $customer->id,
            'product_id' => $first->id,
        ]);
        $this->assertDatabaseMissing('wishlists', [
            'user_id' => $customer->id,
            'product_id' => $second->id,
        ]);
    }

    public function test_livewire_remove_cannot_delete_another_customers_entry(): void
    {
        $owner = $this->customer('owner-live@example.com');
        $intruder = $this->customer('intruder-live@example.com');
        $product = $this->publishableProduct(['slug' => 'owned-wish']);

        app(WishlistService::class)->add($owner, $product);

        Livewire::actingAs($intruder)
            ->test(StorefrontWishlist::class)
            ->call('remove', 'owned-wish')
            ->assertDontSee('data-testid="wishlist-product-owned-wish"', false);

        $this->assertDatabaseHas('wishlists', [
            'user_id' => $owner->id,
            'product_id' => $product->id,
        ]);
    }

    private function customer(string $email = 'wish-customer@example.com'): User
    {
        $user = User::factory()->create([
            'email' => $email,
            'account_status' => AccountStatus::Active,
        ]);
        $user->assignRole(CustomerRole::Customer->value);

        return $user;
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function publishableProduct(array $overrides = []): Product
    {
        $category = Category::query()->create([
            'name' => 'Wish Cat',
            'slug' => 'wish-cat-'.uniqid(),
            'is_active' => true,
        ]);

        return Product::query()->create(array_merge([
            'category_id' => $category->id,
            'sku' => 'NB-WISH-'.uniqid(),
            'name' => 'Wish Product',
            'slug' => 'wish-product-'.uniqid(),
            'unit_quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'selling_price_paise' => 3000,
            'actual_price_paise' => 3500,
            'is_active' => true,
        ], $overrides));
    }
}
