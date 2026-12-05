<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ChatThreadStatus;
use App\Enums\ClassKind;
use App\Enums\EnrollmentStatus;
use App\Enums\RoleName;
use App\Enums\StudentKind;
use App\Enums\StudentStatus;
use App\Models\ChatReport;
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
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Tests\TestCase;

class ChatThreadAndPolicyTest extends TestCase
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

    private User $otherInstStudentUser;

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
        $this->otherInstStudentUser = $this->makeUser($this->otherInstitution->id, RoleName::Student, 'Horizon Student');

        $this->studentOne = Student::create([
            'institution_id' => $this->institution->id,
            'user_id' => $this->studentOneUser->id,
            'student_code' => 'ASI-26-00501',
            'first_name' => 'Ada',
            'last_name' => 'Lovelace',
            'dob' => '2007-04-12',
            'status' => StudentStatus::Active,
            'kind' => StudentKind::Institute,
        ]);

        $this->studentTwo = Student::create([
            'institution_id' => $this->institution->id,
            'user_id' => $this->studentTwoUser->id,
            'student_code' => 'ASI-26-00502',
            'first_name' => 'Alan',
            'last_name' => 'Turing',
            'dob' => '2007-06-23',
            'status' => StudentStatus::Active,
            'kind' => StudentKind::Institute,
        ]);

        $this->nurseryChild = Student::create([
            'institution_id' => $this->institution->id,
            'user_id' => $this->nurseryChildUser->id,
            'student_code' => 'NUR-26-00503',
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

        // Ada & Alan are both classmates in Physics (tests same-class student<->student block)
        foreach ([$this->studentOne, $this->studentTwo] as $s) {
            Enrollment::create([
                'institution_id' => $this->institution->id,
                'student_id' => $s->id,
                'class_id' => $this->physicsClass->id,
                'status' => EnrollmentStatus::Active->value,
                'source' => 'manual',
                'enrolled_at' => '2026-10-01 00:00:00',
            ]);
        }

        // Baby Leo is actively enrolled in Nursery Group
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

    public function test_allowed_student_lecturer_and_parent_teacher_threads_work_and_enforces_idempotency(): void
    {
        // 1. Student <-> Lecturer in Institute Class
        $this->assertTrue(Gate::forUser($this->studentOneUser)->allows('create', [ChatThread::class, $this->lecturer, $this->physicsClass]));
        $this->assertTrue(Gate::forUser($this->lecturer)->allows('create', [ChatThread::class, $this->studentOneUser, $this->physicsClass]));

        $studentThread = $this->chatService->openOrGetThread($this->studentOneUser, $this->lecturer, $this->physicsClass);
        $sameThread = $this->chatService->openOrGetThread($this->lecturer, $this->studentOneUser, $this->physicsClass);

        $this->assertSame($studentThread->id, $sameThread->id);
        $this->assertNull($studentThread->guardian_user_id);
        $this->assertSame(ChatThreadStatus::Active, $studentThread->status);

        $msg1 = $this->chatService->sendMessage($studentThread, $this->studentOneUser, 'Sir, could you clarify question 4?');
        $msg2 = $this->chatService->sendMessage($studentThread, $this->lecturer, 'Sure Ada, let us check conservation of momentum.');

        $this->assertSame($this->studentOneUser->id, $msg1->sender_id);
        $this->assertSame($this->lecturer->id, $msg2->sender_id);
        $this->assertSame(1, $this->chatService->markThreadRead($studentThread, $this->studentOneUser));

        // 2. Parent <-> Teacher in Nursery Group
        $this->assertTrue(Gate::forUser($this->parentTwoUser)->allows('create', [ChatThread::class, $this->nurseryTeacher, $this->nurseryClass, $this->nurseryChild]));
        $this->assertTrue(Gate::forUser($this->nurseryTeacher)->allows('create', [ChatThread::class, $this->parentTwoUser, $this->nurseryClass, $this->nurseryChild]));

        $parentThread = $this->chatService->openOrGetThread($this->parentTwoUser, $this->nurseryTeacher, $this->nurseryClass, $this->nurseryChild);
        $this->assertSame($this->parentTwoUser->id, $parentThread->guardian_user_id);
        $this->assertSame($this->nurseryChild->id, $parentThread->student_id);

        $this->chatService->sendMessage($parentThread, $this->parentTwoUser, 'Leo will arrive 15 mins late today.');
        $this->chatService->sendMessage($parentThread, $this->nurseryTeacher, 'Noted with thanks!');

        // 3. Linked guardian <-> Institute lecturer also permitted cleanly as separate guardian-scoped thread
        $guardianInstituteThread = $this->chatService->openOrGetThread($this->parentOneUser, $this->lecturer, $this->physicsClass, $this->studentOne);
        $this->assertNotSame($studentThread->id, $guardianInstituteThread->id);
        $this->assertSame($this->parentOneUser->id, $guardianInstituteThread->guardian_user_id);

        // Participant thread listing stays strictly private per user
        $this->assertCount(1, $this->chatService->getThreadsForUser($this->studentOneUser));
        $this->assertCount(1, $this->chatService->getThreadsForUser($this->parentOneUser));
        $this->assertCount(0, $this->chatService->getThreadsForUser($this->studentTwoUser));
        $this->assertCount(2, $this->chatService->getThreadsForUser($this->lecturer));
    }

    public function test_every_forbidden_chat_pair_is_strictly_blocked_by_policy_and_service(): void
    {
        $forbiddenPairs = [
            'student_to_student_same_class' => [$this->studentOneUser, $this->studentTwoUser, $this->physicsClass, null, 'student_to_student_forbidden'],
            'student_to_student_reverse' => [$this->studentTwoUser, $this->studentOneUser, $this->physicsClass, null, 'student_to_student_forbidden'],
            'nursery_student_to_teacher' => [$this->nurseryChildUser, $this->nurseryTeacher, $this->nurseryClass, $this->nurseryChild, 'nursery_requires_parent_teacher'],
            'student_to_unrelated_lecturer' => [$this->studentOneUser, $this->otherLecturer, $this->chemistryClass, null, 'not_enrolled'],
            'student_to_other_teacher_on_own_class' => [$this->studentOneUser, $this->otherLecturer, $this->physicsClass, null, 'not_class_lecturer'],
            'parent_to_own_child_student' => [$this->parentOneUser, $this->studentOneUser, $this->physicsClass, $this->studentOne, 'parent_to_student_forbidden'],
            'student_to_own_parent' => [$this->studentOneUser, $this->parentOneUser, $this->physicsClass, $this->studentOne, 'parent_to_student_forbidden'],
            'parent_to_other_student' => [$this->parentOneUser, $this->studentTwoUser, $this->physicsClass, $this->studentTwo, 'parent_to_student_forbidden'],
            'parent_to_parent' => [$this->parentOneUser, $this->parentTwoUser, $this->physicsClass, null, 'parent_to_parent_forbidden'],
            'parent_to_other_familys_teacher' => [$this->parentOneUser, $this->nurseryTeacher, $this->nurseryClass, $this->nurseryChild, 'not_student_guardian'],
            'teacher_to_teacher' => [$this->lecturer, $this->otherLecturer, $this->physicsClass, null, 'teacher_to_teacher_forbidden'],
            'student_to_cashier' => [$this->studentOneUser, $this->cashierUser, $this->physicsClass, null, 'role_not_permitted'],
            'student_to_printing_staff' => [$this->studentOneUser, $this->printingStaffUser, $this->physicsClass, null, 'role_not_permitted'],
            'student_to_attendance_marshal' => [$this->studentOneUser, $this->marshalUser, $this->physicsClass, null, 'role_not_permitted'],
            'student_to_admin' => [$this->studentOneUser, $this->admin, $this->physicsClass, null, 'role_not_permitted'],
            'student_to_super_admin' => [$this->studentOneUser, $this->superAdmin, $this->physicsClass, null, 'role_not_permitted'],
            'self_chat_student' => [$this->studentOneUser, $this->studentOneUser, $this->physicsClass, null, 'self_chat_forbidden'],
            'self_chat_teacher' => [$this->lecturer, $this->lecturer, $this->physicsClass, null, 'self_chat_forbidden'],
            'cross_institution_student_to_teacher' => [$this->otherInstStudentUser, $this->lecturer, $this->physicsClass, null, 'cross_institution_forbidden'],
            'cross_institution_teacher_to_student' => [$this->otherInstTeacher, $this->studentOneUser, $this->physicsClass, null, 'cross_institution_forbidden'],
        ];

        foreach ($forbiddenPairs as $case => [$initiator, $recipient, $class, $student, $expectedReason]) {
            $eval = $this->chatService->evaluateDirectPair($initiator, $recipient, $class, $student);
            $this->assertFalse($eval['allowed'], "Expected pair '{$case}' to be denied.");
            $this->assertSame($expectedReason, $eval['reason'], "Unexpected denial reason for '{$case}'.");

            $this->assertFalse(
                Gate::forUser($initiator)->allows('create', [ChatThread::class, $recipient, $class, $student]),
                "Expected Gate policy to deny '{$case}'."
            );

            $threw = false;
            try {
                $this->chatService->openOrGetThread($initiator, $recipient, $class, $student);
            } catch (AuthorizationException) {
                $threw = true;
            }
            $this->assertTrue($threw, "Expected openOrGetThread to throw AuthorizationException for '{$case}'.");
        }

        $this->assertSame(0, ChatThread::count());
    }

    public function test_object_level_policies_enforce_participant_isolation_dropped_enrollment_and_audit_gates(): void
    {
        $thread = $this->chatService->openOrGetThread($this->studentOneUser, $this->lecturer, $this->physicsClass);

        $asset = FileAsset::create([
            'uuid' => (string) Str::uuid(),
            'institution_id' => $this->institution->id,
            'uploaded_by' => $this->studentOneUser->id,
            'disk' => 'private',
            'path' => 'chat/test.pdf',
            'original_name' => 'diagram.pdf',
            'extension' => 'pdf',
            'mime_verified' => 'application/pdf',
            'size' => 1024,
            'hash_sha256' => str_repeat('a', 64),
            'kind' => 'document',
            'purpose' => 'chat_attachment',
            'scan_status' => 'clean',
        ]);

        $message = $this->chatService->sendMessage($thread, $this->studentOneUser, 'Attached physics diagram', $asset);
        $report = ChatReport::create([
            'institution_id' => $this->institution->id,
            'message_id' => $message->id,
            'reported_by' => $this->lecturer->id,
            'reason' => 'Flagged for review',
        ]);

        // True participants & attachment download checks
        $this->assertTrue(Gate::forUser($this->studentOneUser)->allows('view', $thread));
        $this->assertTrue(Gate::forUser($this->lecturer)->allows('view', $thread));
        $this->assertTrue(Gate::forUser($this->studentOneUser)->allows('sendMessage', $thread));
        $this->assertTrue(Gate::forUser($this->lecturer)->allows('report', $message));
        $this->assertFalse(Gate::forUser($this->studentOneUser)->allows('report', $message)); // Cannot report own message

        // Private chat attachment isolated strictly to thread participants + chat.audit
        $this->assertTrue(Gate::forUser($this->studentOneUser)->allows('view', $asset));
        $this->assertTrue(Gate::forUser($this->lecturer)->allows('view', $asset));
        $this->assertFalse(Gate::forUser($this->otherLecturer)->allows('view', $asset));
        $this->assertFalse(Gate::forUser($this->studentTwoUser)->allows('view', $asset));
        $this->assertFalse(Gate::forUser($this->admin)->allows('view', $asset));
        $this->assertTrue(Gate::forUser($this->superAdmin)->allows('view', $asset));

        // Non-participants (same-class peer, other teacher, linked parent of institute student, non-audit admin, foreign user) denied
        foreach ([$this->studentTwoUser, $this->otherLecturer, $this->parentOneUser, $this->admin, $this->otherInstTeacher] as $outsider) {
            $this->assertFalse(Gate::forUser($outsider)->allows('view', $thread));
            $this->assertFalse(Gate::forUser($outsider)->allows('sendMessage', $thread));
            $this->assertFalse(Gate::forUser($outsider)->allows('view', $message));
            $this->assertFalse(Gate::forUser($outsider)->allows('report', $message));
        }

        // Only `chat.audit` holders (e.g. SuperAdmin) can audit threads, messages, and reports — never without permission
        $this->assertTrue(Gate::forUser($this->superAdmin)->allows('audit', $thread));
        $this->assertTrue(Gate::forUser($this->superAdmin)->allows('audit', $message));
        $this->assertTrue(Gate::forUser($this->superAdmin)->allows('review', $report));
        $this->assertFalse(Gate::forUser($this->admin)->allows('audit', $thread));
        $this->assertFalse(Gate::forUser($this->lecturer)->allows('audit', $thread));

        // SuperAdmin CANNOT impersonate or send 1:1 messages in a student/lecturer thread
        $this->assertFalse(Gate::forUser($this->superAdmin)->allows('sendMessage', $thread));

        // Dropping enrollment immediately blocks sending new messages
        Enrollment::where('student_id', $this->studentOne->id)
            ->where('class_id', $this->physicsClass->id)
            ->update(['status' => EnrollmentStatus::Dropped->value]);

        $this->assertFalse(Gate::forUser($this->studentOneUser)->allows('sendMessage', $thread));
        $this->expectException(AuthorizationException::class);
        $this->chatService->sendMessage($thread, $this->studentOneUser, 'Should fail after dropping');
    }

    public function test_disabling_chat_setting_or_closing_thread_blocks_new_messages(): void
    {
        $thread = $this->chatService->openOrGetThread($this->studentOneUser, $this->lecturer, $this->physicsClass);

        // Disable chat setting
        Setting::create([
            'institution_id' => $this->institution->id,
            'key' => 'chat.enabled',
            'value' => '0',
            'type' => 'boolean',
        ]);

        $this->assertFalse(Gate::forUser($this->studentOneUser)->allows('viewAny', ChatThread::class));
        $this->assertFalse(Gate::forUser($this->studentOneUser)->allows('sendMessage', $thread));

        // Re-enable chat, close thread -> closed thread blocks sending
        Setting::where('institution_id', $this->institution->id)->where('key', 'chat.enabled')->delete();
        $this->chatService->closeThread($thread, $this->lecturer);

        $thread->refresh();
        $this->assertSame(ChatThreadStatus::Closed, $thread->status);
        $this->assertFalse(Gate::forUser($this->studentOneUser)->allows('sendMessage', $thread));
    }

    private function makeUser(int $institutionId, RoleName $role, string $name): User
    {
        $user = User::factory()->create([
            'institution_id' => $institutionId,
            'name' => $name,
            'status' => 'active',
        ]);
        $user->assignRole($role->value);

        return $user;
    }
}
