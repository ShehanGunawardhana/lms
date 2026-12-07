<?php

declare(strict_types=1);

use App\Enums\ChatThreadStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\PaymentStatus;
use App\Enums\RoleName;
use App\Enums\StudentKind;
use App\Enums\StudentStatus;
use App\Livewire\Admin\DataPrivacyManager;
use App\Models\AuthorizedPickup;
use App\Models\ChatMessage;
use App\Models\ChatThread;
use App\Models\ChildRegistration;
use App\Models\EmergencyContact;
use App\Models\FileAsset;
use App\Models\Guardian;
use App\Models\Institution;
use App\Models\ParentProfile;
use App\Models\Payment;
use App\Models\PushSubscription;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\StudentToken;
use App\Models\User;
use App\Services\DataPrivacyService;
use App\Services\InstitutionContext;
use App\Services\QrService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);

    $this->institution = Institution::create([
        'name' => 'Privacy First Academy',
        'slug' => 'privacy-academy',
        'type' => 'nursery',
        'timezone' => 'UTC',
        'locale' => 'en',
        'status' => 'active',
    ]);
    app(InstitutionContext::class)->set($this->institution);

    $this->admin = User::factory()->create([
        'institution_id' => $this->institution->id,
        'status' => 'active',
        'two_factor_secret' => 'secret123',
        'two_factor_confirmed_at' => now(),
    ]);
    $this->admin->assignRole(RoleName::Admin->value);

    $this->teacher = User::factory()->create([
        'institution_id' => $this->institution->id,
        'status' => 'active',
    ]);
    $this->teacher->assignRole(RoleName::Teacher->value);

    $this->parentUser = User::factory()->create([
        'institution_id' => $this->institution->id,
        'name' => 'Eleanor Vance',
        'email' => 'eleanor@family.test',
        'phone' => '+94770001122',
        'status' => 'active',
    ]);
    $this->parentUser->assignRole(RoleName::Parent->value);

    $this->guardian = Guardian::create([
        'institution_id' => $this->institution->id,
        'user_id' => $this->parentUser->id,
        'address' => '42 Lotus Lane, Colombo',
        'relationship' => 'mother',
    ]);

    $this->parentProfile = ParentProfile::create([
        'institution_id' => $this->institution->id,
        'user_id' => $this->parentUser->id,
        'relationship' => 'mother',
        'secondary_phone' => '+94112223344',
        'emergency_contact_name' => 'Grandma Lily',
        'emergency_contact_phone' => '+94779998877',
        'consent_terms' => true,
        'consent_child_safety' => true,
        'consent_photo' => true,
        'consent_ip' => '203.0.113.10',
        'consented_at' => now(),
    ]);

    $this->studentUser = User::factory()->create([
        'institution_id' => $this->institution->id,
        'name' => 'Leo Vance',
        'email' => 'leo@student.test',
        'phone' => '+94775554433',
        'status' => 'active',
    ]);
    $this->studentUser->assignRole(RoleName::Student->value);

    Storage::fake('private');
    Storage::disk('private')->put('students/photos/leo.jpg', 'photo-bytes');

    $this->photoAsset = FileAsset::create([
        'institution_id' => $this->institution->id,
        'uuid' => (string) Str::uuid(),
        'disk' => 'private',
        'path' => 'students/photos/leo.jpg',
        'original_name' => 'leo.jpg',
        'mime_verified' => 'image/jpeg',
        'size' => 11,
        'hash_sha256' => hash('sha256', 'photo-bytes'),
        'kind' => 'image',
        'extension' => 'jpg',
        'uploaded_by' => $this->admin->id,
        'scan_status' => 'clean',
    ]);

    $this->student = Student::create([
        'institution_id' => $this->institution->id,
        'student_code' => 'PFA-26-0001',
        'user_id' => $this->studentUser->id,
        'first_name' => 'Leo',
        'last_name' => 'Vance',
        'dob' => '2016-05-14',
        'gender' => 'male',
        'photo_file_id' => $this->photoAsset->id,
        'status' => StudentStatus::Active,
        'kind' => StudentKind::Institute,
        'medical_notes' => 'Carries inhaler for mild asthma',
        'allergies' => 'Peanuts',
        'blood_group' => 'O+',
        'registered_by' => $this->admin->id,
        'registered_at' => now(),
    ]);

    $this->student->guardians()->attach($this->guardian->id, [
        'institution_id' => $this->institution->id,
        'relationship' => 'mother',
        'is_primary' => true,
    ]);

    $this->schoolClass = SchoolClass::create([
        'institution_id' => $this->institution->id,
        'teacher_id' => $this->teacher->id,
        'title' => 'Primary Mathematics',
        'fee_amount' => 5000,
        'status' => 'active',
    ]);

    $this->student->classes()->attach($this->schoolClass->id, [
        'institution_id' => $this->institution->id,
        'status' => EnrollmentStatus::Active->value,
        'source' => 'admin',
        'enrolled_at' => now(),
    ]);

    EmergencyContact::create([
        'institution_id' => $this->institution->id,
        'student_id' => $this->student->id,
        'name' => 'Aunt Clara',
        'relationship' => 'aunt',
        'phone_primary' => '+94771112233',
        'priority' => 1,
    ]);

    AuthorizedPickup::create([
        'institution_id' => $this->institution->id,
        'student_id' => $this->student->id,
        'name' => 'Uncle Marcus',
        'relationship' => 'uncle',
        'phone' => '+94774445566',
        'national_id' => '991234567V',
        'is_active' => true,
    ]);

    app(QrService::class)->generateToken($this->student, $this->admin);

    Payment::create([
        'institution_id' => $this->institution->id,
        'student_id' => $this->student->id,
        'class_id' => $this->schoolClass->id,
        'month' => '2026-12-01',
        'base_amount' => 5000,
        'discount_amount' => 0,
        'amount' => 5000,
        'status' => PaymentStatus::Paid,
        'submitted_by' => $this->parentUser->id,
        'submitted_at' => now(),
    ]);
});

