<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Models\User;
use App\Services\DeliveryInstructionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class Phase10DeliveryInstructionServiceTest extends TestCase
{
    use RefreshDatabase;

    private DeliveryInstructionService $service;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('naatibasket_test', DB::selectOne('select database() as d')->d);

        $this->service = app(DeliveryInstructionService::class);
        $this->admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $this->actingAs($this->admin);
    }

    public function test_build_snapshot_for_multiple_options_and_custom_text(): void
    {
        $door = $this->service->createOption($this->admin, [
            'label' => 'Leave at the door',
            'code' => 'leave_at_door',
        ]);
        $call = $this->service->createOption($this->admin, [
            'label' => 'Call on arrival',
            'code' => 'call_on_arrival',
        ]);

        $built = $this->service->buildSnapshot(
            [$door->id, $call->id],
            'Please call on arrival.'
        );

        $this->assertCount(2, $built['snapshot']['options']);
        $this->assertSame('Please call on arrival.', $built['snapshot']['custom_text']);
        $this->assertSame(
            'Leave at the door | Call on arrival | Please call on arrival.',
            $built['courier_text']
        );
    }

    public function test_rejects_custom_text_over_500_characters(): void
    {
        $this->expectException(ValidationException::class);

        $this->service->buildSnapshot([], str_repeat('a', 501));
    }

    public function test_rejects_inactive_or_unknown_option_ids(): void
    {
        $option = $this->service->createOption($this->admin, [
            'label' => 'Inactive',
            'code' => 'inactive_opt',
            'is_active' => false,
        ]);

        $this->expectException(ValidationException::class);
        $this->service->buildSnapshot([$option->id]);
    }
}
