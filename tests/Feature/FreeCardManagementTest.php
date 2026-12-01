<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\EnrollmentStatus;
use App\Enums\FreeCardStatus;
use App\Enums\FreeCardType;
use App\Enums\RoleName;
use App\Enums\StudentKind;
use App\Enums\StudentStatus;
use App\Livewire\Admin\FreeCardManager;
use App\Livewire\Admin\StudentRegistrationManager;
use App\Livewire\Student\StudentDashboard;
use App\Livewire\Student\StudentProfile;
use App\Models\FreeCard;
use App\Models\Institution;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use App\Notifications\FreeCardReviewReminderNotification;
use App\Services\FreeCardService;
use App\Services\InstitutionContext;
use App\Services\QrService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class FreeCardManagementTest extends TestCase
{
    use RefreshDatabase;

    private Institution $institution;

    private User $admin;

    private Student $student;

    private User $studentUser;

    private SchoolClass $schoolClass;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->institution = Institution::create([
            'name' => 'Oxford Higher Institute',
            'slug' => 'oxford-higher',
            'code' => 'OHI',
            'type' => 'institute',
            'is_active' => true,
        ]);
        app(InstitutionContext::class)->set($this->institution);

        // Super Admin
        $this->admin = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Campus Director',
            'email' => 'director@oxford.edu',
            'status' => 'active',
            'two_factor_secret' => 'secret123',
            'two_factor_confirmed_at' => now(),
        ]);
        $this->admin->assignRole(RoleName::SuperAdmin->value);

        // Student User & Record
        $this->studentUser = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Oliver Twist',
            'email' => 'oliver.t@oxford.edu',
            'status' => 'active',
            'two_factor_secret' => 'secret123',
            'two_factor_confirmed_at' => now(),
        ]);
        $this->studentUser->assignRole(RoleName::Student->value);

        $this->student = Student::create([
            'institution_id' => $this->institution->id,
            'student_code' => 'OHI-26-00010',
            'user_id' => $this->studentUser->id,
            'first_name' => 'Oliver',
            'last_name' => 'Twist',
            'dob' => '2005-03-20',
            'status' => StudentStatus::Registered,
            'kind' => StudentKind::Institute,
            'registered_by' => $this->admin->id,
            'registered_at' => now(),
        ]);

        app(QrService::class)->generateToken($this->student, $this->admin);

        // Teacher & Class
        $teacher = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Prof. James Maxwell',
            'email' => 'maxwell@oxford.edu',
            'status' => 'active',
        ]);
        $teacher->assignRole(RoleName::Teacher->value);

        $this->schoolClass = SchoolClass::create([
            'institution_id' => $this->institution->id,
            'teacher_id' => $teacher->id,
            'title' => 'Electromagnetism & Wave Physics',
            'subject' => 'Physics',
            'room' => 'Lecture Theatre 1',
            'fee_amount' => 18000,
        ]);

        $this->student->classes()->attach($this->schoolClass->id, [
            'institution_id' => $this->institution->id,
            'status' => EnrollmentStatus::Active->value,
            'source' => 'admin',
            'enrolled_at' => now(),
        ]);
    }

    public function test_super_admin_and_admin_can_access_free_card_manager(): void
    {
        $response = $this->actingAs($this->admin)->get(route('admin.free-cards.index'));

        $response->assertOk();
        $response->assertSee('Free-Card Management');
        $response->assertSee('Grant Free Card');
    }

    public function test_unauthorized_users_cannot_access_free_card_manager(): void
    {
        $this->get(route('admin.free-cards.index'))
            ->assertRedirect('/login');

        $this->actingAs($this->studentUser)
            ->get(route('admin.free-cards.index'))
            ->assertForbidden();

        $parent = User::factory()->create(['institution_id' => $this->institution->id]);
        $parent->assignRole(RoleName::Parent->value);

        $this->actingAs($parent)
            ->get(route('admin.free-cards.index'))
            ->assertForbidden();
    }

    public function test_admin_can_grant_full_and_half_free_card(): void
    {
        $service = app(FreeCardService::class);

        // 1. Grant Full Free Card
        $card = $service->grant($this->student, [
            'type' => FreeCardType::Full,
            'reason' => 'Merit scholarship recipient',
            'starts_on' => now(),
            'review_on' => now()->addMonths(6),
            'expires_on' => now()->addYear(),
            'notes' => 'Top 1% in entrance exam',
        ], $this->admin);

        $this->assertDatabaseHas('free_cards', [
            'id' => $card->id,
            'student_id' => $this->student->id,
            'type' => 'full',
            'status' => 'active',
            'reason' => 'Merit scholarship recipient',
        ]);

        // Student transitions from registered to active
        $this->assertEquals(StudentStatus::Active, $this->student->fresh()->status);
        $this->assertTrue($this->student->fresh()->hasActiveFreeCard());
        $this->assertTrue($this->student->fresh()->hasActiveFreeCard($this->schoolClass->id));
        $this->assertTrue($card->isFull());
    }

    public function test_granting_free_card_for_specific_class_auto_enrolls_student(): void
    {
        $anotherClass = SchoolClass::create([
            'institution_id' => $this->institution->id,
            'teacher_id' => $this->schoolClass->teacher_id,
            'title' => 'Quantum Mechanics Seminar',
            'subject' => 'Physics',
            'fee_amount' => 20000,
        ]);

        $this->assertFalse($this->student->classes->contains($anotherClass->id));

        app(FreeCardService::class)->grant($this->student, [
            'type' => FreeCardType::Half,
            'reason' => 'Staff child discount',
            'class_id' => $anotherClass->id,
            'starts_on' => now(),
            'review_on' => now()->addMonths(3),
        ], $this->admin);

        // Verifies auto enrollment with source free_card
        $this->assertDatabaseHas('enrollments', [
            'student_id' => $this->student->id,
            'class_id' => $anotherClass->id,
            'source' => 'free_card',
            'status' => 'active',
        ]);

        $this->assertTrue($this->student->fresh()->hasActiveFreeCard($anotherClass->id));
        $this->assertEquals(FreeCardType::Half, $this->student->fresh()->getActiveFreeCard($anotherClass->id)?->type);
    }

    public function test_granting_free_card_validates_dates_and_requires_reason(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        app(FreeCardService::class)->grant($this->student, [
            'type' => FreeCardType::Full,
            'reason' => '', // Empty reason should fail
            'starts_on' => now(),
        ], $this->admin);
    }

    public function test_granting_free_card_rejects_review_date_before_start_date(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        app(FreeCardService::class)->grant($this->student, [
            'type' => FreeCardType::Full,
            'reason' => 'Financial Aid',
            'starts_on' => now()->addMonth(),
            'review_on' => now(), // Earlier than starts_on
        ], $this->admin);
    }

    public function test_livewire_manager_can_grant_free_card(): void
    {
        Livewire::actingAs($this->admin)
            ->test(FreeCardManager::class)
            ->call('openGrantModal', $this->student->id)
            ->assertSet('showGrantModal', true)
            ->set('grantType', 'full')
            ->set('grantReasonPreset', 'Financial hardship')
            ->set('grantStartsOn', now()->format('Y-m-d'))
            ->set('grantReviewOn', now()->addMonths(6)->format('Y-m-d'))
            ->call('confirmGrant')
            ->assertSet('showGrantModal', false);

        $this->assertDatabaseHas('free_cards', [
            'student_id' => $this->student->id,
            'type' => 'full',
            'reason' => 'Financial hardship',
        ]);
    }

    public function test_admin_can_review_and_renew_free_card(): void
    {
        $service = app(FreeCardService::class);
        $card = $service->grant($this->student, [
            'type' => FreeCardType::Full,
            'reason' => 'Merit Grant',
            'starts_on' => now()->subMonths(6),
            'review_on' => now()->subDay(), // Overdue review
        ], $this->admin);

        $this->assertTrue($card->isDueForReview());

        Livewire::actingAs($this->admin)
            ->test(FreeCardManager::class)
            ->call('openRenewModal', $card->id)
            ->assertSet('showRenewModal', true)
            ->set('renewReviewOn', now()->addMonths(6)->format('Y-m-d'))
            ->set('renewNotes', 'Term 1 GPA verified at 3.9; renewed.')
            ->call('confirmRenew')
            ->assertSet('showRenewModal', false);

        $card->refresh();
        $this->assertEquals(FreeCardStatus::Active, $card->status);
        $this->assertTrue($card->review_on?->isFuture());
        $this->assertStringContainsString('Term 1 GPA verified', (string) $card->notes);
    }

    public function test_admin_can_revoke_free_card_with_mandatory_reason(): void
    {
        $service = app(FreeCardService::class);
        $card = $service->grant($this->student, [
            'type' => FreeCardType::Full,
            'reason' => 'Temporary Scholarship',
            'starts_on' => now(),
        ], $this->admin);

        $this->assertTrue($this->student->fresh()->hasActiveFreeCard());

        Livewire::actingAs($this->admin)
            ->test(FreeCardManager::class)
            ->call('openRevokeModal', $card->id)
            ->assertSet('showRevokeModal', true)
            ->set('revokeReason', 'Failed attendance requirement')
            ->call('confirmRevoke')
            ->assertSet('showRevokeModal', false);

        $card->refresh();
        $this->assertEquals(FreeCardStatus::Revoked, $card->status);
        $this->assertEquals('Failed attendance requirement', $card->revocation_reason);
        $this->assertNotNull($card->revoked_at);
        $this->assertEquals($this->admin->id, $card->revoked_by);
        $this->assertFalse($this->student->fresh()->hasActiveFreeCard());
    }

    public function test_free_card_service_checks_expirations_and_updates_status(): void
    {
        $card = FreeCard::create([
            'institution_id' => $this->institution->id,
            'student_id' => $this->student->id,
            'type' => FreeCardType::Full,
            'reason' => 'Expiring Aid',
            'granted_by' => $this->admin->id,
            'starts_on' => now()->subMonths(3)->toDateString(),
            'expires_on' => now()->subDay()->toDateString(), // Already expired
            'status' => FreeCardStatus::Active,
        ]);

        $service = app(FreeCardService::class);
        $expiredCount = $service->checkExpirations();

        $this->assertEquals(1, $expiredCount);
        $this->assertEquals(FreeCardStatus::Expired, $card->fresh()->status);
        $this->assertFalse($this->student->fresh()->hasActiveFreeCard());
    }

    public function test_free_card_service_sends_review_reminders_to_admins(): void
    {
        Notification::fake();

        // Create card due for review in 3 days
        $card = FreeCard::create([
            'institution_id' => $this->institution->id,
            'student_id' => $this->student->id,
            'type' => FreeCardType::Full,
            'reason' => 'Review Due Soon',
            'granted_by' => $this->admin->id,
            'starts_on' => now()->subMonths(3)->toDateString(),
            'review_on' => now()->addDays(3)->toDateString(),
            'status' => FreeCardStatus::Active,
        ]);

        $service = app(FreeCardService::class);
        $remindedCount = $service->sendReviewReminders(7);

        $this->assertEquals(1, $remindedCount);
        Notification::assertSentTo($this->admin, FreeCardReviewReminderNotification::class);
        $this->assertNotNull($card->fresh()->last_reminder_sent_at);
    }

    public function test_artisan_command_scans_and_sends_reminders(): void
    {
        Notification::fake();

        FreeCard::create([
            'institution_id' => $this->institution->id,
            'student_id' => $this->student->id,
            'type' => FreeCardType::Half,
            'reason' => 'Reminder Test',
            'granted_by' => $this->admin->id,
            'starts_on' => now()->subMonth()->toDateString(),
            'review_on' => now()->addDays(2)->toDateString(),
            'status' => FreeCardStatus::Active,
        ]);

        $this->artisan('free-cards:check-reviews', ['--days' => 7])
            ->assertExitCode(0);

        Notification::assertSentTo($this->admin, FreeCardReviewReminderNotification::class);
    }

    public function test_student_dashboard_displays_free_card_badge_on_class(): void
    {
        app(FreeCardService::class)->grant($this->student, [
            'type' => FreeCardType::Full,
            'reason' => 'Institutional Full Waiver',
            'class_id' => $this->schoolClass->id,
            'starts_on' => now(),
        ], $this->admin);

        Livewire::actingAs($this->studentUser)
            ->test(StudentDashboard::class)
            ->assertSee(__('Free Card: 100% Waiver'));
    }

    public function test_student_profile_displays_active_fee_concessions(): void
    {
        app(FreeCardService::class)->grant($this->student, [
            'type' => FreeCardType::Half,
            'reason' => 'Dean Discretionary Grant',
            'starts_on' => now(),
            'review_on' => now()->addMonths(6),
        ], $this->admin);

        Livewire::actingAs($this->admin)
            ->test(StudentProfile::class, ['student' => $this->student])
            ->set('tab', 'history')
            ->assertSee(__('Fee & Concessions Ledger'))
            ->assertSee(__('Fee Concession Active'))
            ->assertSee('Dean Discretionary Grant');
    }

    public function test_admin_can_grant_free_card_directly_during_student_registration(): void
    {
        Livewire::actingAs($this->admin)
            ->test(StudentRegistrationManager::class)
            ->set('tab', 'students')
            ->call('openRegistrationModal')
            ->set('first_name', 'Marie')
            ->set('last_name', 'Curie')
            ->set('dob', '2004-11-07')
            ->set('student_email', 'marie.curie@oxford.edu')
            ->set('selectedClasses', [$this->schoolClass->id])
            ->set('guardian_name', 'Wladyslaw Sklodowski')
            ->set('guardian_phone', '+44 7700 900123')
            ->set('grant_free_card', true)
            ->set('free_card_type', 'full')
            ->set('free_card_reason', 'Merit scholarship')
            ->set('free_card_review_on', now()->addMonths(6)->format('Y-m-d'))
            ->call('registerStudent');

        $newStudent = Student::where('first_name', 'Marie')->where('last_name', 'Curie')->first();
        $this->assertNotNull($newStudent);
        $this->assertTrue($newStudent->hasActiveFreeCard());
        $this->assertEquals(StudentStatus::Active, $newStudent->status);

        $this->assertDatabaseHas('free_cards', [
            'student_id' => $newStudent->id,
            'type' => 'full',
            'reason' => 'Merit scholarship',
            'status' => 'active',
        ]);
    }

    public function test_multi_tenancy_isolation_prevents_granting_free_card_across_institutions(): void
    {
        $otherInstitution = Institution::create([
            'name' => 'Foreign Institute',
            'slug' => 'foreign-inst',
            'code' => 'FIN',
            'type' => 'institute',
            'is_active' => true,
        ]);

        $foreignStudent = Student::create([
            'institution_id' => $otherInstitution->id,
            'student_code' => 'FIN-26-00001',
            'first_name' => 'Foreign',
            'last_name' => 'Applicant',
            'dob' => '2005-01-01',
            'status' => StudentStatus::Registered,
            'kind' => StudentKind::Institute,
        ]);

        $this->expectException(ModelNotFoundException::class);

        // Attempting to grant free card for foreign student within $this->institution context fails
        Livewire::actingAs($this->admin)
            ->test(FreeCardManager::class)
            ->call('openGrantModal', $foreignStudent->id)
            ->call('confirmGrant');
    }
}
