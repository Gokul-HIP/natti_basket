<?php

namespace Tests\Feature;

use App\Livewire\Storefront\Login;
use App\Livewire\Storefront\Register;
use App\Models\User;
use App\Services\Auth\MobileNumberNormalizer;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class AuthMobileNumberLimitTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_register_rejects_11_plus_digits_and_leading_1_to_5(): void
    {
        Livewire::test(Register::class)
            ->set('name', 'Test User')
            ->set('mobile_number', '98765432101')
            ->set('email', 'test11@example.com')
            ->set('password', 'StrongPass123!')
            ->set('password_confirmation', 'StrongPass123!')
            ->set('terms', true)
            ->call('register')
            ->assertHasErrors(['mobile_number'])
            ->assertSee('Enter a valid 10-digit mobile number');

        Livewire::test(Register::class)
            ->set('name', 'Test User')
            ->set('mobile_number', '5123456789')
            ->set('email', 'test5@example.com')
            ->set('password', 'StrongPass123!')
            ->set('password_confirmation', 'StrongPass123!')
            ->set('terms', true)
            ->call('register')
            ->assertHasErrors(['mobile_number'])
            ->assertSee('Enter a valid 10-digit mobile number');
    }

    public function test_register_accepts_valid_10_digit_and_normalises_prefixes(): void
    {
        $normalizer = app(MobileNumberNormalizer::class);
        $expected = $normalizer->canonical('9876543210');

        $this->assertSame($expected, $normalizer->canonical('+919876543210'));
        $this->assertSame($expected, $normalizer->canonical('09876543210'));

        Livewire::test(Register::class)
            ->set('name', 'Ananya Rao')
            ->set('mobile_number', '+919876543210')
            ->set('email', 'ananya@example.com')
            ->set('password', 'StrongPass123!')
            ->set('password_confirmation', 'StrongPass123!')
            ->set('terms', true)
            ->call('register')
            ->assertHasNoErrors();

        $this->assertSame($expected, User::query()->where('email', 'ananya@example.com')->value('mobile_number'));
    }

    public function test_login_allows_email_and_rejects_11_plus_digit_mobile(): void
    {
        $user = User::factory()->create([
            'email' => 'buyer@example.com',
            'password' => Hash::make('Secret123!'),
        ]);

        Livewire::test(Login::class)
            ->set('identifier', '9876543210123')
            ->set('password', 'Secret123!')
            ->call('login')
            ->assertHasErrors(['identifier'])
            ->assertSee('Enter a valid 10-digit mobile number');

        Livewire::test(Login::class)
            ->set('identifier', $user->email)
            ->set('password', 'Secret123!')
            ->call('login')
            ->assertHasNoErrors();
    }

    public function test_login_page_shows_short_otp_label_and_inner_btn_wrappers(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('Sign in with OTP')
            ->assertDontSee('Sign in via One-Time Password (OTP)')
            ->assertSee('btn-inner', false);
    }
}
