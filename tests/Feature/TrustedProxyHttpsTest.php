<?php

namespace Tests\Feature;

use App\Models\User;
use App\Providers\AppServiceProvider;
use App\Services\CustomerPortalService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use ReflectionProperty;
use Tests\TestCase;

class TrustedProxyHttpsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    protected function tearDown(): void
    {
        TrustProxies::flushState();
        parent::tearDown();
    }

    private function webviewUser(): User
    {
        return app(CustomerPortalService::class)->registerFromWhatsapp('Proxy Customer', '+919876543210')->user;
    }

    /**
     * @return array<string, string>
     */
    private function forwardedHttps(): array
    {
        return ['X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'shop.example.com', 'X-Forwarded-Port' => '443'];
    }

    public function test_forwarded_https_request_from_a_trusted_proxy_produces_https_urls_on_the_webview(): void
    {
        TrustProxies::at('*');

        $html = $this->actingAs($this->webviewUser(), 'webview')
            ->get('http://localhost/w', $this->forwardedHttps())
            ->assertOk()
            ->getContent();

        $this->assertMatchesRegularExpression('#href="https://shop\.example\.com/webview/css/tokens\.css\?v=\d+"#', $html);
        $this->assertMatchesRegularExpression('#src="https://shop\.example\.com/webview/js/layout\.js\?v=\d+"#', $html);
        $this->assertMatchesRegularExpression('#data-update-uri="https://shop\.example\.com/livewire[^"]*/update"#', $html);
        $this->assertMatchesRegularExpression('#<script src="https://shop\.example\.com/livewire[^"]*"#', $html);

        $this->assertDoesNotMatchRegularExpression('#(?:href|src|data-update-uri)="http://#', $html, 'No http:// resource may remain on an https page.');
    }

    public function test_razorpay_checkout_script_is_always_loaded_over_https(): void
    {
        TrustProxies::at('*');

        $this->assertStringContainsString("'https://checkout.razorpay.com/v1/checkout.js'", (string) file_get_contents(public_path('webview/js/razorpay-checkout.js')));
        $this->assertStringContainsString("'https://checkout.razorpay.com/v1/checkout.js'", (string) file_get_contents(resource_path('views/storefrontend/pages/checkout.blade.php')));
    }

    public function test_without_a_trusted_proxy_forwarded_headers_are_ignored_and_behaviour_is_unchanged(): void
    {
        TrustProxies::flushState();

        // Absolute URL on purpose: relative test URLs are prefixed with APP_URL from the developer's .env.
        $html = $this->actingAs($this->webviewUser(), 'webview')
            ->get('http://localhost/w', $this->forwardedHttps())
            ->assertOk()
            ->getContent();

        $this->assertMatchesRegularExpression('#href="http://localhost/webview/css/tokens\.css\?v=\d+"#', $html);
        $this->assertStringNotContainsString('shop.example.com', $html);
        $this->assertStringNotContainsString('https://localhost', $html);
    }

    public function test_direct_local_http_request_keeps_http_urls_even_with_an_https_app_url_and_trusted_proxies(): void
    {
        config(['app.url' => 'https://tunnel.example.com']);
        TrustProxies::at('*');

        $html = $this->actingAs($this->webviewUser(), 'webview')
            ->get('http://127.0.0.1:8000/w')
            ->assertOk()
            ->getContent();

        $this->assertMatchesRegularExpression('#href="http://127\.0\.0\.1:8000/webview/css/tokens\.css\?v=\d+"#', $html);
        $this->assertMatchesRegularExpression('#data-update-uri="http://127\.0\.0\.1:8000/livewire[^"]*/update"#', $html);
        $this->assertStringNotContainsString('tunnel.example.com', $html);
        $this->assertDoesNotMatchRegularExpression('#(?:href|src|data-update-uri)="https://#', preg_replace('#https://(fonts\.googleapis\.com)[^"]*#', '', $html));
    }

    public function test_force_https_flag_is_off_by_default_and_forces_https_only_when_enabled(): void
    {
        $this->assertFalse((bool) config('app.force_https'));

        $this->bootProviderAsIfServingARealRequest(forceHttps: false);
        $this->assertStringStartsWith('http://127.0.0.1:8000', url('/x'));
        $this->assertStringStartsWith('http://127.0.0.1:8000', asset('a.css'));

        $this->bootProviderAsIfServingARealRequest(forceHttps: true);
        $this->assertStringStartsWith('https://127.0.0.1:8000', url('/x'));
        $this->assertStringStartsWith('https://', asset('a.css'));
        $this->assertStringStartsWith('https://', route('whatsapp.webview.home'));
    }

    public function test_force_https_is_ignored_in_console_and_testing(): void
    {
        config(['app.force_https' => true]);

        (new AppServiceProvider($this->app))->boot();
        $this->app['url']->setRequest(Request::create('http://127.0.0.1:8000/x'));

        $this->assertStringStartsWith('http://127.0.0.1:8000', url('/x'));
    }

    /**
     * The provider never forces https in console/testing, so present the app as a non-console, non-testing one.
     */
    private function bootProviderAsIfServingARealRequest(bool $forceHttps): void
    {
        config(['app.force_https' => $forceHttps]);

        $property = new ReflectionProperty($this->app, 'isRunningInConsole');
        $property->setValue($this->app, false);
        $this->app->instance('env', 'local');

        (new AppServiceProvider($this->app))->boot();

        // Outside a request the generator falls back to APP_URL; pin it to a plain local http request.
        $this->app['url']->setRequest(Request::create('http://127.0.0.1:8000/x'));
    }
}
