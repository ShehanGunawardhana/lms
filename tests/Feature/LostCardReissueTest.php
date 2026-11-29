<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\RoleName;
use App\Enums\StudentKind;
use App\Enums\StudentStatus;
use App\Livewire\Admin\StudentRegistrationManager;
use App\Models\Institution;
use App\Models\Student;
use App\Models\StudentToken;
use App\Models\User;
use App\Services\InstitutionContext;
use App\Services\QrService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class LostCardReissueTest extends TestCase
{
    use RefreshDatabase;

    private Institution $institution;

    private User $admin;

    private Student $student;

    private QrService $qrService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->institution = Institution::create([
            'name' => 'Vidura Institute of Technology',
            'slug' => 'vidura-tech',
            'code' => 'VIT',
            'type' => 'institute',
            'is_active' => true,
        ]);
        app(InstitutionContext::class)->set($this->institution);

        $this->admin = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Campus Registrar',
            'email' => 'registrar@vidura.edu',
            'status' => 'active',
            'two_factor_secret' => 'secret123',
            'two_factor_confirmed_at' => now(),
        ]);
        $this->admin->assignRole(RoleName::Admin->value);

        $this->student = Student::create([
            'institution_id' => $this->institution->id,
            'student_code' => 'VIT-26-00042',
            'first_name' => 'Kasun',
            'last_name' => 'Jayawardena',
            'dob' => '2007-06-18',
            'gender' => 'male',
            'status' => StudentStatus::Registered,
            'kind' => StudentKind::Institute,
            'registered_by' => $this->admin->id,
            'registered_at' => now(),
        ]);

        $this->qrService = app(QrService::class);
    }

    public function test_reissue_creates_next_version_and_permanently_revokes_old_card(): void
    {
        // 1. Initial card v1 issue
        $v1 = $this->qrService->generateToken($this->student, $this->admin);
        $v1Token = $v1['token'];
        $v1Payload = $v1['payload'];

        $this->assertSame(1, $v1Token->version);
        $this->assertTrue($v1Token->is_active);
        $this->assertNull($v1Token->revoked_at);

        // 2. Reissue due to lost card
        $reason = 'Reported lost card at campus cafeteria';
        $v2 = $this->qrService->reissueToken($this->student, $reason, $this->admin);
        $v2Token = $v2['token'];
        $v2Payload = $v2['payload'];

        // 3. Verify v2 token properties
        $this->assertSame(2, $v2Token->version);
        $this->assertTrue($v2Token->is_active);
        $this->assertNull($v2Token->revoked_at);
        $this->assertSame($this->admin->id, $v2Token->issued_by);
        $this->assertNotEquals($v1Payload, $v2Payload);

        // 4. Verify old v1 token was revoked immediately
        $v1Token->refresh();
        $this->assertFalse($v1Token->is_active);
        $this->assertNotNull($v1Token->revoked_at);
        $this->assertSame($this->admin->id, $v1Token->revoked_by);
        $this->assertSame($reason, $v1Token->revocation_reason);

        // 5. Verify only 1 active token exists for student
        $activeTokensCount = StudentToken::where('student_id', $this->student->id)
            ->where('is_active', true)
            ->count();
        $this->assertSame(1, $activeTokensCount);
    }

    public function test_old_qr_payload_stops_working_immediately_upon_reissue(): void
    {
        // Issue v1
        $v1 = $this->qrService->generateToken($this->student, $this->admin);
        $v1Payload = $v1['payload'];

        // Confirm v1 works initially
        $resolved = $this->qrService->resolveStudentFromPayload($v1Payload, $this->institution->id);
        $this->assertNotNull($resolved);
        $this->assertSame($this->student->id, $resolved->id);

        $validation1 = $this->qrService->validatePayload($v1Payload, $this->institution->id);
        $this->assertSame('active', $validation1['status']);

        // Reissue lost card
        $reason = 'Student lost wallet with ID card';
        $v2 = $this->qrService->reissueToken($this->student, $reason, $this->admin);
        $v2Payload = $v2['payload'];

        // Scans of the old v1 card now immediately fail (§7.3)
        $oldResolved = $this->qrService->resolveStudentFromPayload($v1Payload, $this->institution->id);
        $this->assertNull($oldResolved);

        $oldValidation = $this->qrService->validatePayload($v1Payload, $this->institution->id);
        $this->assertSame('revoked', $oldValidation['status']);
        $this->assertStringContainsString($reason, $oldValidation['message']);

        // Scans of the new v2 card succeed
        $newResolved = $this->qrService->resolveStudentFromPayload($v2Payload, $this->institution->id);
        $this->assertNotNull($newResolved);
        $this->assertSame($this->student->id, $newResolved->id);

        $newValidation = $this->qrService->validatePayload($v2Payload, $this->institution->id);
        $this->assertSame('active', $newValidation['status']);
    }

    public function test_audit_logs_recorded_for_card_revocation_and_reissuance(): void
    {
        $v1 = $this->qrService->generateToken($this->student, $this->admin);
        $reason = 'Lost during commute';

        $this->qrService->reissueToken($this->student, $reason, $this->admin);

        // Verify revocation audit log
        $revokeActivity = Activity::where('event', 'student.token_revoked')->latest('id')->first();
        $this->assertNotNull($revokeActivity);
        $this->assertSame($this->student->id, $revokeActivity->subject_id);
        $this->assertSame($this->admin->id, $revokeActivity->causer_id);
        $this->assertStringContainsString($reason, (string) $revokeActivity->description);
        $this->assertSame(1, $revokeActivity->properties['version']);

        // Verify reissue audit log
        $reissueActivity = Activity::where('event', 'student.token_reissued')->latest('id')->first();
        $this->assertNotNull($reissueActivity);
        $this->assertSame($this->student->id, $reissueActivity->subject_id);
        $this->assertSame($this->admin->id, $reissueActivity->causer_id);
        $this->assertStringContainsString($reason, (string) $reissueActivity->description);
        $this->assertSame(2, $reissueActivity->properties['version']);
    }

    public function test_standalone_token_revocation_deactivates_card_without_replacement(): void
    {
        $v1 = $this->qrService->generateToken($this->student, $this->admin);
        $v1Payload = $v1['payload'];

        $reason = 'Card confiscated due to misconduct';
        $revoked = $this->qrService->revokeActiveToken($this->student, $reason, $this->admin);

        $this->assertTrue($revoked);
        $this->assertNull($this->qrService->getActiveToken($this->student));

        // Scanner fails
        $this->assertNull($this->qrService->resolveStudentFromPayload($v1Payload, $this->institution->id));
        $val = $this->qrService->validatePayload($v1Payload, $this->institution->id);
        $this->assertSame('revoked', $val['status']);
        $this->assertStringContainsString($reason, $val['message']);
    }

    public function test_admin_can_reissue_card_via_http_endpoint(): void
    {
        $this->qrService->generateToken($this->student, $this->admin);

        $response = $this->actingAs($this->admin)->post(route('admin.students.id-card.reissue', $this->student), [
            'reason' => 'Reported lost card by parent',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $activeToken = $this->qrService->getActiveToken($this->student);
        $this->assertNotNull($activeToken);
        $this->assertSame(2, $activeToken->version);
    }

    public function test_admin_can_reissue_card_via_json_request(): void
    {
        $this->qrService->generateToken($this->student, $this->admin);

        $response = $this->actingAs($this->admin)->postJson(route('admin.students.id-card.reissue', $this->student), [
            'reason' => 'Lost card API integration',
        ]);

        $response->assertOk();
        $response->assertJson([
            'success' => true,
            'version' => 2,
        ]);
    }

    public function test_admin_can_revoke_card_via_http_endpoint(): void
    {
        $this->qrService->generateToken($this->student, $this->admin);

        $response = $this->actingAs($this->admin)->post(route('admin.students.id-card.revoke', $this->student), [
            'reason' => 'Card revoked via administrative panel',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $this->assertNull($this->qrService->getActiveToken($this->student));
    }

    public function test_unauthorized_user_cannot_reissue_or_revoke_card(): void
    {
        $this->qrService->generateToken($this->student, $this->admin);

        $studentUser = User::factory()->create([
            'institution_id' => $this->institution->id,
            'status' => 'active',
            'two_factor_secret' => 'secret123',
            'two_factor_confirmed_at' => now(),
        ]);
        $studentUser->assignRole(RoleName::Student->value);

        // Student tries to reissue card
        $response = $this->actingAs($studentUser)->post(route('admin.students.id-card.reissue', $this->student), [
            'reason' => 'Self reissue attempt',
        ]);
        $response->assertForbidden();

        // Student tries to revoke card
        $responseRevoke = $this->actingAs($studentUser)->post(route('admin.students.id-card.revoke', $this->student), [
            'reason' => 'Self revoke attempt',
        ]);
        $responseRevoke->assertForbidden();
    }

    public function test_cross_institution_admin_cannot_reissue_card(): void
    {
        $this->qrService->generateToken($this->student, $this->admin);

        $otherInstitution = Institution::create([
            'name' => 'Foreign Academy',
            'slug' => 'foreign-academy',
            'code' => 'FA',
            'type' => 'institute',
            'is_active' => true,
        ]);

        $foreignAdmin = User::factory()->create([
            'institution_id' => $otherInstitution->id,
            'status' => 'active',
            'two_factor_secret' => 'secret123',
            'two_factor_confirmed_at' => now(),
        ]);
        $foreignAdmin->assignRole(RoleName::Admin->value);

        $response = $this->actingAs($foreignAdmin)->post(route('admin.students.id-card.reissue', $this->student), [
            'reason' => 'Cross-institution attack',
        ]);
        $response->assertForbidden();
    }

    public function test_livewire_reissue_modal_workflow(): void
    {
        // 1. Initial card
        $this->qrService->generateToken($this->student, $this->admin);

        Livewire::actingAs($this->admin)
            ->test(StudentRegistrationManager::class)
            ->call('viewStudent', $this->student->id)
            ->assertSee('Active Card v1')
            ->assertSee('Report Lost & Reissue (§7.3)')
            ->call('openReissueModal', $this->student->id, 'reissue')
            ->assertSet('showReissueModal', true)
            ->assertSet('reissueAction', 'reissue')
            ->set('reissueReason', 'Lost badge on school bus')
            ->call('confirmReissue')
            ->assertSet('showReissueModal', false)
            ->assertSee('Active Card v2')
            ->assertSee('Lost badge on school bus');

        // Confirm DB state
        $this->student->refresh();
        $this->assertSame(2, $this->student->activeToken->version);
    }

    public function test_livewire_revoke_modal_workflow(): void
    {
        // 1. Initial card
        $this->qrService->generateToken($this->student, $this->admin);

        Livewire::actingAs($this->admin)
            ->test(StudentRegistrationManager::class)
            ->call('viewStudent', $this->student->id)
            ->assertSee('Revoke Card')
            ->call('openReissueModal', $this->student->id, 'revoke')
            ->assertSet('showReissueModal', true)
            ->assertSet('reissueAction', 'revoke')
            ->set('reissueReason', 'Student suspended pending disciplinary hearing')
            ->call('confirmReissue')
            ->assertSet('showReissueModal', false)
            ->assertSee('No active QR card issued')
            ->assertSee('Student suspended pending disciplinary hearing');

        // Confirm DB state
        $this->student->refresh();
        $this->assertNull($this->student->activeToken);
    }
}
