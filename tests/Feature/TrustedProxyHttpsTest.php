<?php

namespace Tests\Feature;

use App\Providers\AppServiceProvider;
use App\Services\CustomerPortalService;
use App\Services\WhatsAppLinkToken;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\DataProvider;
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

    private function mPath(): string
    {
        app(CustomerPortalService::class)->registerFromWhatsapp('Proxy Customer', '+919876543210');

        return '/m/'.app(WhatsAppLinkToken::class)->issue('+919876543210');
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

        $html = $this->get('http://localhost'.$this->mPath(), $this->forwardedHttps())
            ->assertOk()
            ->getContent();

        $this->assertMatchesRegularExpression('#href="https://shop\.example\.com/webview/css/tokens\.css\?v=\d+"#', $html);
        $this->assertMatchesRegularExpression('#src="https://shop\.example\.com/webview/js/m-app\.js\?v=\d+"#', $html);
        $this->assertDoesNotMatchRegularExpression('#(?:href|src)="http://#', $html, 'No http:// resource may remain on an https page.');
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

        $html = $this->get('http://localhost'.$this->mPath(), $this->forwardedHttps())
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

        $html = $this->get('http://127.0.0.1:8000'.$this->mPath())
            ->assertOk()
            ->getContent();

        $this->assertMatchesRegularExpression('#href="http://127\.0\.0\.1:8000/webview/css/tokens\.css\?v=\d+"#', $html);
        $this->assertStringNotContainsString('tunnel.example.com', $html);
        $this->assertDoesNotMatchRegularExpression('#(?:href|src)="https://#', preg_replace('#https://(fonts\.googleapis\.com)[^"]*#', '', $html));
    }

    public function test_force_https_flag_is_off_by_default_and_forces_https_only_when_enabled(): void
    {
        $this->bootProviderAsIfServingARealRequest(forceHttps: false);
        $this->assertStringStartsWith('http://127.0.0.1:8000', url('/x'));
        $this->assertStringStartsWith('http://127.0.0.1:8000', asset('a.css'));

        $this->bootProviderAsIfServingARealRequest(forceHttps: true);
        $this->assertStringStartsWith('https://127.0.0.1:8000', url('/x'));
        $this->assertStringStartsWith('https://', asset('a.css'));
        $this->assertStringStartsWith('https://', route('whatsapp.m.home', ['token' => 'testtoken']));
    }

    public function test_force_https_is_ignored_in_console_and_testing(): void
    {
        config(['app.force_https' => true]);

        (new AppServiceProvider($this->app))->boot();
        $this->app['url']->setRequest(Request::create('http://127.0.0.1:8000/x'));

        $this->assertStringStartsWith('http://127.0.0.1:8000', url('/x'));
    }

    private function bootProviderAsIfServingARealRequest(
        bool $forceHttps,
        string $requestUrl = 'http://127.0.0.1:8000/x',
        ?string $appUrl = null,
    ): void {
        config(['app.force_https' => $forceHttps]);

        if ($appUrl !== null) {
            config(['app.url' => $appUrl]);
        }

        $property = new ReflectionProperty($this->app, 'isRunningInConsole');
        $property->setValue($this->app, false);
        $this->app->instance('env', 'local');

        $request = Request::create($requestUrl);
        $this->app->instance('request', $request);

        (new AppServiceProvider($this->app))->boot();

        $this->app->instance('env', 'testing');
        $this->app['url']->setRequest($request);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function publicPages(): array
    {
        return ['mobile home' => ['mobile'], 'storefront home' => ['/']];
    }

    #[DataProvider('publicPages')]
    public function test_request_host_equal_to_the_https_app_url_host_gives_https_urls_without_forwarded_headers(string $path): void
    {
        $this->bootProviderAsIfServingARealRequest(false, 'http://tunnel.example.com/x', 'https://tunnel.example.com/');

        $this->assertStringStartsWith('https://tunnel.example.com', url('/x'));
        $this->assertStringStartsWith('https://tunnel.example.com', asset('a.css'));
        $this->assertStringStartsWith('https://tunnel.example.com', route('whatsapp.m.home', ['token' => 'testtoken']));

        $target = $path === 'mobile' ? $this->mPath() : $path;
        $html = $this->get('http://tunnel.example.com'.$target)
            ->assertOk()
            ->getContent();

        $this->assertMatchesRegularExpression('#href="https://tunnel\.example\.com/[^"]+\.css#', $html);
        $this->assertDoesNotMatchRegularExpression('#(?:href|src)="http://#', $html);
    }

    public function test_host_match_ignores_case_port_and_trailing_slash(): void
    {
        $this->bootProviderAsIfServingARealRequest(false, 'http://TUNNEL.example.com:8443/x', 'https://tunnel.Example.com/');

        $this->assertStringStartsWith('https://tunnel.example.com:8443', url('/x'));
    }

    public function test_another_host_with_the_same_https_app_url_keeps_http(): void
    {
        foreach (['http://127.0.0.1:8000/x' => 'http://127.0.0.1:8000', 'http://localhost:8000/x' => 'http://localhost:8000'] as $requestUrl => $expectedRoot) {
            $this->bootProviderAsIfServingARealRequest(false, $requestUrl, 'https://tunnel.example.com');

            $this->assertStringStartsWith($expectedRoot, url('/x'));
            $this->assertStringStartsWith($expectedRoot, asset('a.css'));
            $this->assertStringStartsWith($expectedRoot, route('whatsapp.m.home', ['token' => 'testtoken']));
        }

        $html = $this->get('http://127.0.0.1:8000'.$this->mPath())->assertOk()->getContent();
        $this->assertMatchesRegularExpression('#href="http://127\.0\.0\.1:8000/webview/css/tokens\.css\?v=\d+"#', $html);

        $storefront = $this->get('http://127.0.0.1:8000/')->assertOk()->getContent();
        $this->assertStringNotContainsString('tunnel.example.com', $storefront);
        $this->assertStringNotContainsString('https://127.0.0.1', $storefront);
    }

    public function test_an_http_app_url_never_forces_https_even_for_its_own_host(): void
    {
        $this->bootProviderAsIfServingARealRequest(false, 'http://localhost:8000/x', 'http://localhost:8000');

        $this->assertStringStartsWith('http://localhost:8000', url('/x'));
    }

    public function test_force_https_true_forces_https_for_any_host(): void
    {
        $this->bootProviderAsIfServingARealRequest(true, 'http://127.0.0.1:8000/x', 'http://localhost:8000');

        $this->assertStringStartsWith('https://127.0.0.1:8000', url('/x'));

        $html = $this->get('http://127.0.0.1:8000'.$this->mPath())->assertOk()->getContent();
        $this->assertMatchesRegularExpression('#href="https://127\.0\.0\.1:8000/webview/css/tokens\.css\?v=\d+"#', $html);
    }

    public function test_cloudflare_visitor_https_from_a_trusted_proxy_gives_https_urls(): void
    {
        TrustProxies::at('*');

        $html = $this->get('http://localhost'.$this->mPath(), ['CF-Visitor' => '{"scheme":"https"}'])
            ->assertOk()
            ->getContent();

        $this->assertMatchesRegularExpression('#href="https://localhost/webview/css/tokens\.css\?v=\d+"#', $html);
    }

    public function test_cloudflare_visitor_header_is_ignored_when_the_proxy_is_not_trusted(): void
    {
        TrustProxies::flushState();

        $html = $this->get('http://localhost'.$this->mPath(), ['CF-Visitor' => '{"scheme":"https"}'])
            ->assertOk()
            ->getContent();

        $this->assertMatchesRegularExpression('#href="http://localhost/webview/css/tokens\.css\?v=\d+"#', $html);
        $this->assertStringNotContainsString('https://localhost', $html);
    }
}
