<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Contracts\SmsChannelInterface;
use App\Enums\ActivityStatus;
use App\Enums\AssignmentStatus;
use App\Enums\AssignmentSubmissionStatus;
use App\Enums\ClassKind;
use App\Enums\EnrollmentStatus;
use App\Enums\MaterialKind;
use App\Enums\MaterialVisibility;
use App\Enums\QuestionType;
use App\Enums\QuizAttemptStatus;
use App\Enums\QuizMode;
use App\Enums\QuizShowAnswersPolicy;
use App\Enums\QuizStatus;
use App\Enums\RoleName;
use App\Enums\StudentKind;
use App\Enums\StudentStatus;
use App\Livewire\Admin\ClassScheduleManager;
use App\Livewire\Teacher\ActivityManager;
use App\Livewire\Teacher\AssignmentManager;
use App\Livewire\Teacher\QuizBuilder;
use App\Models\Activity;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\ClassSession;
use App\Models\Enrollment;
use App\Models\Guardian;
use App\Models\Institution;
use App\Models\Question;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\QuizAttemptAnswer;
use App\Models\QuizQuestion;
use App\Models\SchoolClass;
use App\Models\Setting;
use App\Models\Student;
use App\Models\User;
use App\Notifications\GenericPortalNotification;
use App\Notifications\SessionCancelledNotification;
use App\Services\ChatThreadService;
use App\Services\InstitutionContext;
use App\Services\LearningMaterialService;
use App\Services\NotificationService;
use App\Services\QuizGrader;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Mockery;
use Tests\TestCase;

class SectionTwelveNotificationWiringTest extends TestCase
{
    use RefreshDatabase;

    private Institution $institution;

    private User $admin;

    private User $lecturer;

    private User $nurseryTeacher;

    private User $studentOneUser;

    private User $studentTwoUser;

    private User $parentOneUser;

    private User $nurseryParentUser;

    private Student $studentOne;

    private Student $studentTwo;

    private Student $nurseryChild;

    private SchoolClass $physicsClass;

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

        $this->admin = $this->makeUser(RoleName::Admin, 'Admin');
        $this->lecturer = $this->makeUser(RoleName::Teacher, 'Dr. Physics', '+94770001111');
        $this->nurseryTeacher = $this->makeUser(RoleName::Teacher, 'Ms. Clara');

        $this->studentOneUser = $this->makeUser(RoleName::Student, 'Ada Lovelace', '+94771112222');
        $this->studentTwoUser = $this->makeUser(RoleName::Student, 'Alan Turing');
        $this->parentOneUser = $this->makeUser(RoleName::Parent, 'Mrs. Lovelace', '+94772223333');
        $this->nurseryParentUser = $this->makeUser(RoleName::Parent, 'Mrs. Leo');

        $this->studentOne = Student::create([
            'institution_id' => $this->institution->id,
            'user_id' => $this->studentOneUser->id,
            'student_code' => 'ASI-26-00901',
            'first_name' => 'Ada',
            'last_name' => 'Lovelace',
            'dob' => '2007-04-12',
            'status' => StudentStatus::Active,
            'kind' => StudentKind::Institute,
        ]);

        $this->studentTwo = Student::create([
            'institution_id' => $this->institution->id,
            'user_id' => $this->studentTwoUser->id,
            'student_code' => 'ASI-26-00902',
            'first_name' => 'Alan',
            'last_name' => 'Turing',
            'dob' => '2007-06-23',
            'status' => StudentStatus::Active,
            'kind' => StudentKind::Institute,
        ]);

        $this->nurseryChild = Student::create([
            'institution_id' => $this->institution->id,
            'student_code' => 'NUR-26-00903',
            'first_name' => 'Leo',
            'last_name' => 'Fox',
            'dob' => '2021-02-14',
            'status' => StudentStatus::Active,
            'kind' => StudentKind::Nursery,
        ]);

        $guardianOne = Guardian::create([
            'institution_id' => $this->institution->id,
            'user_id' => $this->parentOneUser->id,
            'relationship' => 'mother',
        ]);
        $guardianOne->students()->attach($this->studentOne->id, [
            'institution_id' => $this->institution->id,
            'relationship' => 'mother',
            'is_primary' => true,
        ]);

        $guardianNursery = Guardian::create([
            'institution_id' => $this->institution->id,
            'user_id' => $this->nurseryParentUser->id,
            'relationship' => 'mother',
        ]);
        $guardianNursery->students()->attach($this->nurseryChild->id, [
            'institution_id' => $this->institution->id,
            'relationship' => 'mother',
            'is_primary' => true,
        ]);

