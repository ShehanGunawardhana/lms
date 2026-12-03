<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ClassKind;
use App\Enums\EnrollmentStatus;
use App\Enums\MaterialKind;
use App\Enums\MaterialVisibility;
use App\Enums\PaymentStatus;
use App\Enums\RoleName;
use App\Enums\StudentKind;
use App\Enums\StudentStatus;
use App\Livewire\Admin\DailyPrintReport;
use App\Models\Enrollment;
use App\Models\Institution;
use App\Models\LearningMaterial;
use App\Models\Payment;
use App\Models\PrintRecord;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use App\Services\DailyPrintReportService;
use App\Services\InstitutionContext;
use App\Services\LearningMaterialService;
use App\Services\PrintService;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DailyPrintReportAndAuditTest extends TestCase
{
    use RefreshDatabase;

    private Institution $institution;

    private Institution $otherInstitution;

    private User $superAdmin;

    private User $admin;

    private User $otherAdmin;

    private User $printingStaff;

    private User $secondOperator;

    private User $teacher;

    private User $cashier;

    private User $studentUser;

    private Student $studentAda;

    private Student $studentAlan;

    private SchoolClass $physicsClass;

    private SchoolClass $chemistryClass;

    private LearningMaterial $physicsMaterial;

    private LearningMaterial $chemistryMaterial;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-12-03 10:00:00', 'UTC'));
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->institution = Institution::create([
            'name' => 'Apex Science Institute',
            'slug' => 'apex-science',
            'type' => 'institute',
            'timezone' => 'Asia/Colombo',
            'is_active' => true,
        ]);
        app(InstitutionContext::class)->set($this->institution);

        $this->otherInstitution = Institution::create([
            'name' => 'Horizon Academy',
            'slug' => 'horizon-academy',
            'type' => 'institute',
            'timezone' => 'UTC',
            'is_active' => true,
        ]);

        $this->superAdmin = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Super Director',
            'email' => 'super@apex.edu',
            'status' => 'active',
            'two_factor_secret' => 'secret123',
            'two_factor_confirmed_at' => now(),
        ]);
        $this->superAdmin->assignRole(RoleName::SuperAdmin->value);

        $this->admin = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Academic Admin',
            'email' => 'admin@apex.edu',
            'status' => 'active',
            'two_factor_secret' => 'secret123',
            'two_factor_confirmed_at' => now(),
        ]);
        $this->admin->assignRole(RoleName::Admin->value);

        $this->otherAdmin = User::factory()->create([
            'institution_id' => $this->otherInstitution->id,
            'name' => 'Horizon Admin',
            'email' => 'admin@horizon.edu',
            'status' => 'active',
            'two_factor_secret' => 'secret123',
            'two_factor_confirmed_at' => now(),
        ]);
        $this->otherAdmin->assignRole(RoleName::Admin->value);

        $this->printingStaff = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Kasun Printer',
            'email' => 'kasun@apex.edu',
            'status' => 'active',
        ]);
        $this->printingStaff->assignRole(RoleName::PrintingStaff->value);

        $this->secondOperator = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Nimali Operator',
            'email' => 'nimali@apex.edu',
            'status' => 'active',
        ]);
        $this->secondOperator->assignRole(RoleName::PrintingStaff->value);

        $this->teacher = User::factory()->create([
            'institution_id' => $this->institution->id,
            'email' => 'teacher@apex.edu',
            'status' => 'active',
        ]);
        $this->teacher->assignRole(RoleName::Teacher->value);

        $this->cashier = User::factory()->create([
            'institution_id' => $this->institution->id,
            'email' => 'cashier@apex.edu',
            'status' => 'active',
            'two_factor_secret' => 'secret123',
            'two_factor_confirmed_at' => now(),
        ]);
        $this->cashier->assignRole(RoleName::Cashier->value);

        $this->studentUser = User::factory()->create([
            'institution_id' => $this->institution->id,
            'email' => 'ada@apex.edu',
            'status' => 'active',
        ]);
        $this->studentUser->assignRole(RoleName::Student->value);

        $this->studentAda = Student::create([
            'institution_id' => $this->institution->id,
            'user_id' => $this->studentUser->id,
            'student_code' => 'ASI-26-00101',
            'first_name' => 'Ada',
            'last_name' => 'Lovelace',
            'dob' => '2007-04-12',
            'status' => StudentStatus::Active,
            'kind' => StudentKind::Institute,
        ]);

        $this->studentAlan = Student::create([
            'institution_id' => $this->institution->id,
            'student_code' => 'ASI-26-00102',
            'first_name' => 'Alan',
            'last_name' => 'Turing',
            'dob' => '2007-06-23',
            'status' => StudentStatus::Active,
            'kind' => StudentKind::Institute,
        ]);

        $this->physicsClass = SchoolClass::create([
            'institution_id' => $this->institution->id,
            'teacher_id' => $this->teacher->id,
            'title' => 'AL Physics 2026',
            'subject' => 'Physics',
            'kind' => ClassKind::InstituteClass,
            'fee_amount' => 4000.00,
            'status' => 'active',
        ]);

        $this->chemistryClass = SchoolClass::create([
            'institution_id' => $this->institution->id,
            'teacher_id' => $this->teacher->id,
            'title' => 'AL Chemistry 2026',
            'subject' => 'Chemistry',
            'kind' => ClassKind::InstituteClass,
            'fee_amount' => 4500.00,
            'status' => 'active',
        ]);

        foreach ([$this->studentAda, $this->studentAlan] as $student) {
            foreach ([$this->physicsClass, $this->chemistryClass] as $class) {
                Enrollment::create([
                    'institution_id' => $this->institution->id,
                    'student_id' => $student->id,
                    'class_id' => $class->id,
                    'status' => EnrollmentStatus::Active->value,
                    'source' => 'manual',
                    'enrolled_at' => '2026-10-01 00:00:00',
                ]);

                Payment::create([
                    'institution_id' => $this->institution->id,
                    'student_id' => $student->id,
                    'class_id' => $class->id,
                    'month' => '2026-12-01',
                    'base_amount' => $class->fee_amount,
                    'discount_amount' => 0.00,
                    'amount' => $class->fee_amount,
                    'status' => PaymentStatus::Paid,
                    'submitted_by' => $this->cashier->id,
                    'submitted_at' => '2026-12-01 09:00:00',
                    'reviewed_by' => $this->admin->id,
                    'reviewed_at' => '2026-12-01 09:05:00',
                ]);
            }
        }

        /** @var LearningMaterialService $materialService */
        $materialService = app(LearningMaterialService::class);
        $this->physicsMaterial = $materialService->create(
            $this->admin,
            $this->physicsClass,
            [
                'title' => 'Thermodynamics Tute Pack 01',
                'kind' => MaterialKind::Note->value,
                'content' => 'Thermodynamics printed notes pack',
                'month' => '2026-12-01',
                'visibility' => MaterialVisibility::PaidOnly->value,
                'is_printable' => true,
            ],
        );

        $this->chemistryMaterial = $materialService->create(
            $this->admin,
            $this->chemistryClass,
            [
                'title' => 'Organic Synthesis Lab Notes',
                'kind' => MaterialKind::Note->value,
                'content' => 'Organic synthesis printed handout',
                'month' => '2026-12-01',
                'visibility' => MaterialVisibility::PaidOnly->value,
                'is_printable' => true,
            ],
        );
    }

    public function test_route_rbac_enforces_printing_staff_and_admins_only(): void
    {
        $this->actingAs($this->admin)->get(route('admin.printing.reports'))
            ->assertOk()
            ->assertSee('Daily Print Report');

        $this->actingAs($this->superAdmin)->get(route('admin.printing.reports'))->assertOk();
        $this->actingAs($this->printingStaff)->get(route('admin.printing.reports'))->assertOk();

        $this->actingAs($this->teacher)->get(route('admin.printing.reports'))->assertForbidden();
        $this->actingAs($this->cashier)->get(route('admin.printing.reports'))->assertForbidden();
        $this->actingAs($this->studentUser)->get(route('admin.printing.reports'))->assertForbidden();
    }

    public function test_daily_overview_computes_accurate_kpis_breakdowns_and_timezone_boundaries(): void
    {
        /** @var PrintService $printService */
        $printService = app(PrintService::class);

        // Today in Asia/Colombo (2026-12-03): 2026-12-02 20:00 UTC is 2026-12-03 01:30 +05:30
        Carbon::setTestNow(Carbon::parse('2026-12-02 20:00:00', 'UTC'));
        $adaPhysicsInitial = $printService->markPrinted($this->studentAda, $this->physicsMaterial, $this->printingStaff);

        // Request & approve reprint for Ada's Physics tute, then print reprint at 2026-12-03 10:00 UTC (15:30 +05:30)
        Carbon::setTestNow(Carbon::parse('2026-12-03 10:00:00', 'UTC'));
        $reprintReq = $printService->requestReprint($adaPhysicsInitial, $this->printingStaff, 'Pages smeared in tray');
        $printService->approveReprint($reprintReq, $this->admin, 'Verified damaged copy');
        $printService->markPrinted($this->studentAda, $this->physicsMaterial, $this->secondOperator);

        // Initial print for Alan on Chemistry material at 2026-12-03 11:00 UTC (16:30 +05:30)
        Carbon::setTestNow(Carbon::parse('2026-12-03 11:00:00', 'UTC'));
        $printService->markPrinted($this->studentAlan, $this->chemistryMaterial, $this->secondOperator);

        // Yesterday print in Asia/Colombo: 2026-12-02 10:00 UTC = 2026-12-02 15:30 +05:30 (excluded from 2026-12-03 single-day query)
        Carbon::setTestNow(Carbon::parse('2026-12-02 10:00:00', 'UTC'));
        $printService->markPrinted($this->studentAlan, $this->physicsMaterial, $this->printingStaff);

        Carbon::setTestNow(Carbon::parse('2026-12-03 12:00:00', 'UTC'));

        /** @var DailyPrintReportService $reportService */
        $reportService = app(DailyPrintReportService::class);
        $todayOverview = $reportService->getDailyOverview(
            institutionId: $this->institution->id,
            dateFrom: '2026-12-03',
            dateTo: '2026-12-03',
        );

        $this->assertSame([
            'total_transactions' => 3,
            'total_copies' => 3,
            'initial_copies' => 2,
            'reprint_copies' => 1,
            'unique_students' => 2,
            'unique_materials' => 2,
        ], $todayOverview['summary']);

        $physicsRow = $todayOverview['by_material']->firstWhere('material_id', $this->physicsMaterial->id);
        $this->assertNotNull($physicsRow);
        $this->assertSame(2, $physicsRow['total_copies']);
        $this->assertSame(1, $physicsRow['reprint_copies']);
        $this->assertSame(1, $physicsRow['unique_students']);

        $kasunRow = $todayOverview['by_staff']->firstWhere('operator_id', $this->printingStaff->id);
        $nimaliRow = $todayOverview['by_staff']->firstWhere('operator_id', $this->secondOperator->id);
        $this->assertNotNull($kasunRow);
        $this->assertSame(1, $kasunRow['total_copies']);
        $this->assertSame(0, $kasunRow['reprint_copies']);
        $this->assertNotNull($nimaliRow);
        $this->assertSame(2, $nimaliRow['total_copies']);
        $this->assertSame(1, $nimaliRow['reprint_copies']);

        // Expanding date range to include 2026-12-02 captures Alan's Physics print too
        $rangeOverview = $reportService->getDailyOverview(
            institutionId: $this->institution->id,
            dateFrom: '2026-12-02',
            dateTo: '2026-12-03',
        );
        $this->assertSame(4, $rangeOverview['summary']['total_copies']);
        $this->assertSame(3, $rangeOverview['summary']['initial_copies']);
        $this->assertSame(1, $rangeOverview['summary']['reprint_copies']);
    }

    public function test_livewire_tabs_filters_audit_trail_and_exports_work_end_to_end(): void
    {
        /** @var PrintService $printService */
        $printService = app(PrintService::class);

        $adaInitial = $printService->markPrinted($this->studentAda, $this->physicsMaterial, $this->printingStaff);
        $approvedReq = $printService->requestReprint($adaInitial, $this->printingStaff, 'Coffee spilled on cover');
        $printService->approveReprint($approvedReq, $this->admin, 'Confirmed replacement');
        $printService->markPrinted($this->studentAda, $this->physicsMaterial, $this->secondOperator);

        $alanInitial = $printService->markPrinted($this->studentAlan, $this->chemistryMaterial, $this->printingStaff);
        $rejectedReq = $printService->requestReprint($alanInitial, $this->printingStaff, 'Lost copy in bus');
        $printService->rejectReprint($rejectedReq, $this->admin, 'Limit exceeded without fee approval');

        $component = Livewire::actingAs($this->admin)
            ->test(DailyPrintReport::class)
            ->assertSee('Thermodynamics Tute Pack 01')
            ->assertSee('Organic Synthesis Lab Notes')
            ->assertSee('Ada Lovelace')
            ->assertSee('Alan Turing')
            ->set('printType', 'reprint')
            ->assertSee('Reprint')
            ->assertDontSee('Alan Turing')
            ->set('printType', 'all')
            ->set('classId', $this->chemistryClass->id)
            ->assertSee('Alan Turing')
            ->assertDontSee('Ada Lovelace')
            ->call('resetFilters')
            ->set('operatorId', $this->secondOperator->id)
            ->assertSee('Ada Lovelace')
            ->assertDontSee('Alan Turing')
            ->call('resetFilters')
            ->call('setReportMode', 'by_material')
            ->assertSee('Handout Consumption by Material')
            ->assertSee('Thermodynamics Tute Pack 01')
            ->assertSee('Kasun Printer')
            ->assertSee('Nimali Operator')
            ->call('setReportMode', 'audit_trail')
            ->assertSee('printing.marked')
            ->assertSee('printing.reprint_requested')
            ->assertSee('printing.reprint_approved')
            ->assertSee('printing.reprint_rejected')
            ->assertSee('printing.reprint_used')
            ->set('auditEvent', 'printing.reprint_rejected')
            ->assertSee('Limit exceeded without fee approval')
            ->assertDontSee('Confirmed replacement')
            ->set('auditEvent', 'all');

        // Exports work across all 3 report modes
        foreach (['records', 'by_material', 'audit_trail'] as $mode) {
            $component->call('setReportMode', $mode);
            $component->call('exportCsv')->assertFileDownloaded();
            $component->call('exportXlsx')->assertFileDownloaded();
            $component->call('exportPdf')->assertFileDownloaded();
        }

        // Verify raw CSV & PDF stream output directly
        /** @var DailyPrintReportService $reportService */
        $reportService = app(DailyPrintReportService::class);
        $csvResponse = $reportService->exportCsv('records', $this->institution->id, '2026-12-03', '2026-12-03');
        ob_start();
        $csvResponse->sendContent();
        $csvContent = (string) ob_get_clean();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csvContent);
        $this->assertStringContainsString('Thermodynamics Tute Pack 01', $csvContent);
        $this->assertStringContainsString('ASI-26-00101', $csvContent);

        $pdfResponse = $reportService->exportPdf('audit_trail', $this->institution->id, '2026-12-03', '2026-12-03');
        ob_start();
        $pdfResponse->sendContent();
        $pdfContent = (string) ob_get_clean();
        $this->assertStringStartsWith('%PDF-', $pdfContent);
    }

    public function test_daily_print_report_and_audit_trail_enforce_strict_multi_tenancy_isolation(): void
    {
        /** @var PrintService $printService */
        $printService = app(PrintService::class);
        $printService->markPrinted($this->studentAda, $this->physicsMaterial, $this->printingStaff);

        app(InstitutionContext::class)->set($this->otherInstitution);
        $otherTeacher = User::factory()->create(['institution_id' => $this->otherInstitution->id, 'status' => 'active']);
        $otherTeacher->assignRole(RoleName::Teacher->value);

        $otherClass = SchoolClass::create([
            'institution_id' => $this->otherInstitution->id,
            'teacher_id' => $otherTeacher->id,
            'title' => 'Horizon Biology',
            'subject' => 'Biology',
            'kind' => ClassKind::InstituteClass,
            'fee_amount' => 3000.00,
            'status' => 'active',
        ]);

        $otherStudent = Student::create([
            'institution_id' => $this->otherInstitution->id,
            'student_code' => 'HOR-26-00001',
            'first_name' => 'Secret',
            'last_name' => 'Scholar',
            'dob' => '2007-01-01',
            'status' => StudentStatus::Active,
            'kind' => StudentKind::Institute,
        ]);

        $otherMaterial = LearningMaterial::create([
            'institution_id' => $this->otherInstitution->id,
            'class_id' => $otherClass->id,
            'uploaded_by' => $this->otherAdmin->id,
            'title' => 'Horizon Confidential Pack',
            'kind' => MaterialKind::Paper->value,
            'month' => '2026-12-01',
            'visibility' => MaterialVisibility::PaidOnly->value,
            'is_printable' => true,
        ]);

        $otherRecord = PrintRecord::create([
            'institution_id' => $this->otherInstitution->id,
            'material_id' => $otherMaterial->id,
            'student_id' => $otherStudent->id,
            'class_id' => $otherClass->id,
            'month' => '2026-12-01',
            'printed_by' => $this->otherAdmin->id,
            'printed_at' => now(),
            'copies' => 2,
        ]);

        audit('printing.marked', 'Printed Horizon Confidential Pack for HOR-26-00001', $otherRecord, [], $this->otherAdmin);

        app(InstitutionContext::class)->set($this->institution);

        Livewire::actingAs($this->admin)
            ->test(DailyPrintReport::class)
            ->assertSee('Thermodynamics Tute Pack 01')
            ->assertDontSee('Horizon Confidential Pack')
            ->assertDontSee('Secret Scholar')
            ->call('setReportMode', 'by_material')
            ->assertDontSee('Horizon Confidential Pack')
            ->call('setReportMode', 'audit_trail')
            ->assertSee('Thermodynamics Tute Pack 01')
            ->assertDontSee('HOR-26-00001');

        Livewire::actingAs($this->otherAdmin)
            ->test(DailyPrintReport::class)
            ->assertSee('Horizon Confidential Pack')
            ->assertDontSee('Thermodynamics Tute Pack 01')
            ->call('setReportMode', 'audit_trail')
            ->assertSee('HOR-26-00001')
            ->assertDontSee('ASI-26-00101');
    }
}
