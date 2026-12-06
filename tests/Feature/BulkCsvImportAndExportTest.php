<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ClassKind;
use App\Enums\EnrollmentStatus;
use App\Enums\RoleName;
use App\Enums\StudentKind;
use App\Enums\StudentStatus;
use App\Livewire\Admin\BulkCsvManager;
use App\Models\AcademicYear;
use App\Models\Batch;
use App\Models\Enrollment;
use App\Models\Guardian;
use App\Models\Institution;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use App\Services\BulkCsvService;
use App\Services\InstitutionContext;
use App\Support\Scopes\InstitutionScope;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class BulkCsvImportAndExportTest extends TestCase
{
    use RefreshDatabase;

    private Institution $institution;

    private Institution $foreignInstitution;

    private User $superAdmin;

    private User $admin;

    private User $adminNo2Fa;

    private User $cashier;

    private User $teacher;

    private User $existingParentUser;

    private User $studentUser;

    private AcademicYear $academicYear;

    private Batch $batch;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->institution = Institution::create([
            'name' => 'Apex Science College',
            'slug' => 'apex-college',
            'code' => 'ASC',
            'type' => 'institute',
            'timezone' => 'UTC',
            'is_active' => true,
        ]);

        $this->foreignInstitution = Institution::create([
            'name' => 'Other Academy',
            'slug' => 'other-academy',
            'code' => 'OTH',
            'type' => 'institute',
            'timezone' => 'UTC',
            'is_active' => true,
        ]);

        app(InstitutionContext::class)->set($this->institution);

        $this->superAdmin = $this->makeUser('Super Admin', 'super@apex.edu', RoleName::SuperAdmin, true);
        $this->admin = $this->makeUser('Office Admin', 'admin@apex.edu', RoleName::Admin, true);
        $this->adminNo2Fa = $this->makeUser('Pending 2FA Admin', 'admin2fa@apex.edu', RoleName::Admin, false);
        $this->cashier = $this->makeUser('Cashier', 'cashier@apex.edu', RoleName::Cashier, true);
        $this->teacher = $this->makeUser('Dr. Feynman', 'feynman@apex.edu', RoleName::Teacher, true);
        $this->existingParentUser = $this->makeUser('Kamal Silva', 'kamal.parent@apex.edu', RoleName::Parent, true);
        $this->studentUser = $this->makeUser('Existing Student', 'student@apex.edu', RoleName::Student, true);

        $this->academicYear = AcademicYear::create([
            'institution_id' => $this->institution->id,
            'name' => '2026 Academic Year',
            'code' => 'AY26',
            'starts_on' => '2026-01-01',
            'ends_on' => '2026-12-31',
            'is_current' => true,
            'status' => 'active',
        ]);

        $this->batch = Batch::create([
            'institution_id' => $this->institution->id,
            'academic_year_id' => $this->academicYear->id,
            'name' => 'Morning Batch',
            'code' => 'MORN',
            'kind' => 'institute_batch',
            'status' => 'active',
        ]);
    }

    private function makeUser(string $name, string $email, RoleName $role, bool $with2Fa, ?int $institutionId = null): User
    {
        $user = User::factory()->create([
            'institution_id' => $institutionId ?? $this->institution->id,
            'name' => $name,
            'email' => $email,
            'status' => 'active',
            'two_factor_secret' => $with2Fa ? 'secret123' : null,
            'two_factor_confirmed_at' => $with2Fa ? now() : null,
        ]);
        $user->assignRole($role->value);

        return $user;
    }

    public function test_bulk_csv_route_enforces_admin_rbac_and_two_factor(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.bulk-csv'))
            ->assertOk()
            ->assertSee('Bulk CSV Import &amp; Export', false);

        $this->actingAs($this->superAdmin)
            ->get(route('admin.bulk-csv'))
            ->assertOk();

        $this->actingAs($this->adminNo2Fa)
            ->get(route('admin.bulk-csv'))
            ->assertRedirect();

        $parent = $this->existingParentUser;
        $printing = $this->makeUser('Printer', 'printer@apex.edu', RoleName::PrintingStaff, true);
        $marshal = $this->makeUser('Marshal', 'marshal@apex.edu', RoleName::AttendanceMarshal, true);

        foreach ([$this->cashier, $this->teacher, $this->studentUser, $parent, $printing, $marshal] as $blocked) {
            $this->actingAs($blocked)
                ->get(route('admin.bulk-csv'))
                ->assertForbidden();
        }
    }

    public function test_students_csv_validation_preview_and_partial_commit_with_guardian_linking(): void
    {
        // Foreign parent that must NOT resolve inside $this->institution
        $this->makeUser('Foreign Parent', 'foreign.parent@other.edu', RoleName::Parent, true, $this->foreignInstitution->id);

        $csvContent = implode("\n", [
            'student_code,first_name,last_name,dob,kind,status,gender,email,guardian_email',
            ',Amaya,Perera,2008-05-14,institute,registered,female,amaya.p@apex.edu,kamal.parent@apex.edu',
            'ASC-26-0099,Nuwan,Bandara,not-a-date,institute,registered,male,nuwan@apex.edu,foreign.parent@other.edu',
            'ASC-26-0100,Kasun,Jayawardena,2009-01-20,nursery,active,male,student@apex.edu,',
        ]);

        $file = UploadedFile::fake()->createWithContent('students.csv', $csvContent);

        $component = Livewire::actingAs($this->admin)
            ->test(BulkCsvManager::class)
            ->assertSet('activeEntity', 'students')
            ->set('csvFile', $file)
            ->call('validatePreview')
            ->assertSet('preview.summary.total', 3)
            ->assertSet('preview.summary.valid', 1)
            ->assertSet('preview.summary.invalid', 2)
            ->assertSee('Amaya')
            ->assertSee('DOB must follow YYYY-MM-DD format.')
            ->assertSee('Guardian email not found among parents in this institution.')
            ->assertSee('Student email is already registered.');

        // Download template and error rows CSV
        $component->call('downloadTemplate')->assertFileDownloaded('students-import-template.csv');
        $component->call('downloadErrorRowsCsv')->assertFileDownloaded();

        // Blocking commit when skipInvalidRows is false
        $component->set('skipInvalidRows', false)
            ->call('commitImport')
            ->assertHasErrors('csvFile');
        $this->assertDatabaseMissing('students', ['first_name' => 'Amaya']);

        // Commit valid row only
        $component->set('skipInvalidRows', true)
            ->call('commitImport')
            ->assertSet('lastImportResult.imported', 1)
            ->assertSet('lastImportResult.skipped', 2);

        $imported = Student::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $this->institution->id)
            ->where('first_name', 'Amaya')
            ->first();

        $this->assertNotNull($imported);
        $this->assertNotSame('', $imported->student_code);
        $this->assertSame(StudentKind::Institute, $imported->kind);
        $this->assertNotNull($imported->user_id);

        $guardian = Guardian::where('institution_id', $this->institution->id)
            ->where('user_id', $this->existingParentUser->id)
            ->first();
        $this->assertNotNull($guardian);
        $this->assertTrue($guardian->students()->where('students.id', $imported->id)->exists());

        $this->assertDatabaseMissing('students', ['first_name' => 'Nuwan']);
        $this->assertDatabaseHas('activity_log', [
            'event' => 'bulk_csv.imported',
            'causer_id' => $this->admin->id,
        ]);
    }

    public function test_parents_classes_and_enrollments_csv_validation_preview_and_import(): void
    {
        // Seed one local student and one foreign student
        $localStudent = Student::create([
            'institution_id' => $this->institution->id,
            'student_code' => 'ASC-26-0001',
            'first_name' => 'Dinithi',
            'last_name' => 'Fernando',
            'dob' => '2007-04-12',
            'status' => StudentStatus::Registered,
            'kind' => StudentKind::Institute,
            'registered_by' => $this->admin->id,
            'registered_at' => now(),
        ]);

        Student::create([
            'institution_id' => $this->foreignInstitution->id,
            'student_code' => 'OTH-26-7777',
            'first_name' => 'Foreign',
            'last_name' => 'Kid',
            'dob' => '2007-04-12',
            'status' => StudentStatus::Registered,
            'kind' => StudentKind::Institute,
        ]);

        // 1. Parents import & student linking
        $parentsCsv = UploadedFile::fake()->createWithContent('parents.csv', implode("\n", [
            'name,email,phone,relationship,address,student_code',
            'Sanduni Fernando,sanduni.f@apex.edu,+94771112233,mother,Colombo 07,ASC-26-0001',
            'Bad Link,bad.link@apex.edu,+94770000000,father,Kandy,OTH-26-7777',
        ]));

        Livewire::actingAs($this->admin)
            ->test(BulkCsvManager::class)
            ->call('setActiveEntity', 'parents')
            ->set('csvFile', $parentsCsv)
            ->call('validatePreview')
            ->assertSet('preview.summary.valid', 1)
            ->assertSet('preview.summary.invalid', 1)
            ->assertSee('Linked student code not found in this institution.')
            ->call('commitImport')
            ->assertSet('lastImportResult.imported', 1);

        $parentUser = User::where('email', 'sanduni.f@apex.edu')->first();
        $this->assertNotNull($parentUser);
        $this->assertTrue($parentUser->hasRole(RoleName::Parent->value));
        $this->assertTrue($parentUser->guardian->students->contains('id', $localStudent->id));

        // 2. Classes import with teacher, year, batch lookup & validation
        $classesCsv = UploadedFile::fake()->createWithContent('classes.csv', implode("\n", [
            'title,subject,kind,fee_amount,capacity,teacher_email,academic_year,batch,room,status',
            'Grade 11 Mechanics,Physics,institute_class,5000,1,feynman@apex.edu,2026 Academic Year,Morning Batch,Hall 1,active',
            'Invalid Class,Math,institute_class,-10,abc,unknown@apex.edu,NoYear,NoBatch,Hall 2,active',
        ]));

        Livewire::actingAs($this->admin)
            ->test(BulkCsvManager::class)
            ->call('setActiveEntity', 'classes')
            ->set('csvFile', $classesCsv)
            ->call('validatePreview')
            ->assertSet('preview.summary.valid', 1)
            ->assertSet('preview.summary.invalid', 1)
            ->call('commitImport')
            ->assertSet('lastImportResult.imported', 1);

        $importedClass = SchoolClass::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $this->institution->id)
            ->where('title', 'Grade 11 Mechanics')
            ->first();

        $this->assertNotNull($importedClass);
        $this->assertSame($this->teacher->id, $importedClass->teacher_id);
        $this->assertSame($this->academicYear->id, $importedClass->academic_year_id);
        $this->assertSame($this->batch->id, $importedClass->batch_id);
        $this->assertSame(ClassKind::InstituteClass, $importedClass->kind);

        // 3. Enrollments import with duplicate & cross-institution guard
        $enrollCsv = UploadedFile::fake()->createWithContent('enrollments.csv', implode("\n", [
            'student_code,class_title,status,source,notes',
            'ASC-26-0001,Grade 11 Mechanics,active,csv_import,First intake',
            'ASC-26-0001,Grade 11 Mechanics,active,csv_import,Duplicate in CSV',
            'OTH-26-7777,Grade 11 Mechanics,active,csv_import,Cross-tenant attempt',
        ]));

        Livewire::actingAs($this->admin)
            ->test(BulkCsvManager::class)
            ->call('setActiveEntity', 'enrollments')
            ->set('csvFile', $enrollCsv)
            ->call('validatePreview')
            ->assertSet('preview.summary.valid', 1)
            ->assertSet('preview.summary.invalid', 2)
            ->assertSee('Duplicate student/class enrollment inside CSV file.')
            ->assertSee('Student code not found in this institution.')
            ->call('commitImport')
            ->assertSet('lastImportResult.imported', 1);

        $enrollment = Enrollment::where('institution_id', $this->institution->id)
            ->where('student_id', $localStudent->id)
            ->where('class_id', $importedClass->id)
            ->first();
        $this->assertNotNull($enrollment);
        $this->assertSame(EnrollmentStatus::Active, $enrollment->status);

        $latestAudit = Activity::query()->where('event', 'bulk_csv.imported')->latest('id')->first();
        $this->assertNotNull($latestAudit);
    }

    public function test_missing_required_headers_show_clear_error_and_block_commit(): void
    {
        $badCsv = UploadedFile::fake()->createWithContent('missing-headers.csv', "first_name,email\nAmaya,amaya@apex.edu");

        Livewire::actingAs($this->admin)
            ->test(BulkCsvManager::class)
            ->set('csvFile', $badCsv)
            ->call('validatePreview')
            ->assertSet('preview.missing_columns', ['last_name', 'dob'])
            ->assertSee('Missing required CSV column(s): last_name, dob');
    }

    public function test_bulk_csv_exports_isolate_institutions_and_neutralize_formula_injection(): void
    {
        $student = Student::create([
            'institution_id' => $this->institution->id,
            'student_code' => 'ASC-26-0500',
            'first_name' => '=SUM(1+1)',
            'last_name' => 'SafeName',
            'dob' => '2008-03-15',
            'status' => StudentStatus::Registered,
            'kind' => StudentKind::Institute,
        ]);

        Student::create([
            'institution_id' => $this->foreignInstitution->id,
            'student_code' => 'OTH-26-0999',
            'first_name' => 'SecretForeign',
            'last_name' => 'Leak',
            'dob' => '2008-03-15',
            'status' => StudentStatus::Registered,
            'kind' => StudentKind::Institute,
        ]);

        $guardian = Guardian::create([
            'institution_id' => $this->institution->id,
            'user_id' => $this->existingParentUser->id,
            'relationship' => 'father',
        ]);
        $guardian->students()->attach($student->id, [
            'institution_id' => $this->institution->id,
            'relationship' => 'father',
            'is_primary' => true,
        ]);

        $class = SchoolClass::create([
            'institution_id' => $this->institution->id,
            'teacher_id' => $this->teacher->id,
            'title' => 'Chemistry Honors',
            'subject' => 'Chemistry',
            'kind' => ClassKind::InstituteClass,
            'fee_amount' => 4200,
            'capacity' => 25,
            'status' => 'active',
        ]);

        Enrollment::create([
            'institution_id' => $this->institution->id,
            'student_id' => $student->id,
            'class_id' => $class->id,
            'status' => EnrollmentStatus::Active,
            'source' => 'admin',
            'enrolled_at' => now(),
        ]);

        /** @var BulkCsvService $service */
        $service = app(BulkCsvService::class);
        $this->assertSame("'=cmd|' /C calc'!A0", $service->sanitizeCsvCell("=cmd|' /C calc'!A0"));
        $this->assertSame("'+1+1", $service->sanitizeCsvCell('+1+1'));
        $this->assertSame('SafeName', $service->sanitizeCsvCell('SafeName'));

        // Stream student CSV content and verify tenant isolation + formula neutralization
        $response = $service->exportEntityCsv('students', $this->institution->id);
        ob_start();
        $response->sendContent();
        $csvOutput = (string) ob_get_clean();

        $this->assertStringContainsString("'=SUM(1+1)", $csvOutput);
        $this->assertStringNotContainsString('SecretForeign', $csvOutput);

        // Verify all 4 export tabs download cleanly from Livewire BulkCsvManager
        $hub = Livewire::actingAs($this->admin)->test(BulkCsvManager::class);
        foreach (BulkCsvService::ENTITIES as $entity) {
            $hub->call('setActiveEntity', $entity)
                ->call('exportCsv')
                ->assertFileDownloaded();
        }
    }
}
