<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\CustomerRole;
use App\Enums\UnitOfMeasure;
use App\Livewire\Storefront\Wishlist as StorefrontWishlist;
use App\Livewire\Storefront\WishlistIndicator;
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
            ->assertSee('product-card__wish is-saved', false)
            ->call('remove', 'drop-bean')
            ->assertDispatched('wishlist-updated')
            ->assertDontSee('Drop Bean')
            ->assertDontSee('data-testid="wishlist-product-drop-bean"', false)
            ->assertSee('Keep Carrot')
            ->assertSee('1 Saved Item')
            ->assertSee('data-testid="wishlist-remove-keep-carrot"', false)
            ->assertSee('product-card__wish is-saved', false)
            ->call('remove', 'keep-carrot')
            ->assertDispatched('wishlist-updated')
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

    public function test_wishlist_indicator_tracks_add_and_remove_without_refresh(): void
    {
        $customer = $this->customer();
        $first = $this->publishableProduct(['name' => 'Header One', 'slug' => 'header-one']);
        $second = $this->publishableProduct(['name' => 'Header Two', 'slug' => 'header-two']);
        $service = app(WishlistService::class);

        $service->add($customer, $first);
        $service->add($customer, $second);

        $indicator = Livewire::actingAs($customer)
            ->test(WishlistIndicator::class)
            ->assertSet('count', 2)
            ->assertSee('data-testid="header-wishlist-count"', false)
            ->assertSeeHtml('>2</span>');

        Livewire::actingAs($customer)
            ->test(StorefrontWishlist::class)
            ->call('remove', 'header-two')
            ->assertDispatched('wishlist-updated', function (string $name, array $params) use ($first): bool {
                return $name === 'wishlist-updated'
                    && ($params['count'] ?? null) === 1
                    && ($params['slugs'] ?? null) === [$first->slug]
                    && ($params['saved'] ?? null) === false;
            });

        $indicator
            ->dispatch('wishlist-updated', count: 1, slugs: [$first->slug], slug: $second->slug, saved: false)
            ->assertSet('count', 1)
            ->assertSeeHtml('>1</span>')
            ->assertDontSeeHtml('>2</span>');

        $this->actingAs($customer)
            ->postJson(route('storefront.wishlist.toggle', ['product' => $second->slug]))
            ->assertOk()
            ->assertJson(['saved' => true, 'count' => 2]);

        $indicator
            ->dispatch('wishlist-updated', count: 2, slugs: [$first->slug, $second->slug], slug: $second->slug, saved: true)
            ->assertSet('count', 2)
            ->assertSeeHtml('>2</span>');

        $indicator
            ->dispatch('wishlist-updated', count: 0, slugs: [], slug: $first->slug, saved: false)
            ->assertSet('count', 0)
            ->assertDontSee('data-testid="header-wishlist-count"', false);
    }

    public function test_wishlist_page_renders_livewire_header_indicator(): void
    {
        $customer = $this->customer();
        $product = $this->publishableProduct(['slug' => 'badge-product']);
        app(WishlistService::class)->add($customer, $product);

        $this->actingAs($customer)
            ->get(route('storefront.wishlist'))
            ->assertOk()
            ->assertSee('data-testid="header-wishlist-count"', false)
            ->assertSee('data-wishlist-livewire="1"', false)
            ->assertSee('data-testid="header-wishlist-heart"', false)
            ->assertSeeHtml('>1</span>');
    }

    public function test_wishlist_renders_inline_heart_svgs_and_breadcrumb(): void
    {
        $customer = $this->customer();
        $product = $this->publishableProduct(['name' => 'Heart Tomato', 'slug' => 'heart-tomato']);
        app(WishlistService::class)->add($customer, $product);

        $this->actingAs($customer)
            ->get(route('storefront.wishlist'))
            ->assertOk()
            ->assertSee('data-testid="wishlist-breadcrumb"', false)
            ->assertSee('>Home</a>', false)
            ->assertSee('>My Account</a>', false)
            ->assertSee('aria-current="page">Wishlist</span>', false)
            ->assertSee('class="crumb-sep"', false)
            ->assertSee('data-testid="wishlist-heart-heart-tomato"', false)
            ->assertSee('product-card__wish is-saved', false)
            ->assertSee('icon-4 icon-fill', false)
            ->assertSee('<svg', false)
            ->assertDontSee('data-icon="heart"', false);

        $this->actingAs($customer)
            ->get(route('storefront.home'))
            ->assertOk()
            ->assertSee('data-testid="header-wishlist-heart"', false)
            ->assertSee('data-wishlist-livewire="1"', false)
            ->assertSee('"slugs":["heart-tomato"]', false);
    }

    public function test_livewire_updates_keep_inline_heart_markup(): void
    {
        $customer = $this->customer();
        $first = $this->publishableProduct(['name' => 'Stay Heart', 'slug' => 'stay-heart']);
        $second = $this->publishableProduct(['name' => 'Go Heart', 'slug' => 'go-heart']);

        app(WishlistService::class)->add($customer, $first);
        app(WishlistService::class)->add($customer, $second);

        Livewire::actingAs($customer)
            ->test(StorefrontWishlist::class)
            ->assertSee('data-testid="wishlist-heart-stay-heart"', false)
            ->assertSee('data-testid="wishlist-heart-go-heart"', false)
            ->call('remove', 'go-heart')
            ->assertDontSee('data-testid="wishlist-heart-go-heart"', false)
            ->assertSee('data-testid="wishlist-heart-stay-heart"', false)
            ->assertSee('icon-4 icon-fill', false)
            ->assertSee('data-testid="wishlist-breadcrumb"', false)
            ->assertSee('aria-current="page">Wishlist</span>', false);

        Livewire::actingAs($customer)
            ->test(WishlistIndicator::class)
            ->assertSee('data-testid="header-wishlist-heart"', false)
            ->assertSee('<svg', false)
            ->dispatch('wishlist-updated', count: 1, slugs: [$first->slug])
            ->assertSet('count', 1)
            ->assertSee('data-testid="header-wishlist-heart"', false)
            ->assertSee('<svg', false)
            ->assertSeeHtml('>1</span>')
            ->dispatch('wishlist-updated', count: 0, slugs: [])
            ->assertSet('count', 0)
            ->assertSee('data-testid="header-wishlist-heart"', false)
            ->assertDontSee('data-testid="header-wishlist-count"', false);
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
