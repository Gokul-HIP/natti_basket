<?php

namespace Tests\Feature;

use App\Enums\AdminRole;
use App\Enums\AgronomistRole;
use App\Enums\ProductVerificationStatus;
use App\Enums\UnitOfMeasure;
use App\Livewire\Admin\Agronomists\Show as AdminAgronomistShow;
use App\Livewire\Admin\ProductVerifications\Index as AdminProductVerificationsIndex;
use App\Livewire\AgronomistPortal\AssignedProducts;
use App\Livewire\AgronomistPortal\Dashboard as AgronomistDashboard;
use App\Livewire\AgronomistPortal\Profile as AgronomistProfile;
use App\Livewire\AgronomistPortal\ReviewHistory;
use App\Livewire\AgronomistPortal\ReviewProduct;
use App\Models\AdminAuditLog;
use App\Models\Agronomist;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVerification;
use App\Models\User;
use App\Services\AgronomistService;
use App\Services\ProductService;
use App\Services\ProductVerificationService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class Phase9ExtensionAgronomistPortalTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $orderManager;

    private Category $category;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->seed(RoleSeeder::class);

        $this->admin = User::factory()->create();
        $this->admin->assignRole(AdminRole::Admin->value);

        $this->orderManager = User::factory()->create();
        $this->orderManager->assignRole(AdminRole::OrderManager->value);

        $this->category = Category::create([
            'name' => 'Fresh Greens',
            'slug' => 'fresh-greens',
            'is_active' => true,
        ]);

        $this->product = app(ProductService::class)->create($this->admin, [
            'name' => 'Organic Coriander',
            'sku' => 'NB-COR-1',
            'category_id' => $this->category->id,
            'unit_quantity' => 100,
            'unit_of_measure' => UnitOfMeasure::Gram->value,
            'selling_price_paise' => 2000,
            'actual_price_paise' => 2500,
        ]);
    }

    public function test_agronomist_portal_account_creation_login_redirect_and_route_isolation(): void
    {
        $agronomist = app(AgronomistService::class)->create($this->admin, [
            'name' => 'Dr. Meena Iyer',
            'qualification' => 'M.Sc. Agriculture',
        ]);

        Livewire::actingAs($this->admin)
            ->test(AdminAgronomistShow::class, ['agronomist' => $agronomist])
            ->call('openCreatePortalModal')
            ->set('portalEmail', 'meena.agronomist@naatibasket.test')
            ->set('portalPassword', 'SecretPass@123')
            ->call('createPortalAccount')
            ->assertHasNoErrors()
            ->assertDispatched('naati-toast', type: 'success', title: 'Portal Account Created');

        $agronomist->refresh();
        $user = $agronomist->user;
        $this->assertNotNull($user);
        $this->assertTrue($user->hasRole(AgronomistRole::Agronomist->value));
        $this->assertTrue($agronomist->hasActivePortalAccount());

        // Login redirects Agronomist to Agronomist Portal Dashboard
        auth()->logout();
        $loginResponse = $this->post('/login', [
            'email' => 'meena.agronomist@naatibasket.test',
            'password' => 'SecretPass@123',
        ]);
        $loginResponse->assertRedirect(route('agronomist.dashboard'));

        // Agronomist can access /agronomist/* routes
        $this->actingAs($user)->get(route('agronomist.dashboard'))->assertOk();
        $this->actingAs($user)->get(route('agronomist.products.index'))->assertOk();
        $this->actingAs($user)->get(route('agronomist.history'))->assertOk();
        $this->actingAs($user)->get(route('agronomist.profile'))->assertOk();

        // Agronomist is strictly blocked from /admin/* routes
        $this->actingAs($user)->get(route('admin.dashboard'))->assertForbidden();
        $this->actingAs($user)->get(route('admin.products.index'))->assertForbidden();
        $this->actingAs($user)->get(route('admin.product-verifications.index'))->assertForbidden();

        // Non-agronomist Admin cannot access /agronomist/* routes
        $this->actingAs($this->admin)->get(route('agronomist.dashboard'))->assertForbidden();
    }

    public function test_suspended_or_inactive_agronomist_is_blocked_from_portal(): void
    {
        $service = app(AgronomistService::class);
        $agronomist = $service->create($this->admin, [
            'name' => 'Dr. Arjun Verma',
            'qualification' => 'Ph.D. Soil Science',
        ]);

        $created = $service->createPortalAccount($this->admin, $agronomist, 'arjun@naatibasket.test', 'SecretPass@123');
        $user = $created['agronomist']->user;

        // Suspend portal access
        Livewire::actingAs($this->admin)
            ->test(AdminAgronomistShow::class, ['agronomist' => $agronomist])
            ->call('togglePortalAccess')
            ->assertDispatched('naati-toast', type: 'warning', title: 'Portal Access Updated');

        $this->actingAs($user)->get(route('agronomist.dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();

        // Re-enable portal access, then deactivate agronomist profile
        $service->setPortalAccess($this->admin, $agronomist->fresh(), true);
        $service->toggleStatus($this->admin, $agronomist->fresh());

        $this->actingAs($user)->get(route('agronomist.dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_two_stage_workflow_return_reject_reassignment_and_display_rules(): void
    {
        $agrService = app(AgronomistService::class);
        $verService = app(ProductVerificationService::class);

        $agr1 = $agrService->create($this->admin, ['name' => 'Dr. First', 'qualification' => 'Ph.D.']);
        $agr1User = $agrService->createPortalAccount($this->admin, $agr1, 'first@naatibasket.test', 'SecretPass@123')['agronomist']->user;
        $agr1->refresh();

        $agr2 = $agrService->create($this->admin, ['name' => 'Dr. Second', 'qualification' => 'M.Sc.']);
        $agr2User = $agrService->createPortalAccount($this->admin, $agr2, 'second@naatibasket.test', 'SecretPass@123')['agronomist']->user;
        $agr2->refresh();

        // Assign to Agronomist 1
        $assigned = $verService->assignProduct($this->admin, $this->product, $agr1, 'Verify leaf quality');
        $this->assertSame(ProductVerificationStatus::Assigned, $assigned->status);
        $this->assertFalse($this->product->fresh()->nutrition_approved);

        // Cross-agronomist access to ReviewProduct must return 403
        Livewire::actingAs($agr2User)
            ->test(ReviewProduct::class, ['verification' => $assigned])
            ->assertForbidden();

        // Agronomist 1 starts review and submits Needs Review without remarks -> validation error
        Livewire::actingAs($agr1User)
            ->test(ReviewProduct::class, ['verification' => $assigned])
            ->call('startReview')
            ->assertDispatched('naati-toast', type: 'info', title: 'Review Started')
            ->set('decision', 'needs_review')
            ->set('remarks', '')
            ->call('submitReview')
            ->assertHasErrors(['remarks']);

        // Agronomist 1 submits Needs Review WITH remarks + supporting document
        $doc = UploadedFile::fake()->image('lab_report.png', 300, 300);
        Livewire::actingAs($agr1User)
            ->test(ReviewProduct::class, ['verification' => $assigned])
            ->set('decision', 'needs_review')
            ->set('remarks', 'Moisture content slightly high; retest needed.')
            ->set('documentUpload', $doc)
            ->call('submitReview')
            ->assertHasNoErrors();

        $assigned->refresh();
        $this->assertSame(ProductVerificationStatus::SubmittedNeedsReview, $assigned->status);
        $this->assertNotNull($assigned->document_path);
        $this->assertNull($this->product->fresh()->qualifiedAgronomistVerification());

        // Admin CANNOT approve a SubmittedNeedsReview submission
        try {
            $verService->adminApprove($this->admin, $assigned);
            $this->fail('Expected ValidationException when approving SubmittedNeedsReview.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('verification', $e->errors());
        }

        // Admin returns submission for further review with mandatory remarks
        Livewire::actingAs($this->admin)
            ->test(AdminProductVerificationsIndex::class)
            ->call('openReviewModal', $assigned->id)
            ->set('adminRemarks', 'Please inspect fresh batch #2.')
            ->call('returnSubmission')
            ->assertHasNoErrors();

        $assigned->refresh();
        $this->assertSame(ProductVerificationStatus::ReturnedByAdmin, $assigned->status);
        $this->assertNull($this->product->fresh()->qualifiedAgronomistVerification());

        // Agronomist 1 resubmits as Verified
        Livewire::actingAs($agr1User)
            ->test(ReviewProduct::class, ['verification' => $assigned])
            ->set('decision', 'verified')
            ->set('remarks', 'Batch #2 passes all organic & moisture checks.')
            ->call('submitReview')
            ->assertHasNoErrors();

        $assigned->refresh();
        $this->assertSame(ProductVerificationStatus::SubmittedVerified, $assigned->status);
        // Still NOT visible to customers before Admin approval!
        $this->assertNull($this->product->fresh()->qualifiedAgronomistVerification());

        // Admin approves -> now visible to customers, and nutrition_approved remains untouched (false)
        Livewire::actingAs($this->admin)
            ->test(AdminProductVerificationsIndex::class)
            ->call('openReviewModal', $assigned->id)
            ->set('adminRemarks', 'Approved for customer badge')
            ->call('approveSubmission')
            ->assertHasNoErrors();

        $this->assertNotNull($this->product->fresh()->qualifiedAgronomistVerification());
        $this->assertFalse($this->product->fresh()->nutrition_approved);

        // Reassign finalized ApprovedByAdmin to Agronomist 2 -> preserves historical ApprovedByAdmin with is_current = false, and hides badge until new approval
        $reassigned = $verService->assignProduct($this->admin, $this->product, $agr2, 'Annual re-verification');
        $this->assertSame(ProductVerificationStatus::ApprovedByAdmin, $assigned->fresh()->status);
        $this->assertFalse($assigned->fresh()->is_current);
        $this->assertTrue($reassigned->is_current);
        $this->assertNull($this->product->fresh()->qualifiedAgronomistVerification());

        // Reassigning an in-progress Assigned row marks it Reassigned
        $reassignedAgain = $verService->assignProduct($this->admin, $this->product, $agr1, 'Reassign while pending');
        $this->assertSame(ProductVerificationStatus::Reassigned, $reassigned->fresh()->status);
        $this->assertFalse($reassigned->fresh()->is_current);
        $reassigned = $reassignedAgain;

        // Agronomist 1 submits Verified, Admin rejects -> badge stays hidden
        $submitted2 = $verService->submitAgronomistDecision($agr1User, $reassigned, 'verified', 'Looks good');
        $rejected = $verService->adminReject($this->admin, $submitted2, 'Certificate expired');
        $this->assertSame(ProductVerificationStatus::RejectedByAdmin, $rejected->status);
        $this->assertNull($this->product->fresh()->qualifiedAgronomistVerification());

        // Verify Agronomist Portal pages render cleanly for Agronomist 1 & 2
        Livewire::actingAs($agr1User)->test(AgronomistDashboard::class)->assertOk();
        Livewire::actingAs($agr1User)->test(AssignedProducts::class)->assertOk();
        Livewire::actingAs($agr1User)->test(ReviewHistory::class)->assertOk();
        Livewire::actingAs($agr1User)->test(AgronomistProfile::class)->assertOk();
    }

    public function test_unauthorized_admin_staff_cannot_assign_or_manage_portal_accounts(): void
    {
        $agr = app(AgronomistService::class)->create($this->admin, ['name' => 'Dr. Test', 'qualification' => 'Ph.D.']);

        Livewire::actingAs($this->orderManager)
            ->test(AdminAgronomistShow::class, ['agronomist' => $agr])
            ->assertForbidden();

        Livewire::actingAs($this->orderManager)
            ->test(AdminProductVerificationsIndex::class)
            ->assertForbidden();
    }

    public function test_invite_setup_token_activation_single_use_public_register_disabled_and_audit_logs(): void
    {
        // Customer sign-up at /register is intentionally public; agronomists have no public sign-up route
        // and the portal is unreachable without an invited, activated account.
        $this->get('/register')->assertOk();
        $this->get('/agronomist/register')->assertNotFound();
        $this->get('/agronomist/dashboard')->assertRedirect(route('login'));

        $agrService = app(AgronomistService::class);
        $agr = $agrService->create($this->admin, [
            'name' => 'Dr. Invite Token',
            'qualification' => 'Ph.D. Agronomy',
        ]);

        // Create portal account WITHOUT password -> generates setup_url & PendingActivation
        $created = $agrService->createPortalAccount($this->admin, $agr, 'invite@naatibasket.test');
        $setupUrl = $created['setup_url'];
        $this->assertNotNull($setupUrl);

        $agr->refresh();
        $this->assertFalse($agr->portal_access_enabled);
        $this->assertFalse($agr->hasActivePortalAccount());

        parse_str((string) parse_url($setupUrl, PHP_URL_QUERY), $query);
        $pathSegments = explode('/', trim((string) parse_url($setupUrl, PHP_URL_PATH), '/'));
        $token = end($pathSegments);

        // Complete password setup using token
        $this->post('/reset-password', [
            'token' => $token,
            'email' => $query['email'] ?? 'invite@naatibasket.test',
            'password' => 'FreshInvitePass@123',
            'password_confirmation' => 'FreshInvitePass@123',
        ])->assertRedirect(route('login'));

        $agr->refresh();
        $this->assertTrue($agr->portal_access_enabled);
        $this->assertTrue($agr->hasActivePortalAccount());

        // Token cannot be reused
        $this->post('/reset-password', [
            'token' => $token,
            'email' => $query['email'] ?? 'invite@naatibasket.test',
            'password' => 'AnotherPass@1234',
            'password_confirmation' => 'AnotherPass@1234',
        ])->assertSessionHasErrors('email');

        // Verify AuditLogger recorded events without leaking secrets
        $logs = AdminAuditLog::query()->get();
        $this->assertTrue($logs->contains('action', 'agronomist.account_created'));
        $serializedLogs = $logs->toJson();
        $this->assertStringNotContainsString($token, $serializedLogs);
        $this->assertStringNotContainsString('FreshInvitePass@123', $serializedLogs);
    }

    public function test_needs_review_recovery_workflow_product_correction_new_assignment_and_approval(): void
    {
        $agrService = app(AgronomistService::class);
        $verService = app(ProductVerificationService::class);
        $prodService = app(ProductService::class);

        $agr1 = $agrService->create($this->admin, ['name' => 'Dr. Reviewer One', 'qualification' => 'Ph.D.']);
        $agr1User = $agrService->createPortalAccount($this->admin, $agr1, 'rev1@naatibasket.test', 'SecretPass@123')['agronomist']->user;
        $agr1->refresh();

        $agr2 = $agrService->create($this->admin, ['name' => 'Dr. Reviewer Two', 'qualification' => 'M.Sc.']);
        $agr2User = $agrService->createPortalAccount($this->admin, $agr2, 'rev2@naatibasket.test', 'SecretPass@123')['agronomist']->user;
        $agr2->refresh();

        // 1. Initial assignment -> Agronomist 1 submits Needs Review
        $first = $verService->assignProduct($this->admin, $this->product, $agr1, 'Initial check');
        $verService->submitAgronomistDecision($agr1User, $first, 'needs_review', 'Packaging claim needs correction');
        $first->refresh();

        $this->assertSame(ProductVerificationStatus::SubmittedNeedsReview, $first->status);
        $this->assertNull($this->product->fresh()->qualifiedAgronomistVerification());

        // 2. Needs Review cannot be approved directly
        try {
            $verService->adminApprove($this->admin, $first);
            $this->fail('Expected ValidationException when approving SubmittedNeedsReview directly.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('verification', $e->errors());
        }

        // 3. Product correction by Admin does NOT overwrite verification history
        $prodService->update($this->admin, $this->product->fresh(), [
            'name' => 'Organic Coriander (Corrected)',
            'sku' => $this->product->sku,
            'category_id' => $this->category->id,
            'unit_quantity' => 100,
            'unit_of_measure' => UnitOfMeasure::Gram->value,
            'selling_price_paise' => 2000,
            'actual_price_paise' => 2500,
            'short_description' => 'Corrected organic sourcing statement',
        ]);

        $this->assertSame(ProductVerificationStatus::SubmittedNeedsReview, $first->fresh()->status);
        $this->assertTrue($first->fresh()->is_current);

        // 4. New assignment to Agronomist 2 preserves previous SubmittedNeedsReview record
        $second = $verService->assignProduct($this->admin, $this->product->fresh(), $agr2, 'Re-verify after product correction');
        $this->assertFalse($first->fresh()->is_current);
        $this->assertSame(ProductVerificationStatus::SubmittedNeedsReview, $first->fresh()->status);
        $this->assertSame('Packaging claim needs correction', $first->fresh()->agronomist_remarks);
        $this->assertTrue($second->is_current);
        $this->assertSame(ProductVerificationStatus::Assigned, $second->status);

        // 5. Newly assigned agronomist submits Verified -> badge still hidden until Admin approval
        $verService->submitAgronomistDecision($agr2User, $second, 'verified', 'Corrected product passes checks');
        $this->assertSame(ProductVerificationStatus::SubmittedVerified, $second->fresh()->status);
        $this->assertNull($this->product->fresh()->qualifiedAgronomistVerification());

        // 6. Admin approves -> customer-facing badge appears & nutrition_approved remains independent (false)
        $approved = $verService->adminApprove($this->admin, $second->fresh(), 'Final approval granted');
        $this->assertSame(ProductVerificationStatus::ApprovedByAdmin, $approved->status);

        $qualified = $this->product->fresh()->qualifiedAgronomistVerification();
        $this->assertNotNull($qualified);
        $this->assertSame($second->id, $qualified->id);
        $this->assertFalse($this->product->fresh()->nutrition_approved);
        $this->assertSame(2, ProductVerification::query()->where('product_id', $this->product->id)->count());
    }
}
