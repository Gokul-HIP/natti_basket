<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\AdminRole;
use App\Livewire\Admin\Profile;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class ProfilePhotoDp2Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Storage::fake('public');
    }

    private function makeStaffUser(string $name = 'Raju Rider'): User
    {
        $user = User::factory()->create([
            'name' => $name,
            'account_status' => AccountStatus::Active,
        ]);
        $user->assignRole(AdminRole::DeliveryPartner->value);

        return $user;
    }

    public function test_upload_valid_image_stores_file_and_updates_user(): void
    {
        $user = $this->makeStaffUser();
        $file = UploadedFile::fake()->image('avatar.png', 200, 200);

        Livewire::actingAs($user)
            ->test(Profile::class)
            ->set('photo', $file)
            ->call('savePhoto')
            ->assertHasNoErrors();

        $user->refresh();
        $this->assertNotNull($user->profile_photo_path);
        $this->assertStringStartsWith('profile-photos/'.$user->id.'/', $user->profile_photo_path);
        Storage::disk('public')->assertExists($user->profile_photo_path);
    }

    public function test_invalid_type_svg_oversize_and_small_image_are_rejected(): void
    {
        $user = $this->makeStaffUser();

        $svg = UploadedFile::fake()->createWithContent('bad.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>');
        Livewire::actingAs($user)
            ->test(Profile::class)
            ->set('photo', $svg)
            ->assertHasErrors(['photo']);

        $oversize = UploadedFile::fake()->image('huge.jpg', 300, 300)->size(2500);
        Livewire::actingAs($user)
            ->test(Profile::class)
            ->set('photo', $oversize)
            ->assertHasErrors(['photo']);

        $tiny = UploadedFile::fake()->image('tiny.png', 50, 50);
        Livewire::actingAs($user)
            ->test(Profile::class)
            ->set('photo', $tiny)
            ->assertHasErrors(['photo']);

        $this->assertNull($user->fresh()->profile_photo_path);
    }

    public function test_replace_deletes_old_file_and_remove_clears_photo(): void
    {
        $user = $this->makeStaffUser();
        $first = UploadedFile::fake()->image('first.png', 200, 200);
        $second = UploadedFile::fake()->image('second.jpg', 220, 220);

        Livewire::actingAs($user)
            ->test(Profile::class)
            ->set('photo', $first)
            ->call('savePhoto')
            ->assertHasNoErrors();

        $firstPath = $user->fresh()->profile_photo_path;
        $this->assertNotNull($firstPath);
        Storage::disk('public')->assertExists($firstPath);

        Livewire::actingAs($user)
            ->test(Profile::class)
            ->set('photo', $second)
            ->call('savePhoto')
            ->assertHasNoErrors();

        $secondPath = $user->fresh()->profile_photo_path;
        $this->assertNotNull($secondPath);
        $this->assertNotSame($firstPath, $secondPath);
        Storage::disk('public')->assertMissing($firstPath);
        Storage::disk('public')->assertExists($secondPath);

        Livewire::actingAs($user)
            ->test(Profile::class)
            ->call('removePhoto')
            ->assertHasNoErrors();

        $this->assertNull($user->fresh()->profile_photo_path);
        Storage::disk('public')->assertMissing($secondPath);
    }

    public function test_another_user_cannot_change_my_photo(): void
    {
        $userA = $this->makeStaffUser('Alice One');
        $userB = $this->makeStaffUser('Bob Two');
        $file = UploadedFile::fake()->image('bob.png', 200, 200);

        Livewire::actingAs($userB)
            ->test(Profile::class)
            ->set('photo', $file)
            ->call('savePhoto')
            ->assertHasNoErrors();

        $this->assertNull($userA->fresh()->profile_photo_path);
        $this->assertNotNull($userB->fresh()->profile_photo_path);
    }

    public function test_header_shows_photo_when_set_and_initial_when_not(): void
    {
        $user = $this->makeStaffUser('Kiran Rao');

        $withoutPhoto = $this->actingAs($user)->get(route('admin.profile'));
        $withoutPhoto->assertOk();
        $withoutPhoto->assertSee('KR');
        $withoutPhoto->assertDontSee('/storage/profile-photos/', false);

        $user->forceFill(['profile_photo_path' => 'profile-photos/'.$user->id.'/sample.webp'])->save();

        $withPhoto = $this->actingAs($user->fresh())->get(route('admin.profile'));
        $withPhoto->assertOk();
        $withPhoto->assertSee('/storage/profile-photos/'.$user->id.'/sample.webp', false);
    }

    public function test_my_profile_heading_does_not_double_escape_ampersand(): void
    {
        $user = $this->makeStaffUser();

        $response = $this->actingAs($user)->get(route('admin.profile'));
        $response->assertOk();

        $html = $response->getContent();
        $this->assertStringNotContainsString('&amp;amp;', $html);
        // The rendered <h1> should contain HTML-escaped single "&" (My Profile &amp; Security), never double-escaped.
        $this->assertMatchesRegularExpression('/<h1[^>]*>[^<]*My Profile &amp; Security[^<]*<\/h1>/', $html);
    }
}
