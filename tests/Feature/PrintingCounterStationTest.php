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
use App\Livewire\Station\PrintingStation;
use App\Models\ClassSession;
use App\Models\Enrollment;
use App\Models\FileAsset;
use App\Models\Institution;
use App\Models\LearningMaterial;
use App\Models\Payment;
use App\Models\PrintRecord;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use App\Services\InstitutionContext;
use App\Services\LearningMaterialService;
use App\Services\QrService;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class PrintingCounterStationTest extends TestCase
{
    use RefreshDatabase;

    private Institution $institution;

    private Institution $otherInstitution;

    private User $admin;

    private User $printingStaff;

    private User $teacher;

    private User $cashier;

    private User $studentUser;

    private Student $student;

    private Student $otherInstitutionStudent;

    private SchoolClass $physicsClass;

    private ClassSession $decSession;

    private LearningMaterial $decPrintableMaterial;

    private LearningMaterial $novUnpaidPrintableMaterial;

    private LearningMaterial $nonPrintableMaterial;

    private string $activeQrPayload;

    private string $otherInstitutionQrPayload;

    private FileAsset $studentPhoto;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-12-03 14:30:00', 'UTC'));
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->institution = Institution::create([
            'name' => 'Apex Science Institute',
            'slug' => 'apex-science',
            'type' => 'institute',
            'timezone' => 'UTC',
            'is_active' => true,
        ]);
        app(InstitutionContext::class)->set($this->institution);

        $this->otherInstitution = Institution::create([
            'name' => 'Horizon Institute',
            'slug' => 'horizon',
            'type' => 'institute',
            'timezone' => 'UTC',
            'is_active' => true,
        ]);

        $this->admin = User::factory()->create([
            'institution_id' => $this->institution->id,
            'email' => 'admin@apex.edu',
            'status' => 'active',
            'two_factor_secret' => 'secret123',
            'two_factor_confirmed_at' => now(),
        ]);
        $this->admin->assignRole(RoleName::Admin->value);

        $this->printingStaff = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Counter Staff One',
            'email' => 'printer@apex.edu',
            'status' => 'active',
        ]);
        $this->printingStaff->assignRole(RoleName::PrintingStaff->value);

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
        ]);
        $this->cashier->assignRole(RoleName::Cashier->value);

        $this->studentUser = User::factory()->create([
            'institution_id' => $this->institution->id,
            'email' => 'ada@apex.edu',
            'status' => 'active',
        ]);
        $this->studentUser->assignRole(RoleName::Student->value);

        $this->studentPhoto = FileAsset::create([
            'institution_id' => $this->institution->id,
            'uuid' => (string) Str::uuid(),
            'disk' => 'private',
            'path' => 'photos/ada.jpg',
            'original_name' => 'ada-photo.jpg',
            'extension' => 'jpg',
            'mime_verified' => 'image/jpeg',
            'size' => 24000,
            'hash_sha256' => hash('sha256', 'ada-photo'),
            'kind' => 'image',
            'scan_status' => 'clean',
            'uploaded_by' => $this->admin->id,
            'purpose' => 'profile_photo',
        ]);

        $this->student = Student::create([
            'institution_id' => $this->institution->id,
            'user_id' => $this->studentUser->id,
            'student_code' => 'ASI-26-00801',
            'first_name' => 'Ada',
            'last_name' => 'Lovelace',
            'dob' => '2007-04-12',
            'photo_file_id' => $this->studentPhoto->id,
            'status' => StudentStatus::Active,
            'kind' => StudentKind::Institute,
        ]);

        $this->otherInstitutionStudent = Student::create([
            'institution_id' => $this->otherInstitution->id,
            'student_code' => 'HOR-26-00050',
            'first_name' => 'Grace',
            'last_name' => 'Hopper',
            'dob' => '2007-12-09',
            'status' => StudentStatus::Active,
            'kind' => StudentKind::Institute,
        ]);

        /** @var QrService $qrService */
        $qrService = app(QrService::class);
        $this->activeQrPayload = $qrService->generateToken($this->student, $this->admin)['payload'];
        $this->otherInstitutionQrPayload = $qrService->generateToken($this->otherInstitutionStudent, $this->admin)['payload'];

        $this->physicsClass = SchoolClass::create([
            'institution_id' => $this->institution->id,
            'teacher_id' => $this->teacher->id,
            'title' => 'AL Physics 2026',
            'subject' => 'Physics',
            'kind' => ClassKind::InstituteClass,
            'fee_amount' => 4000.00,
            'status' => 'active',
        ]);

        $this->decSession = ClassSession::create([
            'institution_id' => $this->institution->id,
            'class_id' => $this->physicsClass->id,
            'title' => 'Rotation Dynamics',
            'date' => '2026-12-03',
            'starts_at' => '09:00:00',
            'ends_at' => '11:00:00',
            'status' => 'scheduled',
        ]);

        Enrollment::create([
            'institution_id' => $this->institution->id,
            'student_id' => $this->student->id,
            'class_id' => $this->physicsClass->id,
            'status' => EnrollmentStatus::Active->value,
            'source' => 'manual',
            'enrolled_at' => '2026-10-01 00:00:00',
        ]);

        Payment::create([
            'institution_id' => $this->institution->id,
            'student_id' => $this->student->id,
            'class_id' => $this->physicsClass->id,
            'month' => '2026-12-01',
            'base_amount' => 4000.00,
            'discount_amount' => 0.00,
            'amount' => 4000.00,
            'status' => PaymentStatus::Paid,
            'submitted_by' => $this->studentUser->id,
            'submitted_at' => now()->subDay(),
            'reviewed_by' => $this->admin->id,
            'reviewed_at' => now()->subHours(5),
        ]);

        /** @var LearningMaterialService $materialService */
        $materialService = app(LearningMaterialService::class);

        $this->decPrintableMaterial = $materialService->create($this->teacher, $this->physicsClass, [
            'session_id' => $this->decSession->id,
            'title' => 'Dec Rotation Dynamics Booklet',
            'kind' => MaterialKind::Note->value,
            'content' => 'Moment of inertia formulas',
            'visibility' => MaterialVisibility::PaidOnly->value,
            'is_printable' => true,
            'month' => '2026-12-01',
        ]);

        $this->novUnpaidPrintableMaterial = $materialService->create($this->teacher, $this->physicsClass, [
            'title' => 'Nov Waves & Oscillations Pack',
            'kind' => MaterialKind::Note->value,
            'content' => 'Wave speed formulas',
            'visibility' => MaterialVisibility::PaidOnly->value,
            'is_printable' => true,
            'month' => '2026-11-01',
        ]);

        $this->nonPrintableMaterial = $materialService->create($this->teacher, $this->physicsClass, [
            'title' => 'Dec Non-Printable Slide Link',
            'kind' => MaterialKind::Link->value,
            'url' => 'https://example.org/slides',
            'visibility' => MaterialVisibility::Preview->value,
            'is_printable' => false,
            'month' => '2026-12-01',
        ]);
    }

    public function test_station_printing_route_rbac(): void
    {
        $this->actingAs($this->printingStaff)
            ->get(route('station.printing'))
            ->assertOk()
            ->assertSee('Printing Counter Ready');

        $this->actingAs($this->admin)
            ->get(route('station.printing'))
            ->assertOk();

        $this->actingAs($this->studentUser)
            ->get(route('station.printing'))
            ->assertForbidden();

        $this->actingAs($this->teacher)
            ->get(route('station.printing'))
            ->assertForbidden();

        $this->actingAs($this->cashier)
            ->get(route('station.printing'))
            ->assertForbidden();
    }

    public function test_scanning_qr_displays_photo_payment_status_materials_and_marks_printed(): void
    {
        $component = Livewire::actingAs($this->printingStaff)
            ->test(PrintingStation::class)
            ->set('qrPayload', $this->activeQrPayload)
            ->call('submitScan')
            ->assertSet('activeStudentId', $this->student->id)
            // Student photo, name, code, enrolled class & per-month payment statuses render
            ->assertSee($this->studentPhoto->uuid)
            ->assertSee('Ada Lovelace')
            ->assertSee('ASI-26-00801')
            ->assertSee('AL Physics 2026')
            ->assertSee('December 2026')
            ->assertSee('Paid')
            ->assertSee('November 2026')
            ->assertSee('Unpaid')
            // Printable materials render cleanly; non-printable materials excluded
            ->assertSee('Dec Rotation Dynamics Booklet')
            ->assertSee('Available')
            ->assertSee('Mark printed')
            ->assertSee('Nov Waves &amp; Oscillations Pack', false)
            ->assertSee('Unpaid — Cannot Print')
            ->assertDontSee('Dec Non-Printable Slide Link');

        // Tap "Mark printed" on the paid December material
        $component->call('markPrinted', $this->decPrintableMaterial->id)
            ->assertSee('Marked printed:')
            ->assertSee('Printed on Dec 3, 2026');

        $this->assertDatabaseHas('print_records', [
            'institution_id' => $this->institution->id,
            'material_id' => $this->decPrintableMaterial->id,
            'student_id' => $this->student->id,
            'class_id' => $this->physicsClass->id,
            'printed_by' => $this->printingStaff->id,
            'copies' => 1,
        ]);

        // Tapping Mark printed a second time is blocked cleanly
        $component->call('markPrinted', $this->decPrintableMaterial->id)
            ->assertSee('Monthly print limit (1) already reached');

        $this->assertSame(1, PrintRecord::where('material_id', $this->decPrintableMaterial->id)->count());

        // Attempting to mark unpaid November material printed fails cleanly
        $component->call('markPrinted', $this->novUnpaidPrintableMaterial->id)
            ->assertSee('Unpaid student without an active free card');

        $this->assertSame(0, PrintRecord::where('material_id', $this->novUnpaidPrintableMaterial->id)->count());
    }

    public function test_supports_manual_student_code_lookup_filters_and_rejects_revoked_or_cross_institution_passes(): void
    {
        // Manual lookup by Student Code works identically to QR scan
        Livewire::actingAs($this->printingStaff)
            ->test(PrintingStation::class)
            ->call('submitScan', 'ASI-26-00801')
            ->assertSet('activeStudentId', $this->student->id)
            ->set('statusFilter', 'unpaid')
            ->assertSee('Nov Waves &amp; Oscillations Pack', false)
            ->assertDontSee('Dec Rotation Dynamics Booklet')
            ->call('clearCounter')
            ->assertSet('activeStudentId', null);

        // Cross-institution QR pass is rejected cleanly as unknown
        Livewire::actingAs($this->printingStaff)
            ->test(PrintingStation::class)
            ->call('submitScan', $this->otherInstitutionQrPayload)
            ->assertSet('activeStudentId', null)
            ->assertSee('Pass Verification Rejected')
            ->assertSee('Unknown student QR pass or student ID.');

        // Revoked token shows photo/student info and blocks printing
        app(QrService::class)->revokeActiveToken($this->student, 'Lost student ID card', $this->admin);

        Livewire::actingAs($this->printingStaff)
            ->test(PrintingStation::class)
            ->call('submitScan', $this->activeQrPayload)
            ->assertSet('activeStudentId', null)
            ->assertSee('Pass Verification Rejected')
            ->assertSee('Ada Lovelace')
            ->assertSee('Lost student ID card');
    }
}
