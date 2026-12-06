<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ChatReportStatus;
use App\Enums\ChatThreadStatus;
use App\Enums\ClassKind;
use App\Enums\EnrollmentStatus;
use App\Enums\RoleName;
use App\Enums\StudentKind;
use App\Enums\StudentStatus;
use App\Livewire\Admin\ChatAuditViewer;
use App\Models\Enrollment;
use App\Models\Institution;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use App\Services\ChatThreadService;
use App\Services\FileService;
use App\Services\InstitutionContext;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class ChatAuditViewerTest extends TestCase
{
    use RefreshDatabase;

    private Institution $institution;

    private Institution $otherInstitution;

    private User $superAdmin;

    private User $adminWithoutPerm;

    private User $auditAdmin;

    private User $otherInstAuditAdmin;

    private User $lecturer;

    private User $studentUser;

    private User $parentUser;

    private User $cashierUser;

    private User $marshalUser;

    private User $printingStaffUser;

    private Student $student;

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

        $this->superAdmin = $this->makeAdminUser($this->institution->id, RoleName::SuperAdmin, 'Super Admin', true);
        $this->adminWithoutPerm = $this->makeAdminUser($this->institution->id, RoleName::Admin, 'Regular Admin', true);

        $this->auditAdmin = $this->makeAdminUser($this->institution->id, RoleName::Admin, 'Safety Audit Admin', true);
        $this->auditAdmin->givePermissionTo('chat.audit');

        $this->otherInstAuditAdmin = $this->makeAdminUser($this->otherInstitution->id, RoleName::Admin, 'Horizon Auditor', true);
        $this->otherInstAuditAdmin->givePermissionTo('chat.audit');

        $this->lecturer = $this->makeUser($this->institution->id, RoleName::Teacher, 'Dr. Physics');
        $this->studentUser = $this->makeUser($this->institution->id, RoleName::Student, 'Ada Lovelace');
        $this->parentUser = $this->makeUser($this->institution->id, RoleName::Parent, 'Mrs. Lovelace');
        $this->cashierUser = $this->makeUser($this->institution->id, RoleName::Cashier, 'Cashier');
        $this->marshalUser = $this->makeUser($this->institution->id, RoleName::AttendanceMarshal, 'Marshal');
        $this->printingStaffUser = $this->makeUser($this->institution->id, RoleName::PrintingStaff, 'Printer');

        $this->student = Student::create([
            'institution_id' => $this->institution->id,
            'user_id' => $this->studentUser->id,
            'student_code' => 'ASI-26-00801',
            'first_name' => 'Ada',
            'last_name' => 'Lovelace',
            'dob' => '2007-04-12',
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

        Enrollment::create([
            'institution_id' => $this->institution->id,
            'student_id' => $this->student->id,
            'class_id' => $this->physicsClass->id,
            'status' => EnrollmentStatus::Active->value,
            'source' => 'manual',
            'enrolled_at' => '2026-10-01 00:00:00',
        ]);

        $this->chatService = app(ChatThreadService::class);
    }

    public function test_chat_audit_route_enforces_chat_audit_permission_2fa_and_cross_institution_isolation(): void
    {
        $thread = $this->chatService->openOrGetThread($this->studentUser, $this->lecturer, $this->physicsClass);
        $message = $this->chatService->sendMessage($thread, $this->lecturer, 'Reported item for test');
        $report = $this->chatService->reportMessage($message, $this->studentUser, 'Testing cross-institution lock');

        // Roles/users without `chat.audit` receive 403
        foreach ([
            $this->adminWithoutPerm,
            $this->lecturer,
            $this->studentUser,
            $this->parentUser,
            $this->cashierUser,
            $this->marshalUser,
            $this->printingStaffUser,
        ] as $unauthorized) {
            $this->actingAs($unauthorized)
                ->get(route('admin.chat-audit'))
                ->assertForbidden();
        }

        // Admin without `chat.audit` does not see Chat Audit & Reports link in sidebar
        $this->actingAs($this->adminWithoutPerm)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertDontSee('Chat Audit & Reports');

        // Admin with `chat.audit` but missing 2FA is redirected to 2FA setup
        $no2faAuditor = $this->makeAdminUser($this->institution->id, RoleName::Admin, 'No 2FA Auditor', false);
        $no2faAuditor->givePermissionTo('chat.audit');
        $this->actingAs($no2faAuditor)
            ->get(route('admin.chat-audit'))
            ->assertRedirect(route('two-factor.setup'));

        // Admin with `chat.audit` + 2FA can access and sees sidebar link
        $this->actingAs($this->auditAdmin)
            ->get(route('admin.chat-audit'))
            ->assertOk()
            ->assertSee('Chat Audit & Child-Safety Console')
            ->assertSee('Chat Audit & Reports');

        // Cross-institution auditor is strictly denied (403) inspecting another institution's thread or reviewing its report
        $this->actingAs($this->otherInstAuditAdmin)
            ->get(route('admin.chat-audit', ['thread' => $thread->id]))
            ->assertForbidden();

        Livewire::actingAs($this->otherInstAuditAdmin)
            ->test(ChatAuditViewer::class)
            ->call('inspectThread', $thread->id)
            ->assertForbidden();

        Livewire::actingAs($this->otherInstAuditAdmin)
            ->test(ChatAuditViewer::class)
            ->call('openReviewModal', $report->id)
            ->assertForbidden();
    }

    public function test_audit_inspections_log_activity_display_soft_deleted_evidence_and_review_reports(): void
    {
        Storage::fake('private');
        Queue::fake();

        $thread = $this->chatService->openOrGetThread($this->studentUser, $this->lecturer, $this->physicsClass);

        $validPdf = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF";
        $asset = app(FileService::class)->store(
            UploadedFile::fake()->createWithContent('audit_evidence.pdf', $validPdf),
            'chat_attachment',
            ['pdf'],
            $this->lecturer,
        );

        $flaggedMsg = $this->chatService->sendMessage(
            $thread,
            $this->lecturer,
            "Questionable message <script>alert('xss')</script>",
            $asset,
        );
        $deletedMsg = $this->chatService->sendMessage($thread, $this->studentUser, 'Older retention-pruned reply');
        $deletedMsg->delete();

        $report1 = $this->chatService->reportMessage($flaggedMsg, $this->studentUser, 'Inappropriate private meeting request');

        // 1. Direct route access logs both directory access and thread inspection with causer + properties
        $this->actingAs($this->superAdmin)
            ->get(route('admin.chat-audit', ['thread' => $thread->id]))
            ->assertOk()
            ->assertSee('Read-Only Audit Transcript')
            ->assertSee('audit_evidence.pdf')
            ->assertSee('Older retention-pruned reply')
            ->assertSee('Soft-deleted')
            ->assertDontSee("<script>alert('xss')</script>", false);

        $this->assertTrue(
            Activity::query()
                ->where('event', 'chat.audit.directory_viewed')
                ->where('causer_id', $this->superAdmin->id)
                ->exists()
        );

        $this->assertTrue(
            Activity::query()
                ->where('event', 'chat.audit.thread_viewed')
                ->where('causer_id', $this->superAdmin->id)
                ->where('subject_id', $thread->id)
                ->exists()
        );

        // Attachment download is authorized for `chat.audit` holder
        $signedUrl = $flaggedMsg->getAttachmentDownloadUrl();
        $this->assertNotNull($signedUrl);
        $this->actingAs($this->auditAdmin)->get($signedUrl)->assertOk();

        // 2. Audit Admin inspects via Livewire, reviews report #1 as Reviewed + closes thread
        Livewire::actingAs($this->auditAdmin)
            ->test(ChatAuditViewer::class)
            ->assertSee('Inappropriate private meeting request')
            ->call('inspectThread', $thread->id)
            ->assertSet('selectedThreadId', $thread->id)
            ->call('openReviewModal', $report1->id)
            ->set('reviewDecision', ChatReportStatus::Reviewed->value)
            ->set('reviewNotes', 'Confirmed policy breach and closed conversation.')
            ->set('reviewCloseThread', true)
            ->call('submitReview')
            ->assertSet('showReviewModal', false)
            ->assertSet('statusMessage', 'Chat report reviewed and audit logged.');

        $report1->refresh();
        $thread->refresh();
        $flaggedMsg->refresh();

        $this->assertSame(ChatReportStatus::Reviewed, $report1->status);
        $this->assertSame($this->auditAdmin->id, $report1->reviewed_by);
        $this->assertSame('Confirmed policy breach and closed conversation.', $report1->resolution_notes);
        $this->assertSame(ChatThreadStatus::Closed, $thread->status);
        $this->assertNotNull($flaggedMsg->flagged_at);

        $this->assertTrue(
            Activity::query()
                ->where('event', 'chat.audit.thread_viewed')
                ->where('causer_id', $this->auditAdmin->id)
                ->where('subject_id', $thread->id)
                ->exists()
        );
        $this->assertTrue(
            Activity::query()
                ->where('event', 'chat.report.reviewed')
                ->where('causer_id', $this->auditAdmin->id)
                ->where('subject_id', $report1->id)
                ->exists()
        );

        // 3. Reopen thread and test dismissing a false-positive report with flag cleared
        $thread->update(['status' => ChatThreadStatus::Active]);
        $secondMsg = $this->chatService->sendMessage($thread, $this->lecturer, 'Normal office hours reminder.');
        $report2 = $this->chatService->reportMessage($secondMsg, $this->studentUser, 'Accidental report click');

        Livewire::actingAs($this->auditAdmin)
            ->test(ChatAuditViewer::class)
            ->call('openReviewModal', $report2->id)
            ->set('reviewDecision', ChatReportStatus::Dismissed->value)
            ->set('reviewNotes', 'No policy violation found.')
            ->set('reviewClearFlag', true)
            ->call('submitReview')
            ->assertSet('statusMessage', 'Chat report reviewed and audit logged.');

        $report2->refresh();
        $secondMsg->refresh();

        $this->assertSame(ChatReportStatus::Dismissed, $report2->status);
        $this->assertNull($secondMsg->flagged_at);
        $this->assertNull($secondMsg->flagged_by);

        // 4. Audit Trail tab displays chat.* logs
        Livewire::actingAs($this->auditAdmin)
            ->test(ChatAuditViewer::class)
            ->call('switchTab', 'logs')
            ->assertSee('chat.audit.thread_viewed')
            ->assertSee('chat.report.reviewed');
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

    private function makeAdminUser(int $institutionId, RoleName $role, string $name, bool $with2fa): User
    {
        $user = User::create([
            'institution_id' => $institutionId,
            'name' => $name,
            'email' => Str::slug($name).'-'.Str::lower(Str::random(5)).'@example.com',
            'password' => bcrypt('password'),
            'status' => 'active',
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
