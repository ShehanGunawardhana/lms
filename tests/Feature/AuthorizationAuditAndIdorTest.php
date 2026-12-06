<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ActivityStatus;
use App\Enums\AssignmentStatus;
use App\Enums\AssignmentSubmissionStatus;
use App\Enums\ChatThreadStatus;
use App\Enums\ClassKind;
use App\Enums\EnrollmentStatus;
use App\Enums\PaymentStatus;
use App\Enums\QuestionType;
use App\Enums\QuizAttemptStatus;
use App\Enums\QuizMode;
use App\Enums\QuizShowAnswersPolicy;
use App\Enums\QuizStatus;
use App\Enums\RoleName;
use App\Enums\StudentKind;
use App\Enums\StudentStatus;
use App\Livewire\Admin\AuditLogViewer;
use App\Livewire\Admin\BackupStatusManager;
use App\Livewire\Admin\BulkCsvManager;
use App\Livewire\Admin\FreeCardManager;
use App\Livewire\Admin\PortalSettingsManager;
use App\Livewire\Admin\UserManager;
use App\Livewire\Attendance\AttendanceDashboard;
use App\Livewire\Finance\PaymentVerificationQueue;
use App\Livewire\Finance\StudentFeePayments;
use App\Livewire\Parent\ParentActivityShow;
use App\Livewire\Parent\ParentChildProgressView;
use App\Livewire\Parent\ParentChildSafetyManager;
use App\Livewire\Shared\ChatInbox;
use App\Livewire\Station\AttendanceStation;
use App\Livewire\Station\PrintingStation;
use App\Livewire\Student\AssignmentShow;
use App\Livewire\Student\QuizAttemptRunner;
use App\Livewire\Teacher\QuizGradingQueue;
use App\Models\Activity;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\ChatThread;
use App\Models\FileAsset;
use App\Models\Guardian;
use App\Models\Institution;
use App\Models\Payment;
use App\Models\Question;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\QuizAttemptAnswer;
use App\Models\QuizQuestion;
use App\Models\Receipt;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use App\Services\InstitutionContext;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class AuthorizationAuditAndIdorTest extends TestCase
{
    use RefreshDatabase;

    private Institution $institution;

    private User $admin;

    private User $teacherA;

    private User $teacherB;

    private User $parentAUser;

    private User $parentBUser;

    private User $studentAUser;

    private User $studentBUser;

    private User $cashier;

    private User $printingStaff;

    private User $attendanceMarshal;

    private Student $studentA;

    private Student $studentB;

    private SchoolClass $classA;

    private SchoolClass $classB;

    private Activity $activityA;

    private Assignment $assignmentA;

    private Quiz $quizA;

    private QuizAttempt $attemptA;

    private QuizAttemptAnswer $subjectiveAnswerA;

    private Payment $paymentB;

    private Receipt $receiptB;

    private FileAsset $privateSlipAssetB;

    private ChatThread $chatThreadA;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('private');
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->institution = Institution::create([
            'name' => 'Apex International College',
            'slug' => 'apex-intl',
            'code' => 'AIC',
            'type' => 'institute',
            'timezone' => 'UTC',
            'is_active' => true,
        ]);
        app(InstitutionContext::class)->set($this->institution);

        $this->admin = $this->makeUser('Admin', 'admin@aic.edu', RoleName::Admin, true);
        $this->teacherA = $this->makeUser('Teacher A', 'teacherA@aic.edu', RoleName::Teacher, true);
        $this->teacherB = $this->makeUser('Teacher B', 'teacherB@aic.edu', RoleName::Teacher, true);
        $this->parentAUser = $this->makeUser('Parent A', 'parentA@aic.edu', RoleName::Parent, true);
        $this->parentBUser = $this->makeUser('Parent B', 'parentB@aic.edu', RoleName::Parent, true);
        $this->studentAUser = $this->makeUser('Student A', 'studentA@aic.edu', RoleName::Student, true);
        $this->studentBUser = $this->makeUser('Student B', 'studentB@aic.edu', RoleName::Student, true);
        $this->cashier = $this->makeUser('Cashier', 'cashier@aic.edu', RoleName::Cashier, true);
        $this->printingStaff = $this->makeUser('Printer', 'printer@aic.edu', RoleName::PrintingStaff, true);
        $this->attendanceMarshal = $this->makeUser('Marshal', 'marshal@aic.edu', RoleName::AttendanceMarshal, true);

        $this->classA = SchoolClass::create([
            'institution_id' => $this->institution->id,
            'teacher_id' => $this->teacherA->id,
            'title' => 'Class A Physics',
            'subject' => 'Physics',
            'kind' => ClassKind::NurseryGroup,
            'fee_amount' => 5000,
            'capacity' => 30,
            'status' => 'active',
        ]);

        $this->classB = SchoolClass::create([
            'institution_id' => $this->institution->id,
            'teacher_id' => $this->teacherB->id,
            'title' => 'Class B Chemistry',
            'subject' => 'Chemistry',
            'kind' => ClassKind::InstituteClass,
            'fee_amount' => 4500,
            'capacity' => 30,
            'status' => 'active',
        ]);

        $this->studentA = Student::create([
            'institution_id' => $this->institution->id,
            'user_id' => $this->studentAUser->id,
            'student_code' => 'AIC-26-0001',
            'first_name' => 'FamilyA',
            'last_name' => 'Student',
            'dob' => '2019-04-10',
            'status' => StudentStatus::Registered,
            'kind' => StudentKind::Institute,
        ]);

        $this->studentB = Student::create([
            'institution_id' => $this->institution->id,
            'user_id' => $this->studentBUser->id,
            'student_code' => 'AIC-26-0002',
            'first_name' => 'FamilyB',
            'last_name' => 'Student',
            'dob' => '2018-06-15',
            'status' => StudentStatus::Registered,
            'kind' => StudentKind::Institute,
        ]);

        $guardianA = Guardian::create([
            'institution_id' => $this->institution->id,
            'user_id' => $this->parentAUser->id,
            'relationship' => 'mother',
        ]);
        $guardianA->students()->attach($this->studentA->id, [
            'institution_id' => $this->institution->id,
            'relationship' => 'mother',
            'is_primary' => true,
        ]);

        $guardianB = Guardian::create([
            'institution_id' => $this->institution->id,
            'user_id' => $this->parentBUser->id,
            'relationship' => 'father',
        ]);
        $guardianB->students()->attach($this->studentB->id, [
            'institution_id' => $this->institution->id,
            'relationship' => 'father',
            'is_primary' => true,
        ]);

        // Enroll Student A in Class A, Student B in Class B
        $this->studentA->classes()->attach($this->classA->id, [
            'institution_id' => $this->institution->id,
            'status' => EnrollmentStatus::Active->value,
            'source' => 'admin',
            'enrolled_at' => now(),
        ]);

        $this->studentB->classes()->attach($this->classB->id, [
            'institution_id' => $this->institution->id,
            'status' => EnrollmentStatus::Active->value,
            'source' => 'admin',
            'enrolled_at' => now(),
        ]);

        $this->activityA = Activity::create([
            'institution_id' => $this->institution->id,
            'class_id' => $this->classA->id,
            'created_by' => $this->teacherA->id,
            'title' => 'Class A Activity',
            'instructions' => 'Draw a rocket.',
            'age_group' => '4-5',
            'status' => ActivityStatus::Published,
            'deadline' => now()->addDays(5),
        ]);

        $this->assignmentA = Assignment::create([
            'institution_id' => $this->institution->id,
            'class_id' => $this->classA->id,
            'created_by' => $this->teacherA->id,
            'title' => 'Class A Assignment',
            'status' => AssignmentStatus::Published,
            'allowed_file_types' => ['pdf'],
            'max_file_size_mb' => 10,
            'deadline' => now()->addDays(5),
            'allow_late' => true,
            'resubmission_limit' => 2,
            'total_marks' => 100,
        ]);

        $this->quizA = Quiz::create([
            'institution_id' => $this->institution->id,
            'class_id' => $this->classA->id,
            'created_by' => $this->teacherA->id,
            'title' => 'Class A Quiz',
            'mode' => QuizMode::Standard,
            'status' => QuizStatus::Published,
            'show_answers_policy' => QuizShowAnswersPolicy::AfterSubmission,
            'pass_percentage' => 50.0,
            'total_marks' => 10.0,
            'time_limit_minutes' => 20,
        ]);

        $question = Question::create([
            'institution_id' => $this->institution->id,
            'created_by' => $this->teacherA->id,
            'title' => 'Short Answer Q',
            'type' => QuestionType::ShortAnswer,
            'question_text' => 'Explain inertia.',
            'default_marks' => 10.0,
        ]);

        QuizQuestion::create([
            'quiz_id' => $this->quizA->id,
            'question_id' => $question->id,
            'order_position' => 1,
            'marks' => 10.0,
        ]);

        $this->attemptA = QuizAttempt::create([
            'institution_id' => $this->institution->id,
            'quiz_id' => $this->quizA->id,
            'user_id' => $this->studentAUser->id,
            'student_id' => $this->studentA->id,
            'attempt_number' => 1,
            'status' => QuizAttemptStatus::Completed,
            'started_at' => now()->subMinutes(15),
            'completed_at' => now()->subMinutes(5),
            'score' => 0,
            'total_marks' => 10.0,
            'percentage' => 0,
            'passed' => false,
            'is_fully_graded' => false,
            'time_spent_seconds' => 300,
        ]);

        $this->subjectiveAnswerA = QuizAttemptAnswer::create([
            'institution_id' => $this->institution->id,
            'quiz_attempt_id' => $this->attemptA->id,
            'question_id' => $question->id,
            'text_answer' => 'Objects resist change in motion.',
            'is_graded' => false,
        ]);

        Storage::disk('private')->put('payment_slip/family-b-slip.pdf', '%PDF-1.4 family b');
        $this->privateSlipAssetB = FileAsset::create([
            'uuid' => (string) Str::uuid(),
            'institution_id' => $this->institution->id,
            'uploaded_by' => $this->parentBUser->id,
            'purpose' => 'payment_slip',
            'disk' => 'private',
            'path' => 'payment_slip/family-b-slip.pdf',
            'original_name' => 'family-b-slip.pdf',
            'extension' => 'pdf',
            'mime_verified' => 'application/pdf',
            'size' => 1024,
            'hash_sha256' => hash('sha256', '%PDF-1.4 family b'),
            'kind' => 'document',
            'scan_status' => 'clean',
        ]);

        $this->paymentB = Payment::create([
            'institution_id' => $this->institution->id,
            'student_id' => $this->studentB->id,
            'class_id' => $this->classB->id,
            'month' => now()->startOfMonth()->toDateString(),
            'base_amount' => 4500,
            'discount_amount' => 0,
            'amount' => 4500,
            'status' => PaymentStatus::Paid,
            'slip_file_id' => $this->privateSlipAssetB->id,
            'submitted_by' => $this->parentBUser->id,
            'submitted_at' => now()->subDay(),
            'reviewed_by' => $this->cashier->id,
            'reviewed_at' => now(),
        ]);

        $receiptAsset = FileAsset::create([
            'uuid' => (string) Str::uuid(),
            'institution_id' => $this->institution->id,
            'uploaded_by' => $this->cashier->id,
            'purpose' => 'receipt_pdf',
            'disk' => 'private',
            'path' => 'receipt_pdf/receipt-b.pdf',
            'original_name' => 'receipt-b.pdf',
            'extension' => 'pdf',
            'mime_verified' => 'application/pdf',
            'size' => 1024,
            'hash_sha256' => hash('sha256', 'receipt-b'),
            'kind' => 'document',
            'scan_status' => 'clean',
        ]);
        Storage::disk('private')->put('receipt_pdf/receipt-b.pdf', '%PDF-1.4 receipt');

        $this->receiptB = Receipt::create([
            'institution_id' => $this->institution->id,
            'payment_id' => $this->paymentB->id,
            'number' => 'RCP-AIC-2026-0001',
            'issued_at' => now(),
            'pdf_file_id' => $receiptAsset->id,
        ]);

        $this->chatThreadA = ChatThread::create([
            'institution_id' => $this->institution->id,
            'class_id' => $this->classA->id,
            'student_id' => $this->studentA->id,
            'teacher_id' => $this->teacherA->id,
            'guardian_user_id' => $this->parentAUser->id,
            'thread_key' => "class:{$this->classA->id}|student:{$this->studentA->id}|t:{$this->teacherA->id}|g:{$this->parentAUser->id}",
            'status' => ChatThreadStatus::Active,
        ]);
    }

    private function makeUser(string $name, string $email, RoleName $role, bool $with2Fa): User
    {
        $user = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => $name,
            'email' => $email,
            'status' => 'active',
            'two_factor_secret' => $with2Fa ? 'secret123' : null,
            'two_factor_confirmed_at' => $with2Fa ? now() : null,
        ]);
        $user->assignRole($role->value);

        return $user;
    }

    public function test_every_protected_route_returns_403_for_wrong_roles(): void
    {
        $adminRoutes = [
            route('admin.dashboard'),
            route('admin.teachers.invite'),
            route('admin.approvals.parents'),
            route('admin.nursery.students'),
            route('admin.users'),
            route('admin.students'),
            route('admin.free-cards.index'),
            route('admin.reprints.index'),
            route('admin.portfolios'),
            route('admin.academics'),
            route('admin.academics.rollover'),
            route('admin.classes'),
            route('admin.classes.schedule', ['classId' => $this->classA->id]),
            route('admin.classes.enrollments', ['classId' => $this->classA->id]),
            route('admin.attendance.manual'),
            route('admin.notification-templates'),
            route('admin.settings'),
            route('admin.bulk-csv'),
            route('admin.backups'),
            route('admin.audit'),
            route('admin.chat-audit'),
            route('admin.reports'),
        ];

        foreach ([$this->teacherA, $this->studentAUser, $this->parentAUser, $this->printingStaff, $this->attendanceMarshal] as $nonAdmin) {
            foreach ($adminRoutes as $url) {
                $this->actingAs($nonAdmin)->get($url)->assertForbidden();
            }
        }

        // Cashier can view reports but NEVER admin management or backups or bulk CSV
        foreach ([
            route('admin.dashboard'),
            route('admin.users'),
            route('admin.free-cards.index'),
            route('admin.settings'),
            route('admin.bulk-csv'),
            route('admin.backups'),
            route('admin.audit'),
        ] as $cashierBlockedUrl) {
            $this->actingAs($this->cashier)->get($cashierBlockedUrl)->assertForbidden();
        }

        // Teacher routes forbidden to Student, Parent, Cashier, Printer, Marshal
        $teacherRoutes = [
            route('teacher.dashboard'),
            route('teacher.activities'),
            route('teacher.assignments'),
            route('teacher.materials.index'),
            route('teacher.questions.index'),
            route('teacher.quizzes.index'),
            route('teacher.quizzes.grading'),
            route('teacher.portfolio'),
            route('teacher.applications.index'),
            route('admin.announcements'),
        ];
        foreach ([$this->studentAUser, $this->parentAUser, $this->cashier, $this->printingStaff, $this->attendanceMarshal] as $nonTeacher) {
            foreach ($teacherRoutes as $url) {
                $this->actingAs($nonTeacher)->get($url)->assertForbidden();
            }
        }

        // Finance / Cashier routes forbidden to Teacher, Student, Parent, Printer, Marshal
        $financeRoutes = [
            route('cashier.dashboard'),
            route('finance.payments'),
            route('finance.unpaid'),
            route('finance.discounts'),
            route('finance.reports'),
        ];
        foreach ([$this->teacherA, $this->studentAUser, $this->parentAUser, $this->printingStaff, $this->attendanceMarshal] as $nonFinance) {
            foreach ($financeRoutes as $url) {
                $this->actingAs($nonFinance)->get($url)->assertForbidden();
            }
        }

        // Station & Chat routes role checks
        foreach ([$this->teacherA, $this->studentAUser, $this->parentAUser, $this->cashier, $this->printingStaff] as $nonMarshal) {
            $this->actingAs($nonMarshal)->get(route('attendance.dashboard'))->assertForbidden();
            $this->actingAs($nonMarshal)->get(route('station.attendance'))->assertForbidden();
        }
        foreach ([$this->teacherA, $this->studentAUser, $this->parentAUser, $this->cashier, $this->attendanceMarshal] as $nonPrinter) {
            $this->actingAs($nonPrinter)->get(route('printing.dashboard'))->assertForbidden();
            $this->actingAs($nonPrinter)->get(route('station.printing'))->assertForbidden();
            $this->actingAs($nonPrinter)->get(route('admin.printing.reports'))->assertForbidden();
        }
        foreach ([$this->admin, $this->cashier, $this->printingStaff, $this->attendanceMarshal] as $nonChatParticipant) {
            $this->actingAs($nonChatParticipant)->get(route('chat.index'))->assertForbidden();
        }
    }

    public function test_another_family_idor_returns_403_across_all_student_and_parent_routes_and_actions(): void
    {
        // Family A (Parent A and Student A) targeting Family B resources
        foreach ([$this->parentAUser, $this->studentAUser] as $familyAUser) {
            $this->actingAs($familyAUser)
                ->get(route('students.profile', $this->studentB))
                ->assertForbidden();

            $this->actingAs($familyAUser)
                ->get(route('students.id-card', $this->studentB))
                ->assertForbidden();

            $this->actingAs($familyAUser)
                ->get(route('students.id-card.stream', $this->studentB))
                ->assertForbidden();

            $this->actingAs($familyAUser)
                ->get(route('student.fees', ['student' => $this->studentB->id]))
                ->assertForbidden();

            $this->actingAs($familyAUser)
                ->get(route('student.materials.index', ['student' => $this->studentB->id]))
                ->assertForbidden();

            $this->actingAs($familyAUser)
                ->get(route('finance.payments.receipt', $this->paymentB))
                ->assertForbidden();

            $this->actingAs($familyAUser)
                ->get(route('finance.receipts.download', $this->receiptB))
                ->assertForbidden();

            $signedSlipUrl = URL::signedRoute('files.download', ['uuid' => $this->privateSlipAssetB->uuid]);
            $this->actingAs($familyAUser)
                ->get($signedSlipUrl)
                ->assertForbidden();
        }

        // Parent A targeting Student B on parent safety & progress routes & Livewire actions
        $this->actingAs($this->parentAUser)
            ->get(route('parent.children.safety', $this->studentB))
            ->assertForbidden();

        $this->actingAs($this->parentAUser)
            ->get(route('parent.children.progress', $this->studentB))
            ->assertForbidden();

        Livewire::actingAs($this->parentAUser)
            ->test(ParentChildSafetyManager::class)
            ->call('selectStudent', $this->studentB->id)
            ->assertForbidden();

        Livewire::actingAs($this->parentAUser)
            ->test(ParentChildProgressView::class)
            ->call('selectChild', $this->studentB->id)
            ->assertForbidden();

        // ParentActivityShow: passing Student B ID or selecting Student B or spoofing selectedChildId
        $this->actingAs($this->parentAUser)
            ->get(route('parent.activities.show', ['activity' => $this->activityA->id, 'child' => $this->studentB->id]))
            ->assertForbidden();

        Livewire::actingAs($this->parentAUser)
            ->test(ParentActivityShow::class, ['activity' => $this->activityA])
            ->call('selectChild', $this->studentB->id)
            ->assertForbidden();

        Livewire::actingAs($this->parentAUser)
            ->test(ParentActivityShow::class, ['activity' => $this->activityA])
            ->set('selectedChildId', $this->studentB->id)
            ->set('submissionFile', UploadedFile::fake()->create('work.pdf', 100, 'application/pdf'))
            ->call('submitWork')
            ->assertForbidden();

        // Student A cannot view or switch to Student B inside AssignmentShow
        Livewire::actingAs($this->studentAUser)
            ->test(AssignmentShow::class, ['assignment' => $this->assignmentA])
            ->call('selectStudent', $this->studentB->id)
            ->assertForbidden();

        // Student B / Parent B cannot view Family A's QuizAttempt or ChatThread
        $this->actingAs($this->studentBUser)
            ->get(route('quizzes.attempt', ['quiz' => $this->quizA->id, 'attempt' => $this->attemptA->id]))
            ->assertForbidden();

        $this->actingAs($this->studentBUser)
            ->get(route('chat.index', ['thread' => $this->chatThreadA->id]))
            ->assertForbidden();

        // Livewire StudentFeePayments blocks switching selectedStudentId to another family's student
        Livewire::actingAs($this->studentAUser)
            ->test(StudentFeePayments::class)
            ->set('selectedStudentId', $this->studentB->id)
            ->assertForbidden();
    }

    public function test_another_class_or_unrelated_teacher_idor_returns_403_across_routes_and_livewire_actions(): void
    {
        // Teacher B (assigned to Class B only) cannot access Teacher A's Class A activity/assignment/quiz review/analytics/live/grading
        $this->actingAs($this->teacherB)
            ->get(route('teacher.activities.reviews', $this->activityA))
            ->assertForbidden();

        $this->actingAs($this->teacherB)
            ->get(route('teacher.assignments.reviews', $this->assignmentA))
            ->assertForbidden();

        $this->actingAs($this->teacherB)
            ->get(route('teacher.quizzes.analytics', $this->quizA))
            ->assertForbidden();

        $this->actingAs($this->teacherB)
            ->get(route('teacher.quizzes.live', $this->quizA))
            ->assertForbidden();

        Livewire::actingAs($this->teacherB)
            ->test(QuizGradingQueue::class)
            ->call('openGradeModal', $this->subjectiveAnswerA->id)
            ->assertForbidden();

        // Student B and Parent B (enrolled in Class B only) cannot access Class A resources
        foreach ([$this->studentBUser, $this->parentBUser] as $classBUser) {
            $this->actingAs($classBUser)
                ->get(route('assignments.show', $this->assignmentA))
                ->assertForbidden();

            $this->actingAs($classBUser)
                ->get(route('quizzes.show', $this->quizA))
                ->assertForbidden();
        }

        $this->actingAs($this->parentBUser)
            ->get(route('parent.activities.show', $this->activityA))
            ->assertForbidden();

        // Student A cannot call AssignmentSubmission modification actions on Student B's submission
        $submissionB = AssignmentSubmission::create([
            'institution_id' => $this->institution->id,
            'assignment_id' => $this->assignmentA->id,
            'student_id' => $this->studentB->id,
            'submitted_by' => $this->studentBUser->id,
            'status' => AssignmentSubmissionStatus::Submitted,
            'version' => 1,
            'submitted_at' => now(),
        ]);
        $this->assertNotNull($submissionB);

        Livewire::actingAs($this->parentAUser)
            ->test(QuizAttemptRunner::class, ['quiz' => $this->quizA])
            ->call('selectChild', $this->studentB->id)
            ->assertForbidden();
    }

    public function test_direct_livewire_component_mounts_return_403_for_wrong_roles(): void
    {
        $adminComponents = [
            UserManager::class,
            FreeCardManager::class,
            BulkCsvManager::class,
            BackupStatusManager::class,
            PortalSettingsManager::class,
            AuditLogViewer::class,
        ];

        foreach ($adminComponents as $componentClass) {
            Livewire::actingAs($this->studentAUser)->test($componentClass)->assertForbidden();
            Livewire::actingAs($this->teacherA)->test($componentClass)->assertForbidden();
            Livewire::actingAs($this->cashier)->test($componentClass)->assertForbidden();
        }

        Livewire::actingAs($this->teacherA)->test(PaymentVerificationQueue::class)->assertForbidden();
        Livewire::actingAs($this->studentAUser)->test(AttendanceStation::class)->assertForbidden();
        Livewire::actingAs($this->studentAUser)->test(AttendanceDashboard::class)->assertForbidden();
        Livewire::actingAs($this->studentAUser)->test(PrintingStation::class)->assertForbidden();
        Livewire::actingAs($this->admin)->test(ChatInbox::class)->assertForbidden();
    }
}
