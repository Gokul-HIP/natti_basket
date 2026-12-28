<?php

namespace Tests;

use App\Contracts\PaymentGatewayInterface;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Automated tests run under APP_ENV=testing and default to SandboxPaymentGateway
        // so suites never hit real Razorpay endpoints. Tests covering Razorpay override
        // payment.gateway to 'razorpay' with Http::fake().
        config([
            'payment.gateway' => 'sandbox',
            'whatsapp.link_key' => config('whatsapp.link_key') ?: base64_encode(str_repeat('t', SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES)),
        ]);
        $this->app->forgetInstance(PaymentGatewayInterface::class);
    }

    /**
     * Enforce the real MySQL test database guard before any database traits run.
     *
     * @return array<class-string, int>
     */
    protected function setUpTraits()
    {
        $this->assertSafeTestDatabaseConnection();

        return parent::setUpTraits();
    }

    protected function assertSafeTestDatabaseConnection(): void
    {
        $defaultConnection = (string) config('database.default');
        $connection = DB::connection();
        $driverName = $connection->getDriverName();
        $configuredDb = (string) config("database.connections.{$defaultConnection}.database");
        $resolvedDb = (string) $connection->getDatabaseName();

        if ($defaultConnection !== 'mysql' || $driverName !== 'mysql') {
            throw new RuntimeException(
                "TEST DB GUARD ABORT: Expected mysql test connection, got default='{$defaultConnection}', driver='{$driverName}'."
            );
        }

        $serverDb = (string) ($connection->selectOne('SELECT DATABASE() AS db')->db ?? '');

        if ($resolvedDb !== 'naatibasket_test' || $serverDb !== 'naatibasket_test' || $configuredDb !== 'naatibasket_test') {
            throw new RuntimeException(
                "TEST DB GUARD ABORT: Refusing to run tests against '{$resolvedDb}' (configured='{$configuredDb}', server='{$serverDb}'). Required: 'naatibasket_test'."
            );
        }
    }
}
