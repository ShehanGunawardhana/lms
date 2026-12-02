<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\DiscountCategory;
use App\Enums\DiscountType;
use App\Enums\RoleName;
use App\Enums\StudentKind;
use App\Enums\StudentStatus;
use App\Livewire\Finance\DiscountManager;
use App\Livewire\Student\StudentProfile;
use App\Models\Discount;
use App\Models\Guardian;
use App\Models\Institution;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use App\Services\DiscountService;
use App\Services\FeeCalculationService;
use App\Services\InstitutionContext;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class DiscountManagementTest extends TestCase
{
    use RefreshDatabase;

    private Institution $institution;

    private User $admin;

    private User $cashier;

    private User $teacher;

    private User $studentUser;

    private Student $siblingOne;

    private Student $siblingTwo;

    private Student $unrelatedStudent;

    private SchoolClass $physicsClass;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-12-02 12:00:00', 'UTC'));
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->institution = Institution::create([
            'name' => 'Apex Science Institute',
            'slug' => 'apex-science',
            'type' => 'institute',
            'timezone' => 'UTC',
            'is_active' => true,
        ]);
        app(InstitutionContext::class)->set($this->institution);

        $this->admin = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Finance Admin',
            'email' => 'admin@apex.edu',
            'status' => 'active',
            'two_factor_secret' => 'secret123',
            'two_factor_confirmed_at' => now(),
        ]);
        $this->admin->assignRole(RoleName::Admin->value);

        $this->cashier = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Desk Cashier',
            'email' => 'cashier@apex.edu',
            'status' => 'active',
        ]);
        $this->cashier->assignRole(RoleName::Cashier->value);

        $this->teacher = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Prof. Curie',
            'email' => 'curie@apex.edu',
            'status' => 'active',
        ]);
        $this->teacher->assignRole(RoleName::Teacher->value);

        $this->studentUser = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Ada Student',
            'email' => 'ada@apex.edu',
            'status' => 'active',
        ]);
        $this->studentUser->assignRole(RoleName::Student->value);

        $parentUser = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Lovelace Parent',
            'email' => 'parent@apex.edu',
            'status' => 'active',
        ]);
        $parentUser->assignRole(RoleName::Parent->value);

        $guardian = Guardian::create([
            'institution_id' => $this->institution->id,
            'user_id' => $parentUser->id,
            'relationship' => 'Mother',
        ]);

        $this->siblingOne = Student::create([
            'institution_id' => $this->institution->id,
            'user_id' => $this->studentUser->id,
            'student_code' => 'ASI-26-00001',
            'first_name' => 'Ada',
            'last_name' => 'Lovelace',
            'dob' => '2006-12-10',
            'status' => StudentStatus::Active,
            'kind' => StudentKind::Institute,
        ]);

        $this->siblingTwo = Student::create([
            'institution_id' => $this->institution->id,
            'student_code' => 'ASI-26-00002',
            'first_name' => 'Charles',
            'last_name' => 'Lovelace',
            'dob' => '2008-05-14',
            'status' => StudentStatus::Active,
            'kind' => StudentKind::Institute,
        ]);

        foreach ([$this->siblingOne, $this->siblingTwo] as $sib) {
            $sib->guardians()->attach($guardian->id, [
                'institution_id' => $this->institution->id,
                'relationship' => 'Mother',
                'is_primary' => true,
            ]);
        }

        $this->unrelatedStudent = Student::create([
            'institution_id' => $this->institution->id,
            'student_code' => 'ASI-26-00003',
            'first_name' => 'Alan',
            'last_name' => 'Turing',
            'dob' => '2006-06-23',
            'status' => StudentStatus::Active,
            'kind' => StudentKind::Institute,
        ]);

        $this->physicsClass = SchoolClass::create([
            'institution_id' => $this->institution->id,
            'teacher_id' => $this->teacher->id,
            'title' => 'Applied Physics',
            'subject' => 'Physics',
            'fee_amount' => 4000.00,
            'status' => 'active',
        ]);
    }

    public function test_route_authorization_allows_cashier_and_admin_and_blocks_others(): void
    {
        $this->actingAs($this->cashier)
            ->get(route('finance.discounts'))
            ->assertOk()
            ->assertSee('Fee Discounts &amp; Concessions', false);

        $this->actingAs($this->admin)
            ->get(route('finance.discounts'))
            ->assertOk();

        $this->actingAs($this->studentUser)
            ->get(route('finance.discounts'))
            ->assertForbidden();

        $this->actingAs($this->teacher)
            ->get(route('finance.discounts'))
            ->assertForbidden();
    }

    public function test_sibling_detection_grants_sibling_discounts_to_linked_siblings_and_calculates_fees(): void
    {
        Livewire::actingAs($this->cashier)
            ->test(DiscountManager::class)
            ->call('openGrantModal')
            ->set('grantStudentId', $this->siblingOne->id)
            ->set('grantCategory', DiscountCategory::Sibling->value)
            ->assertSee('Charles Lovelace') // Linked sibling detected automatically
            ->set('selectedSiblingIds', [$this->siblingTwo->id, $this->unrelatedStudent->id]) // Unrelated student must be ignored!
            ->set('grantType', DiscountType::Percent->value)
            ->set('grantValue', '15.00')
            ->set('grantStartsOn', '2026-12-01')
            ->set('grantReason', 'Two Lovelace siblings enrolled concurrently')
            ->call('confirmGrant')
            ->assertHasNoErrors();

        $this->assertSame(2, Discount::count());
        $this->assertTrue(Discount::where('student_id', $this->siblingOne->id)->exists());
        $this->assertTrue(Discount::where('student_id', $this->siblingTwo->id)->exists());
        $this->assertFalse(Discount::where('student_id', $this->unrelatedStudent->id)->exists());

        $feeService = app(FeeCalculationService::class);
        $sibOneFee = $feeService->calculateClassFee($this->siblingOne, $this->physicsClass, '2026-12');
        $sibTwoFee = $feeService->calculateClassFee($this->siblingTwo, $this->physicsClass, '2026-12');

        $this->assertSame(3400.0, $sibOneFee['net_amount']); // 4000 - 15% (600)
        $this->assertSame(3400.0, $sibTwoFee['net_amount']);
    }

    public function test_half_fee_preset_populates_50_percent_and_renders_on_student_profile(): void
    {
        Livewire::actingAs($this->admin)
            ->test(DiscountManager::class)
            ->call('openGrantModal', $this->unrelatedStudent->id)
            ->set('grantCategory', DiscountCategory::HalfFee->value)
            ->assertSet('grantType', DiscountType::Percent->value)
            ->assertSet('grantValue', '50.00')
            ->set('grantClassId', $this->physicsClass->id)
            ->set('grantReason', 'Half-fee concession approved by principal')
            ->call('confirmGrant')
            ->assertHasNoErrors();

        $discount = Discount::where('student_id', $this->unrelatedStudent->id)->first();
        $this->assertNotNull($discount);
        $this->assertSame(DiscountCategory::HalfFee, $discount->category);
        $this->assertSame('50.00', $discount->value);

        $fee = app(FeeCalculationService::class)->calculateClassFee($this->unrelatedStudent, $this->physicsClass, '2026-12');
        $this->assertSame(2000.0, $fee['net_amount']);
        $this->assertTrue($fee['has_half_fee']);

        Livewire::actingAs($this->admin)
            ->test(StudentProfile::class, ['student' => $this->unrelatedStudent])
            ->call('setTab', 'history')
            ->assertSee('Half-Fee Concession')
            ->assertSee('Half-fee concession approved by principal');
    }

    public function test_edit_pause_reactivate_delete_and_validation_guards(): void
    {
        $service = app(DiscountService::class);
        $feeService = app(FeeCalculationService::class);

        $discount = $service->grant($this->unrelatedStudent, [
            'category' => DiscountCategory::Merit,
            'type' => DiscountType::Fixed,
            'value' => 500,
            'class_id' => $this->physicsClass->id,
            'starts_on' => '2026-12-01',
            'reason' => 'Merit prize award',
        ], $this->admin);

        // Validation guards on Livewire form
        Livewire::actingAs($this->cashier)
            ->test(DiscountManager::class)
            ->call('openGrantModal', $this->siblingOne->id)
            ->set('grantValue', '150') // Percent > 100 invalid!
            ->set('grantReason', '')
            ->call('confirmGrant')
            ->assertHasErrors(['grantValue', 'grantReason']);

        // Edit discount via Livewire
        Livewire::actingAs($this->cashier)
            ->test(DiscountManager::class)
            ->call('openEditModal', $discount->id)
            ->set('editType', DiscountType::Percent->value)
            ->set('editValue', '25.00')
            ->set('editReason', 'Upgraded merit award to 25%')
            ->call('confirmEdit')
            ->assertHasNoErrors();

        $this->assertSame(3000.0, $feeService->calculateClassFee($this->unrelatedStudent, $this->physicsClass, '2026-12')['net_amount']);

        // Pause -> fee returns to 4000.00; Reactivate -> fee drops back to 3000.00
        Livewire::actingAs($this->cashier)
            ->test(DiscountManager::class)
            ->call('toggleActive', $discount->id);

        $this->assertSame(4000.0, $feeService->calculateClassFee($this->unrelatedStudent, $this->physicsClass, '2026-12')['net_amount']);

        Livewire::actingAs($this->cashier)
            ->test(DiscountManager::class)
            ->set('activeFilter', 'inactive')
            ->assertSee('Upgraded merit award to 25%')
            ->call('toggleActive', $discount->id);

        $this->assertSame(3000.0, $feeService->calculateClassFee($this->unrelatedStudent, $this->physicsClass, '2026-12')['net_amount']);

        // Soft delete
        Livewire::actingAs($this->cashier)
            ->test(DiscountManager::class)
            ->call('deleteDiscount', $discount->id);

        $this->assertSoftDeleted('discounts', ['id' => $discount->id]);
        $this->assertTrue(Activity::where('event', 'discount.deleted')->exists());
    }

    public function test_filters_and_multi_tenancy_isolation_protect_discounts(): void
    {
        $service = app(DiscountService::class);
        $d1 = $service->grant($this->siblingOne, [
            'category' => DiscountCategory::Sibling,
            'type' => DiscountType::Percent,
            'value' => 10,
            'starts_on' => '2026-12-01',
            'reason' => 'Sibling ten percent',
        ], $this->admin);

        $service->grant($this->unrelatedStudent, [
            'category' => DiscountCategory::HalfFee,
            'type' => DiscountType::Percent,
            'value' => 50,
            'class_id' => $this->physicsClass->id,
            'starts_on' => '2026-12-01',
            'reason' => 'Half fee scholarship',
        ], $this->admin);

        Livewire::actingAs($this->cashier)
            ->test(DiscountManager::class)
            ->set('categoryFilter', DiscountCategory::Sibling->value)
            ->assertSee('Ada Lovelace')
            ->assertDontSee('Alan Turing')
            ->set('categoryFilter', 'all')
            ->set('scopeFilter', 'global')
            ->assertSee('Sibling ten percent')
            ->assertDontSee('Half fee scholarship')
            ->set('scopeFilter', (string) $this->physicsClass->id)
            ->assertSee('Half fee scholarship')
            ->assertDontSee('Sibling ten percent');

        // Other institution isolation
        $otherInstitution = Institution::create([
            'name' => 'Nova College',
            'slug' => 'nova-college',
            'type' => 'institute',
            'timezone' => 'UTC',
            'is_active' => true,
        ]);

        $foreignAdmin = User::factory()->create([
            'institution_id' => $otherInstitution->id,
            'status' => 'active',
            'two_factor_secret' => 'secret',
            'two_factor_confirmed_at' => now(),
        ]);
        $foreignAdmin->assignRole(RoleName::Admin->value);

        Livewire::actingAs($foreignAdmin)
            ->test(DiscountManager::class)
            ->assertDontSee('Sibling ten percent')
            ->assertDontSee('Ada Lovelace');

        $this->expectException(InvalidArgumentException::class);
        $service->update($d1, ['value' => 90], $foreignAdmin);
    }
}
