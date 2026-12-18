<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StorefrontScrollRiseTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_page_includes_scroll_rise_script_and_cart_page_does_not(): void
    {
        $this->get(route('storefront.home'))
            ->assertOk()
            ->assertSee('storefront/js/scroll-rise.js', false);

        $this->get(route('storefront.cart'))
            ->assertOk()
            ->assertDontSee('scroll-rise.js', false);
    }
}