        $this->physicsClass = SchoolClass::create([
            'institution_id' => $this->institution->id,
            'teacher_id' => $this->lecturer->id,
            'title' => 'AL Physics 2026',
            'subject' => 'Physics',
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

        // Ada is active; Alan is dropped (should NOT receive class notifications)
        Enrollment::create([
            'institution_id' => $this->institution->id,
            'student_id' => $this->studentOne->id,
            'class_id' => $this->physicsClass->id,
            'status' => EnrollmentStatus::Active->value,
            'source' => 'manual',
            'enrolled_at' => '2026-10-01 00:00:00',
        ]);
        Enrollment::create([
            'institution_id' => $this->institution->id,
            'student_id' => $this->studentTwo->id,
            'class_id' => $this->physicsClass->id,
            'status' => EnrollmentStatus::Dropped->value,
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

    public function test_new_material_activity_assignment_and_quiz_publish_trigger_activity_material_notifications(): void
    {
        Notification::fake();

        // 1. LearningMaterialService::create() notifies active student + guardian, not dropped student or lecturer
        app(LearningMaterialService::class)->create(
            actor: $this->lecturer,
            schoolClass: $this->physicsClass,
            data: [
                'title' => 'Kinematics Lecture Notes',
                'kind' => MaterialKind::Note->value,
                'content' => 'v = u + at',
                'visibility' => MaterialVisibility::Preview->value,
            ],
        );

        Notification::assertSentTo($this->studentOneUser, GenericPortalNotification::class, function (GenericPortalNotification $n): bool {
            return $n->eventType === 'activity_material' && str_contains($n->title, 'Kinematics Lecture Notes');
        });
        Notification::assertSentTo($this->parentOneUser, GenericPortalNotification::class, function (GenericPortalNotification $n): bool {
            return $n->eventType === 'activity_material' && str_contains($n->title, 'Kinematics Lecture Notes');
        });
        Notification::assertNotSentTo($this->studentTwoUser, GenericPortalNotification::class);
        Notification::assertNotSentTo($this->lecturer, GenericPortalNotification::class);

        // 2. ActivityManager::publishActivity() notifies nursery guardian
        $activity = Activity::create([
            'institution_id' => $this->institution->id,
            'class_id' => $this->nurseryClass->id,
            'created_by' => $this->nurseryTeacher->id,
            'title' => 'Finger Painting Fun',
            'instructions' => 'Paint a rainbow',
            'age_group' => '3-4',
            'publish_date' => now()->toDateString(),
            'status' => ActivityStatus::Draft,
        ]);

        Livewire::actingAs($this->nurseryTeacher)
            ->test(ActivityManager::class)
            ->call('publishActivity', $activity->id);

        Notification::assertSentTo($this->nurseryParentUser, GenericPortalNotification::class, function (GenericPortalNotification $n): bool {
            return $n->eventType === 'activity_material' && str_contains($n->title, 'Finger Painting Fun');
        });

        // 3. AssignmentManager::publishAssignment() notifies active student & guardian
        $assignment = Assignment::create([
            'institution_id' => $this->institution->id,
            'class_id' => $this->physicsClass->id,
            'created_by' => $this->lecturer->id,
            'title' => 'Projectile Motion Lab',
            'status' => AssignmentStatus::Draft,
            'allowed_file_types' => ['pdf'],
            'max_file_size_mb' => 10,
            'deadline' => now()->addDays(5),
            'allow_late' => true,
            'resubmission_limit' => 2,
            'total_marks' => 100,
        ]);

        Livewire::actingAs($this->lecturer)
            ->test(AssignmentManager::class)
            ->call('publishAssignment', $assignment->id);

        Notification::assertSentTo($this->studentOneUser, GenericPortalNotification::class, function (GenericPortalNotification $n): bool {
            return $n->eventType === 'activity_material' && str_contains($n->title, 'Projectile Motion Lab');
        });

        // 4. QuizBuilder::toggleStatus() notifies active student & guardian
        $question = Question::create([
            'institution_id' => $this->institution->id,
            'created_by' => $this->lecturer->id,
            'type' => QuestionType::ShortAnswer,
            'title' => 'Define acceleration',
            'question_text' => 'Define acceleration',
            'default_marks' => 5,
        ]);

        $quiz = Quiz::create([
            'institution_id' => $this->institution->id,
            'class_id' => $this->physicsClass->id,
            'created_by' => $this->lecturer->id,
            'title' => 'Vectors Checkpoint Quiz',
            'mode' => QuizMode::Standard,
            'status' => QuizStatus::Draft,
            'pass_percentage' => 50,
            'show_answers_policy' => QuizShowAnswersPolicy::AfterSubmission,
            'total_marks' => 5,
        ]);

        QuizQuestion::create([
            'quiz_id' => $quiz->id,
            'question_id' => $question->id,
            'order_position' => 1,
            'marks' => 5,
        ]);

        Livewire::actingAs($this->lecturer)
            ->test(QuizBuilder::class)
            ->call('toggleStatus', $quiz->id);

        Notification::assertSentTo($this->studentOneUser, GenericPortalNotification::class, function (GenericPortalNotification $n): bool {
            return $n->eventType === 'activity_material' && str_contains($n->title, 'Vectors Checkpoint Quiz');
        });
    }

    public function test_assignment_deadline_reminders_job_command_is_idempotent_and_scheduled(): void
    {
        Notification::fake();

        // Due in 12 hours (triggers reminder)
        $dueSoon = Assignment::create([
            'institution_id' => $this->institution->id,
            'class_id' => $this->physicsClass->id,
            'created_by' => $this->lecturer->id,
            'title' => 'Optics Essay Due Soon',
            'status' => AssignmentStatus::Published,
            'allowed_file_types' => ['pdf'],
            'max_file_size_mb' => 10,
            'deadline' => now()->addHours(12),
            'allow_late' => true,
            'resubmission_limit' => 2,
            'total_marks' => 50,
        ]);

        // Due in 8 hours, but studentOne already submitted -> NO reminder for this assignment
        $alreadySubmitted = Assignment::create([
            'institution_id' => $this->institution->id,
            'class_id' => $this->physicsClass->id,
            'created_by' => $this->lecturer->id,
            'title' => 'Already Submitted Paper',
            'status' => AssignmentStatus::Published,
            'allowed_file_types' => ['pdf'],
            'max_file_size_mb' => 10,
            'deadline' => now()->addHours(8),
            'allow_late' => true,
            'resubmission_limit' => 2,
            'total_marks' => 50,
        ]);

        AssignmentSubmission::create([
            'institution_id' => $this->institution->id,
            'assignment_id' => $alreadySubmitted->id,
            'student_id' => $this->studentOne->id,
            'submitted_by' => $this->studentOneUser->id,
            'status' => AssignmentSubmissionStatus::Submitted,
            'submitted_at' => now(),
            'version' => 1,
        ]);

        $this->artisan('assignments:send-deadline-reminders --hours=24')
            ->assertSuccessful();

        Notification::assertSentTo($this->studentOneUser, GenericPortalNotification::class, function (GenericPortalNotification $n) use ($dueSoon): bool {
            return $n->eventType === 'deadline_reminder' && ($n->data['assignment_id'] ?? null) === $dueSoon->id;
        });
        Notification::assertSentTo($this->parentOneUser, GenericPortalNotification::class, function (GenericPortalNotification $n) use ($dueSoon): bool {
            return $n->eventType === 'deadline_reminder' && ($n->data['assignment_id'] ?? null) === $dueSoon->id;
        });

        Notification::assertNotSentTo($this->studentOneUser, GenericPortalNotification::class, function (GenericPortalNotification $n) use ($alreadySubmitted): bool {
            return $n->eventType === 'deadline_reminder' && ($n->data['assignment_id'] ?? null) === $alreadySubmitted->id;
        });

        // Second run is strictly idempotent
        Notification::fake();
        $this->artisan('assignments:send-deadline-reminders --hours=24')
            ->assertSuccessful();
        Notification::assertNothingSent();

        // Schedule entry exists in console.php
        $events = collect(app(Schedule::class)->events())
            ->filter(fn ($event): bool => str_contains((string) $event->command, 'assignments:send-deadline-reminders'));
        $this->assertGreaterThanOrEqual(1, $events->count());
    }

    public function test_quiz_manual_grading_session_cancellation_and_chat_message_notifications(): void
    {
        Notification::fake();

        // 1. Quiz manual grading finalization dispatches `submission_reviewed`
        $question = Question::create([
            'institution_id' => $this->institution->id,
            'created_by' => $this->lecturer->id,
            'type' => QuestionType::ShortAnswer,
            'title' => 'State Newton 2nd Law',
            'question_text' => 'State Newton 2nd Law',
            'default_marks' => 10,
        ]);

        $quiz = Quiz::create([
            'institution_id' => $this->institution->id,
            'class_id' => $this->physicsClass->id,
            'created_by' => $this->lecturer->id,
            'title' => 'Dynamics Essay Paper',
            'mode' => QuizMode::Paper,
            'status' => QuizStatus::Published,
            'pass_percentage' => 50,
            'show_answers_policy' => QuizShowAnswersPolicy::AfterSubmission,
            'total_marks' => 10,
        ]);

        QuizQuestion::create([
            'quiz_id' => $quiz->id,
            'question_id' => $question->id,
            'order_position' => 1,
            'marks' => 10,
        ]);

        $attempt = QuizAttempt::create([
            'institution_id' => $this->institution->id,
            'quiz_id' => $quiz->id,
            'user_id' => $this->studentOneUser->id,
            'student_id' => $this->studentOne->id,
            'attempt_number' => 1,
            'started_at' => now()->subMinutes(10),
            'completed_at' => now(),
            'status' => QuizAttemptStatus::Completed,
            'is_fully_graded' => false,
            'total_marks' => 10,
        ]);

        $answer = QuizAttemptAnswer::create([
            'quiz_attempt_id' => $attempt->id,
            'question_id' => $question->id,
            'text_answer' => 'F = ma',
        ]);

        app(QuizGrader::class)->gradeManualAnswer($answer, 9.0, 'Clear and concise!', $this->lecturer);

        Notification::assertSentTo($this->studentOneUser, GenericPortalNotification::class, function (GenericPortalNotification $n) use ($attempt): bool {
            return $n->eventType === 'submission_reviewed' && ($n->data['attempt_id'] ?? null) === $attempt->id;
        });
        Notification::assertSentTo($this->parentOneUser, GenericPortalNotification::class, function (GenericPortalNotification $n) use ($attempt): bool {
            return $n->eventType === 'submission_reviewed' && ($n->data['attempt_id'] ?? null) === $attempt->id;
        });

        // 2. ClassSession cancellation triggers SessionCancelledNotification AND SMS via SmsChannelInterface
        Setting::create([
            'institution_id' => $this->institution->id,
            'key' => 'notifications.channels',
            'value' => 'mail,database,sms',
            'type' => 'string',
        ]);

        $smsMock = Mockery::mock(SmsChannelInterface::class);
        $smsMock->shouldReceive('send')
            ->atLeast()->times(2)
            ->andReturn(true);
        $this->app->instance(SmsChannelInterface::class, $smsMock);

        $session = ClassSession::create([
            'institution_id' => $this->institution->id,
            'class_id' => $this->physicsClass->id,
            'title' => 'Physics Revision Session',
            'date' => '2026-12-12',
            'starts_at' => '09:00:00',
            'ends_at' => '11:00:00',
            'status' => 'scheduled',
        ]);

        Livewire::actingAs($this->admin)
            ->test(ClassScheduleManager::class, ['classId' => $this->physicsClass->id])
            ->call('openCancelModal', $session->id)
            ->set('cancelReason', 'Lab maintenance')
            ->call('cancelSession')
            ->assertHasNoErrors();

        Notification::assertSentTo($this->studentOneUser, SessionCancelledNotification::class);
        Notification::assertSentTo($this->parentOneUser, SessionCancelledNotification::class);

        // 3. New chat message dispatches `chat_message` notification honoring user preferences
        $chatService = app(ChatThreadService::class);
        $thread = $chatService->openOrGetThread($this->studentOneUser, $this->lecturer, $this->physicsClass);

        $chatService->sendMessage($thread, $this->studentOneUser, 'Sir, is tomorrow lab cancelled?');

        Notification::assertSentTo($this->lecturer, GenericPortalNotification::class, function (GenericPortalNotification $n) use ($thread): bool {
            return $n->eventType === 'chat_message' && ($n->data['thread_id'] ?? null) === $thread->id;
        });

        // Student opts out of `chat_message` database notifications -> reply does NOT notify student
        $this->studentOneUser->setNotificationPreference('chat_message', 'database', false);
        Notification::fake();

        $chatService->sendMessage($thread, $this->lecturer, 'Yes, postponed to next Saturday.');

        Notification::assertNotSentTo($this->studentOneUser, GenericPortalNotification::class);

        // 4. Verify string notifications.channels setting works properly in NotificationService
        $dispatched = app(NotificationService::class)->send(
            user: $this->parentOneUser,
            eventType: 'fee_due',
            title: 'Fee Reminder',
            message: 'Test string channel parsing',
        );
        $this->assertSame(['mail', 'database', 'sms'], $dispatched);
    }

    private function makeUser(RoleName $role, string $name, ?string $phone = null): User
    {
        $user = User::create([
            'institution_id' => $this->institution->id,
            'name' => $name,
            'email' => Str::slug($name).'-'.Str::lower(Str::random(5)).'@example.com',
            'phone' => $phone,
            'password' => bcrypt('password'),
            'status' => 'active',
        ]);
        $user->assignRole($role->value);

        return $user;
    }
}
