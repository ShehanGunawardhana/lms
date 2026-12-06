<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ChatReportStatus;
use App\Enums\ClassKind;
use App\Enums\EnrollmentStatus;
use App\Enums\RoleName;
use App\Enums\StudentKind;
use App\Enums\StudentStatus;
use App\Livewire\Shared\ChatInbox;
use App\Models\ChatMessage;
use App\Models\ChatReport;
use App\Models\Enrollment;
use App\Models\Institution;
use App\Models\SchoolClass;
use App\Models\Setting;
use App\Models\Student;
use App\Models\User;
use App\Services\ChatThreadService;
use App\Services\InstitutionContext;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class ChatSafetyRetentionAndHoursTest extends TestCase
{
    use RefreshDatabase;

    private Institution $institution;

    private Institution $otherInstitution;

    private User $lecturer;

    private User $studentOneUser;

    private User $studentTwoUser;

    private User $otherInstUser;

    private Student $studentOne;

    private Student $studentTwo;

    private SchoolClass $physicsClass;

    private ChatThreadService $chatService;

    protected function setUp(): void
    {
        parent::setUp();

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

        $this->lecturer = $this->makeUser($this->institution->id, RoleName::Teacher, 'Dr. Physics');
        $this->studentOneUser = $this->makeUser($this->institution->id, RoleName::Student, 'Ada Lovelace');
        $this->studentTwoUser = $this->makeUser($this->institution->id, RoleName::Student, 'Alan Turing');
        $this->otherInstUser = $this->makeUser($this->otherInstitution->id, RoleName::Student, 'Foreign Student');

        $this->studentOne = Student::create([
            'institution_id' => $this->institution->id,
            'user_id' => $this->studentOneUser->id,
            'student_code' => 'ASI-26-00701',
            'first_name' => 'Ada',
            'last_name' => 'Lovelace',
            'dob' => '2007-04-12',
            'status' => StudentStatus::Active,
            'kind' => StudentKind::Institute,
        ]);

        $this->studentTwo = Student::create([
            'institution_id' => $this->institution->id,
            'user_id' => $this->studentTwoUser->id,
            'student_code' => 'ASI-26-00702',
            'first_name' => 'Alan',
            'last_name' => 'Turing',
            'dob' => '2007-06-23',
            'status' => StudentStatus::Active,
            'kind' => StudentKind::Institute,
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

        foreach ([$this->studentOne, $this->studentTwo] as $student) {
            Enrollment::create([
                'institution_id' => $this->institution->id,
                'student_id' => $student->id,
                'class_id' => $this->physicsClass->id,
                'status' => EnrollmentStatus::Active->value,
                'source' => 'manual',
                'enrolled_at' => '2026-10-01 00:00:00',
            ]);
        }

        $this->chatService = app(ChatThreadService::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_participant_can_report_and_flag_message_with_rbac_and_duplicate_guards(): void
    {
        $thread = $this->chatService->openOrGetThread($this->studentOneUser, $this->lecturer, $this->physicsClass);
        $teacherMessage = $this->chatService->sendMessage($thread, $this->lecturer, 'Remember our private extra class tonight.');
        $studentMessage = $this->chatService->sendMessage($thread, $this->studentOneUser, 'Understood, sir.');

        // Classmate peer and cross-institution user cannot open report modal (403)
        Livewire::actingAs($this->studentTwoUser)
            ->test(ChatInbox::class)
            ->call('openReportModal', $teacherMessage->id)
            ->assertForbidden();

        Livewire::actingAs($this->otherInstUser)
            ->test(ChatInbox::class)
            ->call('openReportModal', $teacherMessage->id)
            ->assertForbidden();

        // Sender cannot report their own message
        Livewire::actingAs($this->studentOneUser)
            ->test(ChatInbox::class, ['thread' => $thread->id])
            ->call('openReportModal', $studentMessage->id)
            ->assertForbidden();

        // Too-short reason returns inline validation feedback
        Livewire::actingAs($this->studentOneUser)
            ->test(ChatInbox::class, ['thread' => $thread->id])
            ->call('openReportModal', $teacherMessage->id)
            ->assertSet('showReportModal', true)
            ->set('reportReason', 'bad')
            ->call('submitReport')
            ->assertSet('errorMessage', 'Please provide a reason of at least 5 characters.')
            ->assertSet('showReportModal', true);

        // Valid report creates ChatReport, flags ChatMessage, logs audit, and marks UI Flagged + Reported
        Livewire::actingAs($this->studentOneUser)
            ->test(ChatInbox::class, ['thread' => $thread->id])
            ->call('openReportModal', $teacherMessage->id)
            ->set('reportReason', 'Requesting an unscheduled off-campus meeting at night.')
            ->call('submitReport')
            ->assertSet('showReportModal', false)
            ->assertSet('statusMessage', 'Message reported and flagged for administrator review.')
            ->assertSee('Flagged')
            ->assertSee('Reported');

        $teacherMessage->refresh();
        $this->assertNotNull($teacherMessage->flagged_at);
        $this->assertSame($this->studentOneUser->id, $teacherMessage->flagged_by);

        $report = ChatReport::query()->where('message_id', $teacherMessage->id)->firstOrFail();
        $this->assertSame(ChatReportStatus::Open, $report->status);
        $this->assertSame($this->studentOneUser->id, $report->reported_by);

        $this->assertTrue(
            Activity::query()
                ->where('event', 'chat.message.reported')
                ->where('subject_id', $report->id)
                ->exists()
        );

        // Duplicate open report by same participant is rejected
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('You have already reported this message for review.');
        $this->chatService->reportMessage($teacherMessage, $this->studentOneUser, 'Duplicate report attempt');
    }

    public function test_retention_command_and_job_prune_expired_unflagged_messages_while_preserving_flagged_evidence(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-06 10:00:00', 'UTC'));

        // Configure 90-day retention on Apex Science, and 0 (keep forever) on Horizon Academy
        Setting::create([
            'institution_id' => $this->institution->id,
            'key' => 'chat.retention_days',
            'value' => '90',
            'type' => 'integer',
        ]);
        Setting::create([
            'institution_id' => $this->otherInstitution->id,
            'key' => 'chat.retention_days',
            'value' => '0',
            'type' => 'integer',
        ]);

        // Thread 1: mix of expired unflagged, expired flagged, and recent message -> thread stays active
        $threadActive = $this->chatService->openOrGetThread($this->studentOneUser, $this->lecturer, $this->physicsClass);

        $expiredUnflagged = ChatMessage::create([
            'institution_id' => $this->institution->id,
            'thread_id' => $threadActive->id,
            'sender_id' => $this->studentOneUser->id,
            'body' => 'Old normal question from 120 days ago',
        ]);
        $expiredUnflagged->forceFill([
            'created_at' => now()->subDays(120),
            'updated_at' => now()->subDays(120),
        ])->saveQuietly();

        $expiredFlagged = ChatMessage::create([
            'institution_id' => $this->institution->id,
            'thread_id' => $threadActive->id,
            'sender_id' => $this->lecturer->id,
            'body' => 'Old flagged evidence message from 150 days ago',
            'flagged_at' => now()->subDays(149),
            'flagged_by' => $this->studentOneUser->id,
        ]);
        $expiredFlagged->forceFill([
            'created_at' => now()->subDays(150),
            'updated_at' => now()->subDays(150),
        ])->saveQuietly();

        $recentMessage = ChatMessage::create([
            'institution_id' => $this->institution->id,
            'thread_id' => $threadActive->id,
            'sender_id' => $this->studentOneUser->id,
            'body' => 'Recent message from 10 days ago',
        ]);
        $recentMessage->forceFill([
            'created_at' => now()->subDays(10),
            'updated_at' => now()->subDays(10),
        ])->saveQuietly();

        // Thread 2: completely old unflagged thread -> messages & empty thread should be soft-deleted
        $threadOldEmpty = $this->chatService->openOrGetThread($this->studentTwoUser, $this->lecturer, $this->physicsClass);
        $oldThreadMsg = ChatMessage::create([
            'institution_id' => $this->institution->id,
            'thread_id' => $threadOldEmpty->id,
            'sender_id' => $this->studentTwoUser->id,
            'body' => 'Expired thread message from 200 days ago',
        ]);
        $oldThreadMsg->forceFill([
            'created_at' => now()->subDays(200),
            'updated_at' => now()->subDays(200),
        ])->saveQuietly();
        $threadOldEmpty->forceFill(['last_message_at' => now()->subDays(200)])->saveQuietly();

        // Execute scheduled console command
        $this->artisan('chat:enforce-retention')
            ->assertSuccessful();

        $this->assertSoftDeleted('chat_messages', ['id' => $expiredUnflagged->id]);
        $this->assertSoftDeleted('chat_messages', ['id' => $oldThreadMsg->id]);
        $this->assertSoftDeleted('chat_threads', ['id' => $threadOldEmpty->id]);

        // Flagged evidence and recent message are NOT deleted, and active thread remains
        $this->assertNotSoftDeleted('chat_messages', ['id' => $expiredFlagged->id]);
        $this->assertNotSoftDeleted('chat_messages', ['id' => $recentMessage->id]);
        $this->assertNotSoftDeleted('chat_threads', ['id' => $threadActive->id]);

        $this->assertTrue(
            Activity::query()
                ->where('event', 'chat.retention.enforced')
                ->where('subject_id', $this->institution->id)
                ->exists()
        );

        // Verify schedule entry exists in routes/console.php
        $events = collect(app(Schedule::class)->events())
            ->filter(fn ($event): bool => str_contains((string) $event->command, 'chat:enforce-retention'));
        $this->assertGreaterThanOrEqual(1, $events->count());
    }

    public function test_optional_teacher_availability_hours_advisory_and_strict_enforcement(): void
    {
        $thread = $this->chatService->openOrGetThread($this->studentOneUser, $this->lecturer, $this->physicsClass);

        // Students cannot configure teacher availability hours (403)
        Livewire::actingAs($this->studentOneUser)
            ->test(ChatInbox::class)
            ->call('openAvailabilityModal')
            ->assertForbidden();

        // 1. Institution-level advisory fallback string `chat.hours = 08:00-16:00`
        Setting::create([
            'institution_id' => $this->institution->id,
            'key' => 'chat.hours',
            'value' => '08:00-16:00',
            'type' => 'string',
        ]);

        // Monday 19:00 Asia/Colombo (outside 08:00-16:00, but advisory -> student CAN still send with notice)
        Carbon::setTestNow(Carbon::parse('2026-12-07 19:00:00', 'Asia/Colombo'));

        Livewire::actingAs($this->studentOneUser)
            ->test(ChatInbox::class, ['thread' => $thread->id])
            ->assertSee('Outside availability hours')
            ->assertSee('Replies may be delayed.')
            ->set('messageBody', 'Advisory hours message still sends.')
            ->call('sendMessage')
            ->assertSee('Advisory hours message still sends.');

        // 2. Teacher configures personal availability hours with strict outside-hours pause (Mon-Fri 09:00-17:00)
        Livewire::actingAs($this->lecturer)
            ->test(ChatInbox::class, ['thread' => $thread->id])
            ->call('openAvailabilityModal')
            ->assertSet('showAvailabilityModal', true)
            ->set('availabilityStart', '09:00')
            ->set('availabilityEnd', '17:00')
            ->set('availabilityDays', [1, 2, 3, 4, 5])
            ->set('availabilityBlockOutside', true)
            ->call('saveAvailabilityHours')
            ->assertSet('showAvailabilityModal', false)
            ->assertSet('statusMessage', 'Availability hours updated.');

        // Outside strict hours (Monday 19:00 Asia/Colombo): Student sees pause banner and cannot send
        Livewire::actingAs($this->studentOneUser)
            ->test(ChatInbox::class, ['thread' => $thread->id])
            ->assertSee("Messages can only be sent during the teacher's availability hours");

        try {
            $this->chatService->sendMessage($thread, $this->studentOneUser, 'Blocked evening message');
            $this->fail('Expected AuthorizationException when student sends outside strict teacher hours.');
        } catch (AuthorizationException $e) {
            $this->assertStringContainsString('availability hours', $e->getMessage());
        }

        // Teacher CAN still reply outside their own hours
        Livewire::actingAs($this->lecturer)
            ->test(ChatInbox::class, ['thread' => $thread->id])
            ->set('messageBody', 'Evening announcement reply from lecturer')
            ->call('sendMessage')
            ->assertSee('Evening announcement reply from lecturer');

        // Inside hours (Monday 10:30 Asia/Colombo): Student sees Available now and can send
        Carbon::setTestNow(Carbon::parse('2026-12-07 10:30:00', 'Asia/Colombo'));

        Livewire::actingAs($this->studentOneUser)
            ->test(ChatInbox::class, ['thread' => $thread->id])
            ->assertSee('Available now')
            ->set('messageBody', 'Morning question during office hours')
            ->call('sendMessage')
            ->assertSee('Morning question during office hours');

        // Clearing teacher hours logs audit and removes restriction
        Livewire::actingAs($this->lecturer)
            ->test(ChatInbox::class, ['thread' => $thread->id])
            ->call('openAvailabilityModal')
            ->call('clearAvailabilityHours')
            ->assertSet('statusMessage', 'Availability hours cleared (available anytime).');

        $this->assertNull($this->lecturer->fresh()->teacherProfile->chat_hours);
        $this->assertTrue(Activity::query()->where('event', 'chat.availability.cleared')->exists());
    }

    private function makeUser(int $institutionId, RoleName $role, string $name): User
    {
        $user = User::create([
            'institution_id' => $institutionId,
            'name' => $name,
            'email' => Str::slug($name).'-'.Str::lower(Str::random(5)).'@example.com',
            'password' => bcrypt('password'),
        ]);
        $user->assignRole($role->value);

        return $user;
    }
}
