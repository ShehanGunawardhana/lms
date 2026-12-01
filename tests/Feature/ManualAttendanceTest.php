<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AttendanceMethod;
use App\Enums\AttendanceStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\RoleName;
use App\Enums\StudentKind;
use App\Enums\StudentStatus;
use App\Livewire\Admin\ManualAttendanceManager;
use App\Livewire\Student\StudentProfile;
use App\Models\AttendanceRecord;
use App\Models\ClassSession;
use App\Models\Institution;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use App\Services\AttendanceService;
use App\Services\InstitutionContext;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class ManualAttendanceTest extends TestCase
{
    use RefreshDatabase;

    private Institution $institution;

    private User $admin;

    private User $marshal;

    private User $teacher;

    private Student $studentOne;

    private Student $studentTwo;

    private SchoolClass $schoolClass;

    private ClassSession $session;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-12-01 10:30:00', 'UTC'));

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->institution = Institution::create([
            'name' => 'St. Xavier College',
            'slug' => 'st-xavier',
            'code' => 'SXC',
            'type' => 'institute',
            'timezone' => 'UTC',
            'is_active' => true,
        ]);
        app(InstitutionContext::class)->set($this->institution);

        $this->admin = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Registrar Admin',
            'email' => 'admin@xavier.edu',
            'status' => 'active',
            'two_factor_secret' => 'secret123',
            'two_factor_confirmed_at' => now(),
        ]);
        $this->admin->assignRole(RoleName::Admin->value);

        $this->marshal = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Gate Guard',
            'email' => 'guard@xavier.edu',
            'status' => 'active',
            'two_factor_secret' => 'secret123',
            'two_factor_confirmed_at' => now(),
        ]);
        $this->marshal->assignRole(RoleName::AttendanceMarshal->value);

        $this->teacher = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Dr. Feynman',
            'email' => 'feynman@xavier.edu',
            'status' => 'active',
        ]);
        $this->teacher->assignRole(RoleName::Teacher->value);

        $this->studentOne = Student::create([
            'institution_id' => $this->institution->id,
            'student_code' => 'SXC-26-00001',
            'first_name' => 'Richard',
            'last_name' => 'Feynman',
            'dob' => '2005-05-11',
            'status' => StudentStatus::Active,
            'kind' => StudentKind::Institute,
        ]);

        $this->studentTwo = Student::create([
            'institution_id' => $this->institution->id,
            'student_code' => 'SXC-26-00002',
            'first_name' => 'Murray',
            'last_name' => 'Gell-Mann',
            'dob' => '2005-09-15',
            'status' => StudentStatus::Active,
            'kind' => StudentKind::Institute,
        ]);

        $this->schoolClass = SchoolClass::create([
            'institution_id' => $this->institution->id,
            'teacher_id' => $this->teacher->id,
            'title' => 'Quantum Electrodynamics',
            'subject' => 'Physics',
            'fee_amount' => 16000,
        ]);

        foreach ([$this->studentOne, $this->studentTwo] as $stu) {
            $stu->classes()->attach($this->schoolClass->id, [
                'institution_id' => $this->institution->id,
                'status' => EnrollmentStatus::Active->value,
                'source' => 'admin',
                'enrolled_at' => now(),
            ]);
        }

        $this->session = ClassSession::create([
            'institution_id' => $this->institution->id,
            'class_id' => $this->schoolClass->id,
            'title' => 'Path Integrals Lecture',
            'date' => '2026-12-01',
            'starts_at' => '10:00:00',
            'ends_at' => '12:00:00',
            'status' => 'scheduled',
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_only_admins_and_super_admins_can_access_manual_attendance(): void
    {
        $this->get(route('admin.attendance.manual'))->assertRedirect('/login');

        $this->actingAs($this->marshal)
            ->get(route('admin.attendance.manual'))
            ->assertForbidden();

        $this->actingAs($this->teacher)
            ->get(route('admin.attendance.manual'))
            ->assertForbidden();

        $this->actingAs($this->admin)
            ->get(route('admin.attendance.manual'))
            ->assertOk()
            ->assertSee('Manual Attendance')
            ->assertSee('Richard Feynman')
            ->assertSee('Murray Gell-Mann');
    }

    public function test_admin_can_mark_manual_attendance_with_required_reason_and_audit(): void
    {
        Livewire::actingAs($this->admin)
            ->test(ManualAttendanceManager::class, ['session' => $this->session->id])
            ->call('openMarkModal', $this->studentOne->id)
            ->assertSet('showMarkModal', true)
            ->set('markingStatus', AttendanceStatus::Excused->value)
            ->set('markingReason', '') // Missing reason -> validation fails
            ->call('confirmMarkManual')
            ->assertHasErrors(['markingReason'])
            ->set('markingReason', 'National physics olympiad travel')
            ->call('confirmMarkManual')
            ->assertSet('showMarkModal', false)
            ->assertHasNoErrors();

        $this->assertDatabaseHas('attendance_records', [
            'session_id' => $this->session->id,
            'student_id' => $this->studentOne->id,
            'status' => AttendanceStatus::Excused->value,
            'method' => AttendanceMethod::Manual->value,
            'manual_reason' => 'National physics olympiad travel',
        ]);

        $audit = Activity::where('event', 'attendance.manual')->first();
        $this->assertNotNull($audit);
        $this->assertSame($this->admin->id, $audit->causer_id);
        $this->assertSame('SXC-26-00001', $audit->properties['student_code']);
        $this->assertSame('excused', $audit->properties['status']);
        $this->assertSame('National physics olympiad travel', $audit->properties['reason']);
    }

    public function test_admin_can_override_existing_qr_attendance_preserving_previous_status_in_audit(): void
    {
        // Initial QR scan recorded Present
        $record = AttendanceRecord::create([
            'institution_id' => $this->institution->id,
            'session_id' => $this->session->id,
            'student_id' => $this->studentOne->id,
            'status' => AttendanceStatus::Present,
            'scanned_at' => now()->subMinutes(15),
            'scanned_by' => $this->marshal->id,
            'method' => AttendanceMethod::Qr,
        ]);

        Livewire::actingAs($this->admin)
            ->test(ManualAttendanceManager::class, ['session' => $this->session->id])
            ->call('openMarkModal', $this->studentOne->id)
            ->set('markingStatus', AttendanceStatus::Late->value)
            ->set('markingReason', 'Scanned at wrong hall kiosk first')
            ->call('confirmMarkManual')
            ->assertHasNoErrors();

        $record->refresh();
        $this->assertSame(AttendanceStatus::Late, $record->status);
        $this->assertSame(AttendanceMethod::Manual, $record->method);
        $this->assertSame('Scanned at wrong hall kiosk first', $record->manual_reason);
        $this->assertSame(1, AttendanceRecord::where('session_id', $this->session->id)->count());

        $audit = Activity::where('event', 'attendance.manual')->latest('id')->first();
        $this->assertSame('present', $audit?->properties['previous_status']);
        $this->assertSame('qr', $audit?->properties['previous_method']);
        $this->assertSame('late', $audit?->properties['status']);
    }

    public function test_bulk_mark_unmarked_absent_only_marks_missing_students(): void
    {
        // Mark studentOne Present via QR
        AttendanceRecord::create([
            'institution_id' => $this->institution->id,
            'session_id' => $this->session->id,
            'student_id' => $this->studentOne->id,
            'status' => AttendanceStatus::Present,
            'scanned_at' => now()->subMinutes(20),
            'scanned_by' => $this->marshal->id,
            'method' => AttendanceMethod::Qr,
        ]);

        // Bulk absent sweep marks ONLY studentTwo as Absent
        Livewire::actingAs($this->admin)
            ->test(ManualAttendanceManager::class, ['session' => $this->session->id])
            ->call('openBulkAbsentModal')
            ->assertSet('showBulkAbsentModal', true)
            ->set('bulkAbsentReason', 'End-of-lecture attendance closeout')
            ->call('confirmBulkAbsent')
            ->assertSet('showBulkAbsentModal', false);

        // studentOne remains Present
        $this->assertDatabaseHas('attendance_records', [
            'session_id' => $this->session->id,
            'student_id' => $this->studentOne->id,
            'status' => AttendanceStatus::Present->value,
        ]);

        // studentTwo marked Absent manually
        $this->assertDatabaseHas('attendance_records', [
            'session_id' => $this->session->id,
            'student_id' => $this->studentTwo->id,
            'status' => AttendanceStatus::Absent->value,
            'method' => AttendanceMethod::Manual->value,
            'manual_reason' => 'End-of-lecture attendance closeout',
        ]);
    }

    public function test_student_profile_displays_live_attendance_and_manual_reason(): void
    {
        app(AttendanceService::class)->markManual(
            session: $this->session,
            student: $this->studentOne,
            status: AttendanceStatus::Excused,
            reason: 'Approved dental appointment',
            actor: $this->admin
        );

        Livewire::actingAs($this->admin)
            ->test(StudentProfile::class, ['student' => $this->studentOne])
            ->set('tab', 'history')
            ->assertSee('Quantum Electrodynamics')
            ->assertSee('Excused')
            ->assertSee('Approved dental appointment');
    }

    public function test_multi_tenancy_isolation_blocks_foreign_admin_manual_marking(): void
    {
        $otherInstitution = Institution::create([
            'name' => 'Rival University',
            'slug' => 'rival-uni',
            'code' => 'RUNI',
            'type' => 'institute',
            'is_active' => true,
        ]);

        $foreignAdmin = User::factory()->create([
            'institution_id' => $otherInstitution->id,
            'name' => 'Foreign Admin',
            'email' => 'admin@rival.edu',
            'status' => 'active',
        ]);
        $foreignAdmin->assignRole(RoleName::Admin->value);

        $record = AttendanceRecord::create([
            'institution_id' => $this->institution->id,
            'session_id' => $this->session->id,
            'student_id' => $this->studentOne->id,
            'status' => AttendanceStatus::Present,
            'scanned_at' => now(),
            'method' => AttendanceMethod::Qr,
        ]);

        $this->assertFalse($foreignAdmin->can('markManual', $record));
    }
}