describe('Privacy Export Authorization & IDOR Protection (T-16.5)', function () {
    it('enforces admin RBAC on /admin/privacy and blocks unauthorized roles', function () {
        $this->actingAs($this->admin)->get(route('admin.privacy'))->assertOk();
        $this->actingAs($this->teacher)->get(route('admin.privacy'))->assertForbidden();
        $this->actingAs($this->parentUser)->get(route('admin.privacy'))->assertForbidden();
        $this->actingAs($this->studentUser)->get(route('admin.privacy'))->assertForbidden();
    });

    it('allows admin, linked guardian, and student self to export student ZIP while blocking IDORs', function () {
        $this->actingAs($this->admin)
            ->get(route('privacy.export.student', $this->student))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/zip');

        $this->actingAs($this->parentUser)
            ->get(route('privacy.export.student', $this->student))
            ->assertOk();

        $this->actingAs($this->studentUser)
            ->get(route('privacy.export.student', $this->student))
            ->assertOk();

        // Unrelated parent, teacher, and foreign institution admin must get 403 Forbidden
        $strangerParent = User::factory()->create([
            'institution_id' => $this->institution->id,
            'status' => 'active',
        ]);
        $strangerParent->assignRole(RoleName::Parent->value);

        $otherInst = Institution::create([
            'name' => 'Foreign School',
            'slug' => 'foreign-school',
            'type' => 'institute',
            'status' => 'active',
        ]);
        $foreignAdmin = User::factory()->create([
            'institution_id' => $otherInst->id,
            'status' => 'active',
            'two_factor_secret' => 'sec',
            'two_factor_confirmed_at' => now(),
        ]);
        $foreignAdmin->assignRole(RoleName::Admin->value);

        $this->actingAs($strangerParent)
            ->get(route('privacy.export.student', $this->student))
            ->assertForbidden();

        $this->actingAs($this->teacher)
            ->get(route('privacy.export.student', $this->student))
            ->assertForbidden();

        $this->actingAs($foreignAdmin)
            ->get(route('privacy.export.student', $this->student))
            ->assertForbidden();
    });

    it('allows guardians and students to export their own archive via self-service endpoint', function () {
        $this->actingAs($this->parentUser)
            ->get(route('privacy.export.self'))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/zip');

        $this->actingAs($this->studentUser)
            ->get(route('privacy.export.self'))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/zip');

        $this->actingAs($this->teacher)
            ->get(route('privacy.export.self'))
            ->assertForbidden();
    });
});

