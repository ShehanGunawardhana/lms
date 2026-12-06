<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AnnouncementScope;
use App\Enums\ClassKind;
use App\Enums\EnrollmentStatus;
use App\Enums\RoleName;
use App\Enums\StudentKind;
use App\Enums\StudentStatus;
use App\Livewire\Admin\AnnouncementManager;
use App\Livewire\Shared\AnnouncementBoard;
use App\Models\Announcement;
use App\Models\Batch;
use App\Models\Enrollment;
use App\Models\Guardian;
use App\Models\Institution;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use App\Notifications\GenericPortalNotification;
use App\Services\InstitutionContext;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class AnnouncementsTest extends TestCase
{
    use RefreshDatabase;

    private Institution $institution;

    private Institution $otherInstitution;

    private User $admin;

    private User $otherInstAdmin;

    private User $physicsLecturer;

    private User $nurseryTeacher;

    private User $physicsStudentUser;

    private User $chemistryStudentUser;

    private User $physicsParentUser;

    private User $nurseryParentUser;

    private User $suspendedUser;

    private User $otherInstStudentUser;

    private Student $physicsStudent;

    private Student $chemistryStudent;

    private Student $nurseryChild;

    private Batch $scienceBatch;

    private SchoolClass $physicsClass;

    private SchoolClass $chemistryClass;

    private SchoolClass $nurseryClass;

    protected function setUp(): void
    {
        parent::setUp();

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
            'name' => 'Horizon Academy',
            'slug' => 'horizon-academy',
            'type' => 'institute',
            'timezone' => 'UTC',
            'is_active' => true,
        ]);

        $this->admin = $this->makeUser($this->institution->id, RoleName::Admin, 'Admin User', with2fa: true);
        $this->otherInstAdmin = $this->makeUser($this->otherInstitution->id, RoleName::Admin, 'Horizon Admin', with2fa: true);

        $this->physicsLecturer = $this->makeUser($this->institution->id, RoleName::Teacher, 'Dr. Physics');
        $this->nurseryTeacher = $this->makeUser($this->institution->id, RoleName::Teacher, 'Ms. Nursery');

        $this->physicsStudentUser = $this->makeUser($this->institution->id, RoleName::Student, 'Ada Physics');
        $this->chemistryStudentUser = $this->makeUser($this->institution->id, RoleName::Student, 'Alan Chemistry');
        $this->physicsParentUser = $this->makeUser($this->institution->id, RoleName::Parent, 'Mrs. PhysicsParent');
        $this->nurseryParentUser = $this->makeUser($this->institution->id, RoleName::Parent, 'Mrs. NurseryParent');

        $this->suspendedUser = $this->makeUser($this->institution->id, RoleName::Student, 'Suspended Student', status: 'suspended');
        $this->otherInstStudentUser = $this->makeUser($this->otherInstitution->id, RoleName::Student, 'Foreign Student');

        $this->physicsStudent = Student::create([
            'institution_id' => $this->institution->id,
            'user_id' => $this->physicsStudentUser->id,
            'student_code' => 'ASI-26-01001',
            'first_name' => 'Ada',
            'last_name' => 'Physics',
            'dob' => '2007-04-12',
            'status' => StudentStatus::Active,
            'kind' => StudentKind::Institute,
        ]);

        $this->chemistryStudent = Student::create([
            'institution_id' => $this->institution->id,
            'user_id' => $this->chemistryStudentUser->id,
            'student_code' => 'ASI-26-01002',
            'first_name' => 'Alan',
            'last_name' => 'Chemistry',
            'dob' => '2007-05-12',
            'status' => StudentStatus::Active,
            'kind' => StudentKind::Institute,
        ]);

        $this->nurseryChild = Student::create([
            'institution_id' => $this->institution->id,
            'student_code' => 'NUR-26-01003',
            'first_name' => 'Leo',
            'last_name' => 'Nursery',
            'dob' => '2021-01-01',
            'status' => StudentStatus::Active,
            'kind' => StudentKind::Nursery,
        ]);

        $physicsGuardian = Guardian::create([
            'institution_id' => $this->institution->id,
            'user_id' => $this->physicsParentUser->id,
            'relationship' => 'mother',
        ]);
        $physicsGuardian->students()->attach($this->physicsStudent->id, [
            'institution_id' => $this->institution->id,
            'relationship' => 'mother',
            'is_primary' => true,
        ]);

        $nurseryGuardian = Guardian::create([
            'institution_id' => $this->institution->id,
            'user_id' => $this->nurseryParentUser->id,
            'relationship' => 'mother',
        ]);
        $nurseryGuardian->students()->attach($this->nurseryChild->id, [
            'institution_id' => $this->institution->id,
            'relationship' => 'mother',
            'is_primary' => true,
        ]);

        $this->scienceBatch = Batch::create([
            'institution_id' => $this->institution->id,
            'name' => '2026 A/L Science Stream',
            'code' => 'SCI-26',
            'kind' => 'batch',
            'status' => 'active',
        ]);

        $this->physicsClass = SchoolClass::create([
            'institution_id' => $this->institution->id,
            'batch_id' => $this->scienceBatch->id,
            'teacher_id' => $this->physicsLecturer->id,
            'title' => 'AL Physics 2026',
            'subject' => 'Physics',
            'kind' => ClassKind::InstituteClass,
            'fee_amount' => 4000.00,
            'status' => 'active',
        ]);

        $this->chemistryClass = SchoolClass::create([
            'institution_id' => $this->institution->id,
            'batch_id' => $this->scienceBatch->id,
            'teacher_id' => $this->physicsLecturer->id,
            'title' => 'AL Chemistry 2026',
            'subject' => 'Chemistry',
            'kind' => ClassKind::InstituteClass,
            'fee_amount' => 4000.00,
            'status' => 'active',
        ]);

        $this->nurseryClass = SchoolClass::create([
            'institution_id' => $this->institution->id,
            'teacher_id' => $this->nurseryTeacher->id,
            'title' => 'Little Stars Nursery',
            'subject' => 'Early Learning',
            'kind' => ClassKind::NurseryGroup,
            'fee_amount' => 2500.00,
            'status' => 'active',
        ]);

        Enrollment::create([
            'institution_id' => $this->institution->id,
            'student_id' => $this->physicsStudent->id,
            'class_id' => $this->physicsClass->id,
            'status' => EnrollmentStatus::Active->value,
            'source' => 'manual',
            'enrolled_at' => '2026-10-01 00:00:00',
        ]);

        Enrollment::create([
            'institution_id' => $this->institution->id,
            'student_id' => $this->chemistryStudent->id,
            'class_id' => $this->chemistryClass->id,
            'status' => EnrollmentStatus::Active->value,
            'source' => 'manual',
            'enrolled_at' => '2026-10-01 00:00:00',
        ]);

        Enrollment::create([
            'institution_id' => $this->institution->id,
            'student_id' => $this->nurseryChild->id,
            'class_id' => $this->nurseryClass->id,
            'status' => EnrollmentStatus::Active->value,
            'source' => 'manual',
            'enrolled_at' => '2026-10-01 00:00:00',
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_rbac_and_cross_class_or_cross_institution_boundaries_for_announcements(): void
    {
        $this->actingAs($this->admin)->get(route('admin.announcements'))->assertOk();
        $this->actingAs($this->physicsLecturer)->get(route('admin.announcements'))->assertOk();

        foreach ([$this->physicsStudentUser, $this->physicsParentUser] as $nonPublisher) {
            $this->actingAs($nonPublisher)
                ->get(route('admin.announcements'))
                ->assertForbidden();

            $this->actingAs($nonPublisher)
                ->get(route('announcements.index'))
                ->assertOk();
        }

        // Teacher cannot publish 'everyone' or 'group' announcements or target another teacher's class
        Livewire::actingAs($this->physicsLecturer)
            ->test(AnnouncementManager::class)
            ->set('scope', AnnouncementScope::Everyone->value)
            ->set('title', 'Forbidden Everyone')
            ->set('body', 'Should fail')
            ->call('createAnnouncement')
            ->assertForbidden();

        Livewire::actingAs($this->physicsLecturer)
            ->test(AnnouncementManager::class)
            ->set('scope', AnnouncementScope::ClassTarget->value)
            ->set('classId', $this->nurseryClass->id)
            ->set('title', 'Forbidden Other Teacher Class')
            ->set('body', 'Should fail')
            ->call('createAnnouncement')
            ->assertForbidden();

        // Cross-institution admin cannot create or delete Apex announcements
        Livewire::actingAs($this->otherInstAdmin)
            ->test(AnnouncementManager::class)
            ->set('scope', AnnouncementScope::ClassTarget->value)
            ->set('classId', $this->physicsClass->id)
            ->set('title', 'Foreign Class Hack')
            ->set('body', 'Should fail')
            ->call('createAnnouncement');

        $this->assertDatabaseMissing('announcements', ['title' => 'Foreign Class Hack']);
    }

    public function test_announcements_to_everyone_class_and_group_notify_and_filter_exact_audiences(): void
    {
        Notification::fake();

        // 1. Institution-wide Everyone announcement
        Livewire::actingAs($this->admin)
            ->test(AnnouncementManager::class)
            ->call('openCreateModal')
            ->set('scope', AnnouncementScope::Everyone->value)
            ->set('title', 'Annual Prize Giving')
            ->set('body', "Join us Friday!\n<script>alert('xss')</script>")
            ->set('isPinned', true)
            ->call('createAnnouncement')
            ->assertHasNoErrors();

        Notification::assertSentTo($this->physicsLecturer, GenericPortalNotification::class, fn ($n) => $n->eventType === 'announcement');
        Notification::assertSentTo($this->physicsStudentUser, GenericPortalNotification::class, fn ($n) => $n->eventType === 'announcement');
        Notification::assertSentTo($this->nurseryParentUser, GenericPortalNotification::class, fn ($n) => $n->eventType === 'announcement');
        Notification::assertNotSentTo($this->suspendedUser, GenericPortalNotification::class);
        Notification::assertNotSentTo($this->otherInstStudentUser, GenericPortalNotification::class);

        // 2. Class-specific announcement (Physics Lecturer -> AL Physics 2026)
        Notification::fake();
        Livewire::actingAs($this->physicsLecturer)
            ->test(AnnouncementManager::class)
            ->call('openCreateModal')
            ->set('scope', AnnouncementScope::ClassTarget->value)
            ->set('classId', $this->physicsClass->id)
            ->set('title', 'Physics Practical Room Change')
            ->set('body', 'Move to Lab B')
            ->call('createAnnouncement')
            ->assertHasNoErrors();

        Notification::assertSentTo($this->physicsStudentUser, GenericPortalNotification::class, fn ($n) => str_contains($n->title, 'Physics Practical Room Change'));
        Notification::assertSentTo($this->physicsParentUser, GenericPortalNotification::class, fn ($n) => str_contains($n->title, 'Physics Practical Room Change'));
        Notification::assertNotSentTo($this->chemistryStudentUser, GenericPortalNotification::class);
        Notification::assertNotSentTo($this->nurseryParentUser, GenericPortalNotification::class);

        // 3. Academic Batch / Group announcement (2026 A/L Science Stream -> both Physics & Chemistry, NOT Nursery)
        Notification::fake();
        Livewire::actingAs($this->admin)
            ->test(AnnouncementManager::class)
            ->call('openCreateModal')
            ->set('scope', AnnouncementScope::Group->value)
            ->set('groupMode', 'batch')
            ->set('batchId', $this->scienceBatch->id)
            ->set('title', 'Science Stream Seminar')
            ->set('body', 'Mandatory orientation')
            ->call('createAnnouncement')
            ->assertHasNoErrors();

        Notification::assertSentTo($this->physicsStudentUser, GenericPortalNotification::class, fn ($n) => str_contains($n->title, 'Science Stream Seminar'));
        Notification::assertSentTo($this->chemistryStudentUser, GenericPortalNotification::class, fn ($n) => str_contains($n->title, 'Science Stream Seminar'));
        Notification::assertNotSentTo($this->nurseryParentUser, GenericPortalNotification::class);

        // 4. Named Target Group announcement (Nursery Families -> Nursery Parent & Teacher, NOT Institute Chemistry student)
        Notification::fake();
        Livewire::actingAs($this->admin)
            ->test(AnnouncementManager::class)
            ->call('openCreateModal')
            ->set('scope', AnnouncementScope::Group->value)
            ->set('groupMode', 'named')
            ->set('targetGroup', 'nursery')
            ->set('title', 'Nursery Sports Morning')
            ->set('body', 'Bring water bottles')
            ->call('createAnnouncement')
            ->assertHasNoErrors();

        Notification::assertSentTo($this->nurseryParentUser, GenericPortalNotification::class, fn ($n) => str_contains($n->title, 'Nursery Sports Morning'));
        Notification::assertSentTo($this->nurseryTeacher, GenericPortalNotification::class, fn ($n) => str_contains($n->title, 'Nursery Sports Morning'));
        Notification::assertNotSentTo($this->chemistryStudentUser, GenericPortalNotification::class);

        // Board isolation & XSS escaping check
        Livewire::actingAs($this->chemistryStudentUser)
            ->test(AnnouncementBoard::class)
            ->assertSee('Annual Prize Giving')
            ->assertDontSee("<script>alert('xss')</script>", false)
            ->assertSee('Science Stream Seminar')
            ->assertDontSee('Physics Practical Room Change')
            ->assertDontSee('Nursery Sports Morning');

        Livewire::actingAs($this->nurseryParentUser)
            ->test(AnnouncementBoard::class)
            ->assertSee('Annual Prize Giving')
            ->assertSee('Nursery Sports Morning')
            ->assertDontSee('Physics Practical Room Change')
            ->assertDontSee('Science Stream Seminar');
    }

    public function test_scheduled_announcement_dispatch_command_and_soft_delete(): void
    {
        Notification::fake();
        Carbon::setTestNow(Carbon::parse('2026-12-06 10:00:00', 'UTC'));

        Livewire::actingAs($this->admin)
            ->test(AnnouncementManager::class)
            ->call('openCreateModal')
            ->set('scope', AnnouncementScope::ClassTarget->value)
            ->set('classId', $this->physicsClass->id)
            ->set('title', 'Future Exam Schedule')
            ->set('body', 'Released at 12:00')
            ->set('publishAt', '2026-12-06T12:00')
            ->call('createAnnouncement')
            ->assertHasNoErrors();

        /** @var Announcement $scheduled */
        $scheduled = Announcement::where('title', 'Future Exam Schedule')->firstOrFail();
        $this->assertNull($scheduled->sent_at);
        Notification::assertNothingSent();

        // Not visible on board before publish_at
        Livewire::actingAs($this->physicsStudentUser)
            ->test(AnnouncementBoard::class)
            ->assertDontSee('Future Exam Schedule');

        // Advance time past publish_at and run scheduled command
        Carbon::setTestNow(Carbon::parse('2026-12-06 12:05:00', 'UTC'));

        $this->artisan('announcements:dispatch-scheduled')
            ->assertSuccessful();

        $scheduled->refresh();
        $this->assertNotNull($scheduled->sent_at);
        $this->assertGreaterThanOrEqual(2, $scheduled->recipients_count);
        Notification::assertSentTo($this->physicsStudentUser, GenericPortalNotification::class, fn ($n) => str_contains($n->title, 'Future Exam Schedule'));

        // Idempotent second run
        Notification::fake();
        $this->artisan('announcements:dispatch-scheduled')->assertSuccessful();
        Notification::assertNothingSent();

        // Visible on student board now
        Livewire::actingAs($this->physicsStudentUser)
            ->test(AnnouncementBoard::class)
            ->assertSee('Future Exam Schedule');

        // Soft delete
        Livewire::actingAs($this->admin)
            ->test(AnnouncementManager::class)
            ->call('deleteAnnouncement', $scheduled->id);

        $this->assertSoftDeleted('announcements', ['id' => $scheduled->id]);
        $this->assertTrue(Activity::query()->where('event', 'announcement.deleted')->exists());

        // Schedule entry exists
        $events = collect(app(Schedule::class)->events())
            ->filter(fn ($event): bool => str_contains((string) $event->command, 'announcements:dispatch-scheduled'));
        $this->assertGreaterThanOrEqual(1, $events->count());
    }

    private function makeUser(
        int $institutionId,
        RoleName $role,
        string $name,
        bool $with2fa = false,
        string $status = 'active',
    ): User {
        $user = User::create([
            'institution_id' => $institutionId,
            'name' => $name,
            'email' => Str::slug($name).'-'.Str::lower(Str::random(5)).'@example.com',
            'password' => bcrypt('password'),
            'status' => $status,
            'email_verified_at' => now(),
        ]);

        if ($with2fa) {
            $user->forceFill([
                'two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'),
                'two_factor_recovery_codes' => encrypt(json_encode(['code1'])),
                'two_factor_confirmed_at' => now(),
            ])->save();
        }

        $user->assignRole($role->value);

        return $user;
    }
}
