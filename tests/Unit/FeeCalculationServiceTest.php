<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Enums\DiscountCategory;
use App\Enums\DiscountType;
use App\Enums\EnrollmentStatus;
use App\Enums\FreeCardStatus;
use App\Enums\FreeCardType;
use App\Enums\PaymentStatus;
use App\Enums\RoleName;
use App\Enums\StudentKind;
use App\Enums\StudentStatus;
use App\Models\AcademicYear;
use App\Models\Discount;
use App\Models\FreeCard;
use App\Models\Guardian;
use App\Models\Institution;
use App\Models\SchoolClass;
use App\Models\Setting;
use App\Models\Student;
use App\Models\User;
use App\Services\FeeCalculationService;
use App\Services\InstitutionContext;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class FeeCalculationServiceTest extends TestCase
{
    use RefreshDatabase;

    private Institution $institution;

    private User $admin;

    private User $cashier;

    private User $teacher;

    private Student $student;

    private SchoolClass $physicsClass;

    private SchoolClass $mathClass;

    private SchoolClass $freeSeminar;

    private FeeCalculationService $service;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-12-05 10:00:00', 'UTC'));

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->institution = Institution::create([
            'name' => 'Apex Science Institute',
            'slug' => 'apex-science',
            'code' => 'ASI',
            'type' => 'institute',
            'timezone' => 'Asia/Colombo',
            'is_active' => true,
        ]);
        app(InstitutionContext::class)->set($this->institution);

        $this->admin = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Finance Admin',
            'email' => 'admin@apex.edu',
            'status' => 'active',
        ]);
        $this->admin->assignRole(RoleName::Admin->value);

        $this->cashier = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Cashier User',
            'email' => 'cashier@apex.edu',
            'status' => 'active',
        ]);
        $this->cashier->assignRole(RoleName::Cashier->value);

        $this->teacher = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Lecturer Newton',
            'email' => 'newton@apex.edu',
            'status' => 'active',
        ]);
        $this->teacher->assignRole(RoleName::Teacher->value);

        $this->student = Student::create([
            'institution_id' => $this->institution->id,
            'student_code' => 'ASI-26-00001',
            'first_name' => 'Ada',
            'last_name' => 'Lovelace',
            'dob' => '2006-12-10',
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

        $this->mathClass = SchoolClass::create([
            'institution_id' => $this->institution->id,
            'teacher_id' => $this->teacher->id,
            'title' => 'Pure Mathematics',
            'subject' => 'Mathematics',
            'fee_amount' => 3000.00,
            'status' => 'active',
        ]);

        $this->freeSeminar = SchoolClass::create([
            'institution_id' => $this->institution->id,
            'teacher_id' => $this->teacher->id,
            'title' => 'Career Orientation Seminar',
            'subject' => 'Guidance',
            'fee_amount' => 0.00,
            'status' => 'active',
        ]);

        $this->service = app(FeeCalculationService::class);
    }

    public function test_calculates_standard_class_fee_and_free_class_without_discounts(): void
    {
        $paid = $this->service->calculateClassFee($this->student, $this->physicsClass, '2026-12');

        $this->assertSame(4000.0, $paid['base_fee']);
        $this->assertSame(0.0, $paid['discount_total']);
        $this->assertSame(4000.0, $paid['net_amount']);
        $this->assertSame('2026-12-01', $paid['month_key']);
        $this->assertSame('December 2026', $paid['month_label']);
        $this->assertFalse($paid['is_free_class']);
        $this->assertFalse($paid['is_exempt']);
        $this->assertFalse($paid['has_half_fee']);
        $this->assertSame(PaymentStatus::Unpaid, $paid['effective_status']);

        $free = $this->service->calculateClassFee($this->student, $this->freeSeminar, '2026-12');

        $this->assertSame(0.0, $free['base_fee']);
        $this->assertSame(0.0, $free['net_amount']);
        $this->assertTrue($free['is_free_class']);
        $this->assertTrue($free['is_exempt']);
        $this->assertSame(PaymentStatus::FreeCard, $free['effective_status']);
    }

    public function test_full_and_half_free_cards_calculate_waiver_with_full_taking_priority(): void
    {
        FreeCard::create([
            'institution_id' => $this->institution->id,
            'student_id' => $this->student->id,
            'class_id' => $this->physicsClass->id,
            'type' => FreeCardType::Half,
            'reason' => 'Single-parent financial support',
            'granted_by' => $this->admin->id,
            'starts_on' => '2026-12-01',
            'expires_on' => '2027-03-31',
            'status' => FreeCardStatus::Active,
        ]);

        $halfResult = $this->service->calculateClassFee($this->student, $this->physicsClass, '2026-12');
        $this->assertSame(4000.0, $halfResult['base_fee']);
        $this->assertSame(2000.0, $halfResult['free_card_discount']);
        $this->assertSame(2000.0, $halfResult['net_amount']);
        $this->assertTrue($halfResult['is_free_card']);
        $this->assertTrue($halfResult['has_half_fee']);
        $this->assertFalse($halfResult['is_exempt']);

        // Global full free card should override half card across all classes
        FreeCard::create([
            'institution_id' => $this->institution->id,
            'student_id' => $this->student->id,
            'class_id' => null,
            'type' => FreeCardType::Full,
            'reason' => 'National Olympiad Scholarship',
            'granted_by' => $this->admin->id,
            'starts_on' => '2026-12-01',
            'status' => FreeCardStatus::Active,
        ]);

        $fullResult = $this->service->calculateClassFee($this->student, $this->physicsClass, '2026-12');
        $this->assertSame(4000.0, $fullResult['free_card_discount']);
        $this->assertSame(0.0, $fullResult['net_amount']);
        $this->assertTrue($fullResult['is_free_card']);
        $this->assertTrue($fullResult['is_exempt']);
        $this->assertSame(PaymentStatus::FreeCard, $fullResult['effective_status']);
    }

    public function test_applies_percent_fixed_and_half_fee_discounts_and_clamps_to_zero(): void
    {
        // Global sibling 10% discount (applies to Physics = 400.00, Math = 300.00)
        Discount::create([
            'institution_id' => $this->institution->id,
            'student_id' => $this->student->id,
            'class_id' => null,
            'type' => DiscountType::Percent,
            'category' => DiscountCategory::Sibling,
            'value' => 10.00,
            'reason' => 'Younger sibling enrolled',
            'granted_by' => $this->admin->id,
            'starts_on' => '2026-11-01',
            'is_active' => true,
        ]);

        // Class-specific fixed 500 discount on Physics
        Discount::create([
            'institution_id' => $this->institution->id,
            'student_id' => $this->student->id,
            'class_id' => $this->physicsClass->id,
            'type' => DiscountType::Fixed,
            'category' => DiscountCategory::Merit,
            'value' => 500.00,
            'reason' => 'Top quiz scorer',
            'granted_by' => $this->admin->id,
            'starts_on' => '2026-12-01',
            'ends_on' => '2026-12-31',
            'is_active' => true,
        ]);

        $december = $this->service->calculateClassFee($this->student, $this->physicsClass, '2026-12');
        $this->assertSame(900.0, $december['discounts_amount']); // 400 + 500
        $this->assertSame(3100.0, $december['net_amount']);
        $this->assertCount(2, $december['discounts']);

        // Next month (Jan 2027): Merit fixed discount expired on 2026-12-31, only 10% sibling remains
        $january = $this->service->calculateClassFee($this->student, $this->physicsClass, '2027-01');
        $this->assertSame(400.0, $january['discounts_amount']);
        $this->assertSame(3600.0, $january['net_amount']);

        // Add Half Free Card + excessive fixed discount -> net clamps cleanly to 0.00
        FreeCard::create([
            'institution_id' => $this->institution->id,
            'student_id' => $this->student->id,
            'class_id' => $this->mathClass->id,
            'type' => FreeCardType::Half,
            'reason' => 'Half concession',
            'granted_by' => $this->admin->id,
            'starts_on' => '2026-12-01',
            'status' => FreeCardStatus::Active,
        ]);

        Discount::create([
            'institution_id' => $this->institution->id,
            'student_id' => $this->student->id,
            'class_id' => $this->mathClass->id,
            'type' => DiscountType::Fixed,
            'category' => DiscountCategory::FinancialAid,
            'value' => 5000.00,
            'reason' => 'Special hardship grant',
            'granted_by' => $this->admin->id,
            'starts_on' => '2026-12-01',
            'is_active' => true,
        ]);

        $clamped = $this->service->calculateClassFee($this->student, $this->mathClass, '2026-12');
        $this->assertSame(3000.0, $clamped['base_fee']);
        $this->assertSame(1500.0, $clamped['free_card_discount']);
        $this->assertSame(1500.0, $clamped['discounts_amount']); // 300 + capped 1200 fixed
        $this->assertSame(3000.0, $clamped['discount_total']);
        $this->assertSame(0.0, $clamped['net_amount']);
        $this->assertTrue($clamped['has_half_fee']);
        $this->assertTrue($clamped['is_exempt']);
    }

    public function test_half_fee_discount_category_marks_has_half_fee_without_free_card(): void
    {
        Discount::create([
            'institution_id' => $this->institution->id,
            'student_id' => $this->student->id,
            'class_id' => $this->mathClass->id,
            'type' => DiscountType::Percent,
            'category' => DiscountCategory::HalfFee,
            'value' => 50.00,
            'reason' => 'Half-fee concession via finance table',
            'granted_by' => $this->admin->id,
            'starts_on' => '2026-12-01',
            'is_active' => true,
        ]);

        $result = $this->service->calculateClassFee($this->student, $this->mathClass, '2026-12-18');
        $this->assertSame(1500.0, $result['discounts_amount']);
        $this->assertSame(1500.0, $result['net_amount']);
        $this->assertTrue($result['has_half_fee']);
        $this->assertFalse($result['is_free_card']);
    }

    public function test_month_normalization_and_configurable_grace_period_boundaries(): void
    {
        $fromYm = $this->service->normalizeMonth('2026-12', 'Asia/Colombo');
        $fromYmd = $this->service->normalizeMonth('2026-12-28', 'Asia/Colombo');
        $fromCarbon = $this->service->normalizeMonth(Carbon::parse('2026-12-15 18:00:00', 'UTC'), 'Asia/Colombo');

        $this->assertSame('2026-12-01', $fromYm->toDateString());
        $this->assertTrue($fromYm->equalTo($fromYmd));
        $this->assertTrue($fromYm->equalTo($fromCarbon));

        // Default grace days = 7 -> Dec 1..Dec 7 inclusive in Asia/Colombo
        $insideGrace = Carbon::parse('2026-12-07 23:59:00', 'Asia/Colombo');
        $outsideGrace = Carbon::parse('2026-12-08 00:01:00', 'Asia/Colombo');

        $this->assertTrue($this->service->isWithinGracePeriod('2026-12', $insideGrace, $this->institution->id));
        $this->assertFalse($this->service->isWithinGracePeriod('2026-12', $outsideGrace, $this->institution->id));

        // Override institution grace_days = 12
        Setting::create([
            'institution_id' => $this->institution->id,
            'key' => 'fees.grace_days',
            'value' => '12',
            'type' => 'integer',
        ]);

        $this->assertSame(12, $this->service->getGraceDays($this->institution->id));
        $this->assertTrue($this->service->isWithinGracePeriod('2026-12', Carbon::parse('2026-12-12 22:00:00', 'Asia/Colombo'), $this->institution->id));
        $this->assertFalse($this->service->isWithinGracePeriod('2026-12', Carbon::parse('2026-12-13 01:00:00', 'Asia/Colombo'), $this->institution->id));

        // Setting grace_days = 0 disables grace window completely
        Setting::where('institution_id', $this->institution->id)->where('key', 'fees.grace_days')->update(['value' => '0']);
        $this->assertFalse($this->service->isWithinGracePeriod('2026-12', Carbon::parse('2026-12-01 08:00:00', 'Asia/Colombo'), $this->institution->id));

        $this->expectException(InvalidArgumentException::class);
        $this->service->normalizeMonth('2026-13');
    }

    public function test_billing_months_respect_academic_year_bounds(): void
    {
        $year = AcademicYear::create([
            'institution_id' => $this->institution->id,
            'name' => 'AY 2026-2027',
            'starts_on' => '2026-11-01',
            'ends_on' => '2027-01-31',
            'is_current' => true,
            'status' => 'active',
        ]);

        $this->physicsClass->update(['academic_year_id' => $year->id]);

        $months = $this->service->getBillingMonths($this->physicsClass->fresh(), 3, 4, Carbon::parse('2026-12-05', 'Asia/Colombo'));

        $keys = $months->pluck('month_key')->all();
        $this->assertSame(['2026-11-01', '2026-12-01', '2027-01-01'], $keys);
        $this->assertTrue($months->firstWhere('month_key', '2026-12-01')['is_current_month']);
    }

    public function test_student_monthly_summary_aggregates_only_active_enrollments(): void
    {
        $this->physicsClass->students()->attach($this->student->id, [
            'institution_id' => $this->institution->id,
            'status' => EnrollmentStatus::Active->value,
            'enrolled_at' => now()->subDays(10),
        ]);
        $this->mathClass->students()->attach($this->student->id, [
            'institution_id' => $this->institution->id,
            'status' => EnrollmentStatus::Active->value,
            'enrolled_at' => now()->subDays(10),
        ]);
        $this->freeSeminar->students()->attach($this->student->id, [
            'institution_id' => $this->institution->id,
            'status' => EnrollmentStatus::Dropped->value,
            'enrolled_at' => now()->subDays(20),
        ]);

        Discount::create([
            'institution_id' => $this->institution->id,
            'student_id' => $this->student->id,
            'class_id' => $this->mathClass->id,
            'type' => DiscountType::Percent,
            'category' => DiscountCategory::HalfFee,
            'value' => 50.00,
            'reason' => 'Half-fee grant',
            'granted_by' => $this->admin->id,
            'starts_on' => '2026-12-01',
            'is_active' => true,
        ]);

        $summary = $this->service->calculateStudentMonthlyFees($this->student, '2026-12');

        $this->assertSame(7000.0, $summary['base_total']);
        $this->assertSame(1500.0, $summary['discount_total']);
        $this->assertSame(5500.0, $summary['net_total']);
        $this->assertSame(2, $summary['payable_count']);
        $this->assertSame(0, $summary['exempt_count']);
        $this->assertCount(2, $summary['items']); // Dropped class excluded
    }

    public function test_enforces_cross_institution_rejection_and_discount_policy(): void
    {
        $otherInstitution = Institution::create([
            'name' => 'Other Academy',
            'slug' => 'other-academy',
            'code' => 'OTH',
            'type' => 'institute',
            'timezone' => 'UTC',
            'is_active' => true,
        ]);

        $otherClass = SchoolClass::create([
            'institution_id' => $otherInstitution->id,
            'title' => 'Foreign Physics',
            'fee_amount' => 2500.00,
            'status' => 'active',
        ]);

        $discount = Discount::create([
            'institution_id' => $this->institution->id,
            'student_id' => $this->student->id,
            'class_id' => $this->physicsClass->id,
            'type' => DiscountType::Fixed,
            'category' => DiscountCategory::Custom,
            'value' => 250.00,
            'reason' => 'Policy check',
            'granted_by' => $this->admin->id,
            'starts_on' => '2026-12-01',
            'is_active' => true,
        ]);

        $parentUser = User::factory()->create([
            'institution_id' => $this->institution->id,
            'status' => 'active',
        ]);
        $parentUser->assignRole(RoleName::Parent->value);
        $guardian = Guardian::create([
            'institution_id' => $this->institution->id,
            'user_id' => $parentUser->id,
            'relationship' => 'Mother',
        ]);
        $this->student->guardians()->attach($guardian->id, [
            'institution_id' => $this->institution->id,
            'relationship' => 'Mother',
            'is_primary' => true,
        ]);

        $outsiderAdmin = User::factory()->create([
            'institution_id' => $otherInstitution->id,
            'status' => 'active',
        ]);
        $outsiderAdmin->assignRole(RoleName::Admin->value);

        $this->assertTrue($this->admin->can('create', Discount::class));
        $this->assertTrue($this->cashier->can('view', $discount));
        $this->assertTrue($this->teacher->can('view', $discount));
        $this->assertTrue($parentUser->can('view', $discount));
        $this->assertFalse($parentUser->can('create', Discount::class));
        $this->assertFalse($outsiderAdmin->can('view', $discount));

        $this->expectException(InvalidArgumentException::class);
        $this->service->calculateClassFee($this->student, $otherClass, '2026-12');
    }
}
