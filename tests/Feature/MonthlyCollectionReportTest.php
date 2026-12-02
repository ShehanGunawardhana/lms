<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\DiscountCategory;
use App\Enums\DiscountType;
use App\Enums\EnrollmentStatus;
use App\Enums\FreeCardStatus;
use App\Enums\FreeCardType;
use App\Enums\RoleName;
use App\Enums\StudentKind;
use App\Enums\StudentStatus;
use App\Livewire\Finance\MonthlyCollectionReport;
use App\Models\Discount;
use App\Models\FreeCard;
use App\Models\Institution;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use App\Services\InstitutionContext;
use App\Services\MonthlyCollectionReportService;
use App\Services\PaymentSlipService;
use App\Services\PaymentVerificationService;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class MonthlyCollectionReportTest extends TestCase
{
    use RefreshDatabase;

    private Institution $institution;

    private User $admin;

    private User $cashier;

    private User $teacher;

    private User $studentUserPaid;

    private User $studentUserUnpaid;

    private Student $studentPaid;

    private Student $studentUnpaid;

    private Student $studentFreeCard;

    private SchoolClass $physicsClass;

    private SchoolClass $mathClass;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('private');
        Carbon::setTestNow(Carbon::parse('2026-12-02 14:00:00', 'UTC'));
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

        $this->studentUserPaid = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Ada Paid',
            'email' => 'ada@apex.edu',
            'status' => 'active',
        ]);
        $this->studentUserPaid->assignRole(RoleName::Student->value);

        $this->studentUserUnpaid = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Alan Unpaid',
            'email' => 'alan@apex.edu',
            'status' => 'active',
        ]);
        $this->studentUserUnpaid->assignRole(RoleName::Student->value);

        $this->studentPaid = Student::create([
            'institution_id' => $this->institution->id,
            'user_id' => $this->studentUserPaid->id,
            'student_code' => 'ASI-26-00001',
            'first_name' => 'Ada',
            'last_name' => 'Lovelace',
            'dob' => '2006-12-10',
            'status' => StudentStatus::Active,
            'kind' => StudentKind::Institute,
        ]);

        $this->studentUnpaid = Student::create([
            'institution_id' => $this->institution->id,
            'user_id' => $this->studentUserUnpaid->id,
            'student_code' => 'ASI-26-00002',
            'first_name' => 'Alan',
            'last_name' => 'Turing',
            'dob' => '2006-06-23',
            'status' => StudentStatus::Active,
            'kind' => StudentKind::Institute,
        ]);

        $this->studentFreeCard = Student::create([
            'institution_id' => $this->institution->id,
            'student_code' => 'ASI-26-00003',
            'first_name' => 'Emmy',
            'last_name' => 'Noether',
            'dob' => '2006-03-23',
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
            'title' => 'Number Theory',
            'subject' => 'Mathematics',
            'fee_amount' => 3000.00,
            'status' => 'active',
        ]);

        foreach ([$this->studentPaid, $this->studentUnpaid, $this->studentFreeCard] as $st) {
            $this->physicsClass->students()->attach($st->id, [
                'institution_id' => $this->institution->id,
                'status' => EnrollmentStatus::Active->value,
                'enrolled_at' => now()->subDays(10),
            ]);
        }

        $this->mathClass->students()->attach($this->studentUnpaid->id, [
            'institution_id' => $this->institution->id,
            'status' => EnrollmentStatus::Active->value,
            'enrolled_at' => now()->subDays(10),
        ]);

        // Emmy holds Full FreeCard on Physics (4,000 waived -> exempt)
        FreeCard::create([
            'institution_id' => $this->institution->id,
            'student_id' => $this->studentFreeCard->id,
            'class_id' => null,
            'type' => FreeCardType::Full,
            'reason' => 'Merit Scholarship',
            'granted_by' => $this->admin->id,
            'starts_on' => '2026-12-01',
            'status' => FreeCardStatus::Active,
        ]);

        // Alan holds 50% Half-Fee discount on Physics -> 2,000 due
        Discount::create([
            'institution_id' => $this->institution->id,
            'student_id' => $this->studentUnpaid->id,
            'class_id' => $this->physicsClass->id,
            'type' => DiscountType::Percent,
            'category' => DiscountCategory::HalfFee,
            'value' => 50.00,
            'reason' => 'Half-fee concession',
            'granted_by' => $this->admin->id,
            'starts_on' => '2026-12-01',
            'is_active' => true,
        ]);

        Notification::fake();
        $slipService = app(PaymentSlipService::class);
        $verificationService = app(PaymentVerificationService::class);

        // Ada Paid Physics (4,000.00)
        $adaPhys = $slipService->submitSlip(
            student: $this->studentPaid,
            schoolClass: $this->physicsClass,
            month: '2026-12',
            file: UploadedFile::fake()->createWithContent('ada-phys.pdf', "%PDF-1.4\nAda Phys\n%%EOF"),
            referenceNo: 'PAID-001',
            actor: $this->studentUserPaid,
        );
        $verificationService->approve($adaPhys, $this->cashier);

        // Alan Pending Math (3,000.00)
        $slipService->submitSlip(
            student: $this->studentUnpaid,
            schoolClass: $this->mathClass,
            month: '2026-12',
            file: UploadedFile::fake()->createWithContent('alan-math.pdf', "%PDF-1.4\nAlan Math\n%%EOF"),
            referenceNo: 'PEND-001',
            actor: $this->studentUserUnpaid,
        );
    }

    public function test_route_authorization_allows_cashier_and_admin_and_blocks_others(): void
    {
        $this->actingAs($this->cashier)
            ->get(route('finance.reports'))
            ->assertOk()
            ->assertSee('Monthly Fee Collection &amp; Unpaid Report', false)
            ->assertSee('Applied Physics');

        $this->actingAs($this->admin)
            ->get(route('finance.reports'))
            ->assertOk();

        $this->actingAs($this->studentUserPaid)
            ->get(route('finance.reports'))
            ->assertForbidden();

        $this->actingAs($this->teacher)
            ->get(route('finance.reports'))
            ->assertForbidden();
    }

    public function test_monthly_collection_report_calculates_exact_financials_and_class_breakdowns(): void
    {
        $service = app(MonthlyCollectionReportService::class);
        $overview = $service->getMonthlyOverview($this->institution->id, '2026-12');

        $summary = $overview['summary'];
        $this->assertSame(9000.0, $summary['expected_net_total']); // 4000 Paid + 2000 Unpaid + 3000 Pending
        $this->assertSame(4000.0, $summary['collected_total']);
        $this->assertSame(3000.0, $summary['pending_total']);
        $this->assertSame(2000.0, $summary['outstanding_total']);
        $this->assertSame(6000.0, $summary['discount_total']); // 4000 Emmy Full FreeCard + 2000 Alan Half Fee
        $this->assertSame(44.4, $summary['collection_rate']);
        $this->assertSame(1, $summary['paid_count']);
        $this->assertSame(1, $summary['pending_count']);
        $this->assertSame(1, $summary['unpaid_count']);
        $this->assertSame(1, $summary['exempt_count']);

        $physics = $overview['classes']->firstWhere('class_id', $this->physicsClass->id);
        $this->assertNotNull($physics);
        $this->assertSame(4000.0, $physics['collected_total']);
        $this->assertSame(2000.0, $physics['outstanding_total']);
        $this->assertSame(66.7, $physics['collection_rate']);

        $math = $overview['classes']->firstWhere('class_id', $this->mathClass->id);
        $this->assertNotNull($math);
        $this->assertSame(3000.0, $math['pending_total']);
        $this->assertSame(0.0, $math['collected_total']);
    }

    public function test_livewire_tabs_filtering_and_drilldown_and_exports_work(): void
    {
        $component = Livewire::actingAs($this->cashier)
            ->test(MonthlyCollectionReport::class)
            ->assertSee('4,000.00')
            ->call('inspectClassCollections', $this->physicsClass->id)
            ->assertSet('reportMode', 'collections')
            ->assertSee('RCP-APE-2026-00001')
            ->assertSee('PAID-001')
            ->call('resetFilters')
            ->call('setReportMode', 'unpaid')
            ->assertSee('Alan Turing')
            ->assertSee('2,000.00');

        // Filtered exports across modes: CSV, XLSX, PDF (§13)
        $component->call('setReportMode', 'class_summary');
        $component->call('exportCsv')->assertFileDownloaded();
        $component->call('exportXlsx')->assertFileDownloaded();
        $component->call('exportPdf')->assertFileDownloaded();

        $component->call('setReportMode', 'collections');
        $component->call('exportCsv')->assertFileDownloaded();
        $component->call('exportXlsx')->assertFileDownloaded();
        $component->call('exportPdf')->assertFileDownloaded();

        $component->call('setReportMode', 'unpaid');
        $component->call('exportPdf')->assertFileDownloaded();
    }

    public function test_monthly_collection_report_enforces_strict_multi_tenancy_isolation(): void
    {
        $otherInstitution = Institution::create([
            'name' => 'Nova College',
            'slug' => 'nova-college',
            'type' => 'institute',
            'timezone' => 'UTC',
            'is_active' => true,
        ]);

        $otherCashier = User::factory()->create([
            'institution_id' => $otherInstitution->id,
            'status' => 'active',
        ]);
        $otherCashier->assignRole(RoleName::Cashier->value);

        Livewire::actingAs($otherCashier)
            ->test(MonthlyCollectionReport::class)
            ->assertDontSee('Applied Physics')
            ->assertDontSee('Number Theory')
            ->call('setReportMode', 'collections')
            ->assertDontSee('RCP-APE-2026-00001')
            ->call('setReportMode', 'unpaid')
            ->assertDontSee('Alan Turing');
    }
}