describe('Portable ZIP Archive Contents & Audit Trail (T-16.5)', function () {
    it('exports comprehensive student JSON and CSV files inside a portable ZIP and logs audit', function () {
        /** @var DataPrivacyService $service */
        $service = app(DataPrivacyService::class);
        $zipPath = $service->buildStudentExportZip($this->admin, $this->student);

        expect(file_exists($zipPath))->toBeTrue();

        $zip = new ZipArchive;
        expect($zip->open($zipPath))->toBeTrue();

        $jsonRaw = $zip->getFromName('data-export.json');
        $enrollmentsCsv = $zip->getFromName('enrollments.csv');
        $paymentsCsv = $zip->getFromName('payments.csv');
        $zip->close();
        @unlink($zipPath);

        expect($jsonRaw)->not->toBeFalse();
        $decoded = json_decode((string) $jsonRaw, true);

        expect($decoded['student']['student_code'])->toBe('PFA-26-0001');
        expect($decoded['student']['allergies'])->toBe('Peanuts');
        expect($decoded['emergency_contacts'][0]['name'])->toBe('Aunt Clara');
        expect($decoded['authorized_pickups'][0]['name'])->toBe('Uncle Marcus');
        expect($decoded['enrollments'][0]['class_title'])->toBe('Primary Mathematics');
        expect($decoded['payments'][0]['amount'])->toBe('5000.00');
        expect((string) $enrollmentsCsv)->toContain('Primary Mathematics');
        expect((string) $paymentsCsv)->toContain('5000.00');

        expect(Activity::query()->where('event', 'privacy.student_exported')->exists())->toBeTrue();
    });

    it('exports guardian account, parent profile, children, payments, and logs audit', function () {
        /** @var DataPrivacyService $service */
        $service = app(DataPrivacyService::class);
        $zipPath = $service->buildGuardianExportZip($this->parentUser, $this->parentUser);

        $zip = new ZipArchive;
        expect($zip->open($zipPath))->toBeTrue();
        $jsonRaw = $zip->getFromName('data-export.json');
        $zip->close();
        @unlink($zipPath);

        $decoded = json_decode((string) $jsonRaw, true);
        expect($decoded['account']['email'])->toBe('eleanor@family.test');
        expect($decoded['parent_profile']['emergency_contact_name'])->toBe('Grandma Lily');
        expect($decoded['guardian_links'][0]['children'][0]['student_code'])->toBe('PFA-26-0001');
        expect($decoded['submitted_payments'][0]['amount'])->toBe('5000.00');
        expect(Activity::query()->where('event', 'privacy.guardian_exported')->exists())->toBeTrue();
    });
});

