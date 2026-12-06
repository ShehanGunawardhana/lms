<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ChatThreadStatus;
use App\Enums\ClassKind;
use App\Enums\EnrollmentStatus;
use App\Enums\RoleName;
use App\Enums\StudentKind;
use App\Enums\StudentStatus;
use App\Events\ChatMessageSent;
use App\Events\ChatThreadRead;
use App\Jobs\ScanFileAsset;
use App\Livewire\Shared\ChatInbox;
use App\Models\ChatMessage;
use App\Models\ChatThread;
use App\Models\Enrollment;
use App\Models\FileAsset;
use App\Models\Guardian;
use App\Models\Institution;
use App\Models\SchoolClass;
use App\Models\Setting;
use App\Models\Student;
use App\Models\User;
use App\Services\ChatThreadService;
use App\Services\InstitutionContext;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class ChatInboxAndRealtimeTest extends TestCase
{
    use RefreshDatabase;

    private Institution $institution;

    private Institution $otherInstitution;

    private User $superAdmin;

    private User $admin;

    private User $lecturer;

    private User $otherLecturer;

    private User $nurseryTeacher;

    private User $studentOneUser;

    private User $studentTwoUser;

    private User $nurseryChildUser;

    private User $parentOneUser;

    private User $parentTwoUser;

    private User $cashierUser;

    private User $printingStaffUser;

    private User $marshalUser;

    private User $otherInstTeacher;

    private Student $studentOne;

    private Student $studentTwo;

    private Student $nurseryChild;

    private SchoolClass $physicsClass;

    private SchoolClass $chemistryClass;

    private SchoolClass $nurseryClass;

    private ChatThreadService $chatService;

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

        $this->superAdmin = $this->makeUser($this->institution->id, RoleName::SuperAdmin, 'Super Admin');
        $this->admin = $this->makeUser($this->institution->id, RoleName::Admin, 'Office Admin');
        $this->lecturer = $this->makeUser($this->institution->id, RoleName::Teacher, 'Dr. Physics');
        $this->otherLecturer = $this->makeUser($this->institution->id, RoleName::Teacher, 'Prof. Chemistry');
        $this->nurseryTeacher = $this->makeUser($this->institution->id, RoleName::Teacher, 'Ms. Clara Nursery');

        $this->studentOneUser = $this->makeUser($this->institution->id, RoleName::Student, 'Ada Lovelace');
        $this->studentTwoUser = $this->makeUser($this->institution->id, RoleName::Student, 'Alan Turing');
        $this->nurseryChildUser = $this->makeUser($this->institution->id, RoleName::Student, 'Baby Leo');

        $this->parentOneUser = $this->makeUser($this->institution->id, RoleName::Parent, 'Mrs. Lovelace');
        $this->parentTwoUser = $this->makeUser($this->institution->id, RoleName::Parent, 'Mrs. Leo');

        $this->cashierUser = $this->makeUser($this->institution->id, RoleName::Cashier, 'Cashier Sam');
        $this->printingStaffUser = $this->makeUser($this->institution->id, RoleName::PrintingStaff, 'Printer Kasun');
        $this->marshalUser = $this->makeUser($this->institution->id, RoleName::AttendanceMarshal, 'Marshal Nimal');

        $this->otherInstTeacher = $this->makeUser($this->otherInstitution->id, RoleName::Teacher, 'Horizon Teacher');

        $this->studentOne = Student::create([
            'institution_id' => $this->institution->id,
            'user_id' => $this->studentOneUser->id,
            'student_code' => 'ASI-26-00601',
            'first_name' => 'Ada',
            'last_name' => 'Lovelace',
            'dob' => '2007-04-12',
            'status' => StudentStatus::Active,
            'kind' => StudentKind::Institute,
        ]);

        $this->studentTwo = Student::create([
            'institution_id' => $this->institution->id,
            'user_id' => $this->studentTwoUser->id,
            'student_code' => 'ASI-26-00602',
            'first_name' => 'Alan',
            'last_name' => 'Turing',
            'dob' => '2007-06-23',
            'status' => StudentStatus::Active,
            'kind' => StudentKind::Institute,
        ]);

        $this->nurseryChild = Student::create([
            'institution_id' => $this->institution->id,
            'user_id' => $this->nurseryChildUser->id,
            'student_code' => 'NUR-26-00603',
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

        $guardianTwo = Guardian::create([
            'institution_id' => $this->institution->id,
            'user_id' => $this->parentTwoUser->id,
            'relationship' => 'mother',
        ]);
        $guardianTwo->students()->attach($this->nurseryChild->id, [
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

        $this->chemistryClass = SchoolClass::create([
            'institution_id' => $this->institution->id,
            'teacher_id' => $this->otherLecturer->id,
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

        Enrollment::create([
            'institution_id' => $this->institution->id,
            'student_id' => $this->nurseryChild->id,
            'class_id' => $this->nurseryClass->id,
            'status' => EnrollmentStatus::Active->value,
            'source' => 'manual',
            'enrolled_at' => '2026-10-01 00:00:00',
        ]);

        $this->chatService = app(ChatThreadService::class);
    }

    public function test_route_rbac_nav_visibility_and_cross_thread_idor_protection(): void
    {
        foreach ([$this->lecturer, $this->parentOneUser, $this->studentOneUser] as $allowedUser) {
            $this->actingAs($allowedUser)
                ->get(route('chat.index'))
                ->assertOk()
                ->assertSee('Private Class Chat')
                ->assertSee('Private Chat');
        }

        foreach ([
            $this->superAdmin,
            $this->admin,
            $this->cashierUser,
            $this->printingStaffUser,
            $this->marshalUser,
        ] as $deniedUser) {
            $this->actingAs($deniedUser)
                ->get(route('chat.index'))
                ->assertForbidden();
        }

        // Admin sidebar dashboard should NOT render Private Chat nav link
        $this->admin->forceFill([
            'two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'),
            'two_factor_recovery_codes' => encrypt(json_encode(['code1'])),
            'two_factor_confirmed_at' => now(),
        ])->save();

        $this->actingAs($this->admin)
            ->get('/admin/dashboard')
            ->assertOk()
            ->assertDontSee('Private Chat');

        // Create a real Student <-> Lecturer thread
        $thread = $this->chatService->openOrGetThread($this->studentOneUser, $this->lecturer, $this->physicsClass);

        // Participants can open /chat/{thread}
        $this->actingAs($this->studentOneUser)->get(route('chat.index', ['thread' => $thread->id]))->assertOk();
        $this->actingAs($this->lecturer)->get(route('chat.index', ['thread' => $thread->id]))->assertOk();

        // Classmate peer, unrelated teacher, admin, super admin, and cross-institution teacher are denied 403
        foreach ([
            $this->studentTwoUser,
            $this->otherLecturer,
            $this->parentOneUser,
            $this->admin,
            $this->superAdmin,
            $this->otherInstTeacher,
        ] as $intruder) {
            $this->actingAs($intruder)
                ->get(route('chat.index', ['thread' => $thread->id]))
                ->assertForbidden();
        }

        // Livewire direct startConversation call targeting peer student or unrelated teacher aborts 403
        Livewire::actingAs($this->studentOneUser)
            ->test(ChatInbox::class)
            ->call('startConversation', $this->studentTwoUser->id, $this->physicsClass->id, $this->studentTwo->id)
            ->assertForbidden();

        Livewire::actingAs($this->studentOneUser)
            ->test(ChatInbox::class)
            ->call('startConversation', $this->otherLecturer->id, $this->chemistryClass->id, $this->studentOne->id)
            ->assertForbidden();

        Livewire::actingAs($this->studentOneUser)
            ->test(ChatInbox::class)
            ->call('startConversation', $this->otherInstTeacher->id, $this->physicsClass->id, $this->studentOne->id)
            ->assertForbidden();
    }

    public function test_permitted_contacts_discovery_never_leaks_peers_or_nursery_direct_chats(): void
    {
        // Even if nursery child tries contact discovery, zero contacts exist for NurseryGroup classes
        $nurseryContacts = $this->chatService->getPermittedContactsForUser($this->nurseryChildUser);
        $this->assertCount(0, $nurseryContacts);

        // Student One only sees Dr. Physics (AL Physics 2026); never peer Alan Turing or unrelated Prof. Chemistry
        $studentContacts = $this->chatService->getPermittedContactsForUser($this->studentOneUser);
        $this->assertCount(1, $studentContacts);
        $this->assertSame($this->lecturer->id, $studentContacts->first()['recipient_user_id']);
        $this->assertSame($this->physicsClass->id, $studentContacts->first()['class_id']);
        $this->assertFalse($studentContacts->contains('recipient_user_id', $this->studentTwoUser->id));
        $this->assertFalse($studentContacts->contains('recipient_user_id', $this->otherLecturer->id));

        // Parent Two sees Ms. Clara Nursery for Baby Leo in Little Stars Nursery
        $parentTwoContacts = $this->chatService->getPermittedContactsForUser($this->parentTwoUser);
        $this->assertCount(1, $parentTwoContacts);
        $this->assertSame($this->nurseryTeacher->id, $parentTwoContacts->first()['recipient_user_id']);
        $this->assertSame($this->nurseryClass->id, $parentTwoContacts->first()['class_id']);
        $this->assertSame($this->nurseryChild->id, $parentTwoContacts->first()['student_id']);

        // Physics Lecturer sees Ada, Alan, and linked guardian Mrs. Lovelace (3 entries)
        $lecturerContacts = $this->chatService->getPermittedContactsForUser($this->lecturer);
        $recipientIds = $lecturerContacts->pluck('recipient_user_id')->all();
        $this->assertContains($this->studentOneUser->id, $recipientIds);
        $this->assertContains($this->studentTwoUser->id, $recipientIds);
        $this->assertContains($this->parentOneUser->id, $recipientIds);
        $this->assertNotContains($this->nurseryChildUser->id, $recipientIds);
        $this->assertNotContains($this->parentTwoUser->id, $recipientIds);
        $this->assertNotContains($this->otherInstTeacher->id, $recipientIds);
    }

    public function test_broadcast_events_and_private_channel_authorization(): void
    {
        Event::fake([ChatMessageSent::class, ChatThreadRead::class]);

        $thread = $this->chatService->openOrGetThread($this->studentOneUser, $this->lecturer, $this->physicsClass);
        $message = $this->chatService->sendMessage($thread, $this->studentOneUser, 'Quick question about kinematics.');

        Event::assertDispatched(ChatMessageSent::class, function (ChatMessageSent $event) use ($thread, $message): bool {
            $channels = $event->broadcastOn();
            $payload = $event->broadcastWith();

            return $event->broadcastAs() === 'chat.message.sent'
                && count($channels) === 1
                && $channels[0]->name === 'private-chat-thread.'.$thread->id
                && $payload['thread_id'] === $thread->id
                && $payload['message_id'] === $message->id
                && $payload['sender_id'] === $this->studentOneUser->id
                && $payload['has_attachment'] === false;
        });

        $updated = $this->chatService->markThreadRead($thread, $this->lecturer);
        $this->assertSame(1, $updated);

        Event::assertDispatched(ChatThreadRead::class, function (ChatThreadRead $event) use ($thread): bool {
            $channels = $event->broadcastOn();
            $payload = $event->broadcastWith();

            return $event->broadcastAs() === 'chat.thread.read'
                && count($channels) === 1
                && $channels[0]->name === 'private-chat-thread.'.$thread->id
                && $payload['thread_id'] === $thread->id
                && $payload['reader_id'] === $this->lecturer->id;
        });

        // Verify private channel callback allows only same-institution thread participants
        $channelCallback = Broadcast::getChannels()->get('chat-thread.{threadId}');
        $this->assertNotNull($channelCallback);

        $this->assertTrue($channelCallback($this->studentOneUser, $thread->id));
        $this->assertTrue($channelCallback($this->lecturer, $thread->id));

        $this->assertFalse($channelCallback($this->studentTwoUser, $thread->id));
        $this->assertFalse($channelCallback($this->admin, $thread->id));
        $this->assertFalse($channelCallback($this->superAdmin, $thread->id));
        $this->assertFalse($channelCallback($this->otherInstTeacher, $thread->id));
    }

    public function test_livewire_inbox_workflow_attachments_polling_xss_protection_and_disabled_state(): void
    {
        Storage::fake('private');
        Queue::fake();

        // 1. Student opens modal, starts thread with lecturer, sends text + PDF attachment
        $validPdf = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF";
        $pdfUpload = UploadedFile::fake()->createWithContent('kinematics_notes.pdf', $validPdf);

        $component = Livewire::actingAs($this->studentOneUser)
            ->test(ChatInbox::class)
            ->call('openNewChatModal')
            ->assertSee('Dr. Physics')
            ->assertDontSee('Alan Turing')
            ->call('startConversation', $this->lecturer->id, $this->physicsClass->id, $this->studentOne->id)
            ->set('messageBody', "Please check my notes.\n<script>alert('xss')</script>")
            ->set('attachment', $pdfUpload)
            ->call('sendMessage')
            ->assertHasNoErrors();

        $thread = ChatThread::query()->firstOrFail();
        $this->assertSame($thread->id, $component->get('activeThreadId'));
        $this->assertSame('', $component->get('messageBody'));
        $this->assertNull($component->get('attachment'));

        // Verify XSS payload is escaped in rendered HTML (text escaped, no raw <script> tag)
        $component->assertSee("alert('xss')")
            ->assertDontSee("<script>alert('xss')</script>", false);

        /** @var ChatMessage $sentMessage */
        $sentMessage = ChatMessage::query()->with('fileAsset')->where('thread_id', $thread->id)->firstOrFail();
        $this->assertNotNull($sentMessage->fileAsset);
        /** @var FileAsset $asset */
        $asset = $sentMessage->fileAsset;
        $this->assertSame('chat_attachment', $asset->purpose);
        $this->assertSame('kinematics_notes.pdf', $asset->original_name);
        Storage::disk('private')->assertExists($asset->path);
        Queue::assertPushed(ScanFileAsset::class);

        // 2. Signed attachment download allowed for participants, forbidden for classmates & admin
        $signedUrl = $sentMessage->getAttachmentDownloadUrl();
        $this->assertNotNull($signedUrl);

        $this->actingAs($this->studentOneUser)->get($signedUrl)->assertOk();
        $this->actingAs($this->lecturer)->get($signedUrl)->assertOk();
        $this->actingAs($this->studentTwoUser)->get($signedUrl)->assertForbidden();
        $this->actingAs($this->admin)->get($signedUrl)->assertForbidden();

        // 3. Spoofed PDF content is rejected by FileService magic-byte verification
        $spoofedPdf = UploadedFile::fake()->createWithContent('fake.pdf', 'plain text disguised as pdf');
        Livewire::actingAs($this->studentOneUser)
            ->test(ChatInbox::class, ['thread' => $thread->id])
            ->set('attachment', $spoofedPdf)
            ->call('sendMessage')
            ->assertSet('errorMessage', 'The file content does not match its declared type or is corrupt.');

        $this->assertSame(1, ChatMessage::query()->where('thread_id', $thread->id)->count());

        // 4. Lecturer unread badge & polling fallback clears unread status on refreshMessages
        $this->assertSame(1, $this->chatService->getUnreadCountForUser($this->lecturer));
        $this->actingAs($this->lecturer)
            ->get('/teacher/dashboard')
            ->assertOk()
            ->assertSee('Private Chat');

        Livewire::actingAs($this->lecturer)
            ->test(ChatInbox::class, ['thread' => $thread->id])
            ->call('refreshMessages');

        $sentMessage->refresh();
        $this->assertNotNull($sentMessage->read_at);
        $this->assertSame(0, $this->chatService->getUnreadCountForUser($this->lecturer));

        // 5. Lecturer closes thread -> composer disabled
        Livewire::actingAs($this->lecturer)
            ->test(ChatInbox::class, ['thread' => $thread->id])
            ->call('closeActiveThread')
            ->assertSet('statusMessage', 'Conversation closed.')
            ->assertSee('New messages cannot be sent in this thread (closed or enrollment inactive).');

        $thread->refresh();
        $this->assertSame(ChatThreadStatus::Closed, $thread->status);

        // 6. Parent <-> Teacher nursery thread works cleanly
        Livewire::actingAs($this->parentTwoUser)
            ->test(ChatInbox::class)
            ->call('openNewChatModal')
            ->assertSee('Ms. Clara Nursery')
            ->call('startConversation', $this->nurseryTeacher->id, $this->nurseryClass->id, $this->nurseryChild->id)
            ->set('messageBody', 'Leo had a great morning!')
            ->call('sendMessage')
            ->assertSee('Leo had a great morning!');

        // 7. Global kill-switch setting (chat.enabled = 0) renders disabled banner
        Setting::create([
            'institution_id' => $this->institution->id,
            'key' => 'chat.enabled',
            'value' => '0',
            'type' => 'boolean',
        ]);

        Livewire::actingAs($this->studentOneUser)
            ->test(ChatInbox::class)
            ->assertSee('Private chat has been disabled by your institution administrator.')
            ->assertDontSee('+ New Conversation');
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