describe('Student & Guardian Anonymization and Deletion (T-16.5)', function () {
    it('anonymizes student PII, revokes QR cards, drops enrollments, preserves flagged chat evidence and payment ledgers', function () {
        $thread = ChatThread::create([
            'institution_id' => $this->institution->id,
            'class_id' => $this->schoolClass->id,
            'student_id' => $this->student->id,
            'teacher_id' => $this->teacher->id,
            'guardian_user_id' => null,
            'thread_key' => "class-{$this->schoolClass->id}-student-{$this->student->id}",
            'status' => ChatThreadStatus::Active,
        ]);

        $normalMsg = ChatMessage::create([
            'institution_id' => $this->institution->id,
            'thread_id' => $thread->id,
            'sender_id' => $this->studentUser->id,
            'body' => 'Normal student question',
        ]);

        $flaggedMsg = ChatMessage::create([
            'institution_id' => $this->institution->id,
            'thread_id' => $thread->id,
            'sender_id' => $this->studentUser->id,
            'body' => 'Flagged moderation evidence',
            'flagged_at' => now(),
            'flagged_by' => $this->teacher->id,
        ]);

        Livewire::actingAs($this->admin)
            ->test(DataPrivacyManager::class)
            ->call('openErasureModal', 'student', $this->student->id, 'anonymize')
            ->set('confirmationText', 'WRONG')
            ->call('executeErasure')
            ->assertHasErrors(['confirmationText'])
            ->set('confirmationText', 'ANONYMIZE')
            ->set('erasureReason', 'Family erasure request #12')
            ->call('executeErasure')
            ->assertHasNoErrors();

        $freshStudent = Student::withTrashed()->findOrFail($this->student->id);
        expect($freshStudent->trashed())->toBeFalse();
        expect($freshStudent->first_name)->toBe('Anonymized');
        expect($freshStudent->last_name)->toBe("Student #{$this->student->id}");
        expect($freshStudent->medical_notes)->toBeNull();
        expect($freshStudent->allergies)->toBeNull();
        expect($freshStudent->photo_file_id)->toBeNull();
        expect($freshStudent->resolvedStatus())->toBe(StudentStatus::Left);

        Storage::disk('private')->assertMissing('students/photos/leo.jpg');
        expect(EmergencyContact::where('student_id', $this->student->id)->count())->toBe(0);
        expect(AuthorizedPickup::where('student_id', $this->student->id)->count())->toBe(0);
        expect(StudentToken::where('student_id', $this->student->id)->where('is_active', true)->count())->toBe(0);
        expect($freshStudent->guardians()->count())->toBe(0);

        $freshStudentUser = $this->studentUser->fresh();
        expect($freshStudentUser->status)->toBe('deactivated');
        expect($freshStudentUser->phone)->toBeNull();
        expect($freshStudentUser->email)->toContain('@anonymized.local');

        // Flagged evidence retained while normal message is soft-deleted
        expect(ChatMessage::find($normalMsg->id))->toBeNull();
        expect(ChatMessage::find($flaggedMsg->id))->not->toBeNull();

        // Financial ledger preserved cleanly
        expect(Payment::where('student_id', $this->student->id)->count())->toBe(1);
        expect(Activity::query()->where('event', 'privacy.student_anonymized')->exists())->toBeTrue();
    });

    it('soft-deletes student record on delete mode while scrubbing PII', function () {
        Livewire::actingAs($this->admin)
            ->test(DataPrivacyManager::class)
            ->call('openErasureModal', 'student', $this->student->id, 'delete')
            ->set('confirmationText', 'DELETE')
            ->set('erasureReason', 'GDPR Article 17 deletion')
            ->call('executeErasure')
            ->assertHasNoErrors();

        expect(Student::find($this->student->id))->toBeNull();
        $trashed = Student::withTrashed()->findOrFail($this->student->id);
        expect($trashed->trashed())->toBeTrue();
        expect($trashed->first_name)->toBe('Anonymized');
        expect(Activity::query()->where('event', 'privacy.student_deleted')->exists())->toBeTrue();
    });

    it('anonymizes and deletes guardian profile and PII while preserving payment FKs', function () {
        ChildRegistration::create([
            'institution_id' => $this->institution->id,
            'parent_profile_id' => $this->parentProfile->id,
            'first_name' => 'Mia',
            'last_name' => 'Vance',
            'dob' => '2022-04-01',
            'nursery_group' => 'Playgroup',
            'medical_notes' => 'Sensitive medical detail',
        ]);

        PushSubscription::create([
            'institution_id' => $this->institution->id,
            'user_id' => $this->parentUser->id,
            'endpoint' => 'https://push.example/sub/1',
            'endpoint_hash' => hash('sha256', 'https://push.example/sub/1'),
            'public_key' => 'pubkey',
            'auth_token' => 'authtok',
        ]);

        Livewire::actingAs($this->admin)
            ->test(DataPrivacyManager::class)
            ->call('setTab', 'guardians')
            ->call('openErasureModal', 'guardian', $this->parentUser->id, 'delete')
            ->set('confirmationText', 'DELETE')
            ->set('erasureReason', 'Guardian account closure')
            ->call('executeErasure')
            ->assertHasNoErrors();

        $freshGuardianUser = $this->parentUser->fresh();
        expect($freshGuardianUser->status)->toBe('deactivated');
        expect($freshGuardianUser->phone)->toBeNull();
        expect($freshGuardianUser->email)->toContain('@anonymized.local');
        expect(Guardian::find($this->guardian->id))->toBeNull();
        expect(ParentProfile::find($this->parentProfile->id))->toBeNull();
        expect(PushSubscription::where('user_id', $this->parentUser->id)->count())->toBe(0);
        expect(Payment::where('submitted_by', $this->parentUser->id)->count())->toBe(1);
        expect(Activity::query()->where('event', 'privacy.guardian_deleted')->exists())->toBeTrue();
    });
});
