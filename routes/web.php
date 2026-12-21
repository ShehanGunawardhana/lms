<?php

use App\Enums\RoleName;
use App\Http\Controllers\AttendanceScanController;
use App\Http\Controllers\ChunkUploadController;
use App\Http\Controllers\DataPrivacyController;
use App\Http\Controllers\FileDownloadController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\MaterialFileController;
use App\Http\Controllers\PhoneVerificationController;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\ReceiptController;
use App\Http\Controllers\StudentIdCardController;
use App\Http\Responses\LoginResponse;
use App\Livewire\Admin\AcademicRolloverManager;
use App\Livewire\Admin\AcademicStructureManager;
use App\Livewire\Admin\AnnouncementManager;
use App\Livewire\Admin\AttendanceReportManager;
use App\Livewire\Admin\AuditLogViewer;
use App\Livewire\Admin\BackupStatusManager;
use App\Livewire\Admin\BulkCsvManager;
use App\Livewire\Admin\ChatAuditViewer;
use App\Livewire\Admin\ClassEnrollmentManager;
use App\Livewire\Admin\ClassManager;
use App\Livewire\Admin\ClassScheduleManager;
use App\Livewire\Admin\DailyPrintReport;
use App\Livewire\Admin\DataPrivacyManager;
use App\Livewire\Admin\FreeCardManager;
use App\Livewire\Admin\ManualAttendanceManager;
use App\Livewire\Admin\NotificationTemplateManager;
use App\Livewire\Admin\NurseryStudentManager;
use App\Livewire\Admin\ParentApprovalsQueue;
use App\Livewire\Admin\PortalSettingsManager;
use App\Livewire\Admin\PortfolioReviewQueue;
use App\Livewire\Admin\ReportsHub;
use App\Livewire\Admin\ReprintApprovalQueue;
use App\Livewire\Admin\StudentRegistrationManager;
use App\Livewire\Admin\TeacherInvite;
use App\Livewire\Admin\UserManager;
use App\Livewire\Attendance\AttendanceDashboard;
use App\Livewire\Auth\AcceptInvitation;
use App\Livewire\Auth\StudentActivation;
use App\Livewire\Auth\TwoFactorSetup;
use App\Livewire\Finance\DiscountManager;
use App\Livewire\Finance\MonthlyCollectionReport;
use App\Livewire\Finance\PaymentVerificationQueue;
use App\Livewire\Finance\StudentFeePayments;
use App\Livewire\Finance\UnpaidStudentsManager;
use App\Livewire\Parent\ParentActivityFeed;
use App\Livewire\Parent\ParentActivityShow;
use App\Livewire\Parent\ParentChildProgressView;
use App\Livewire\Parent\ParentChildSafetyManager;
use App\Livewire\Profile\UserProfileManager;
use App\Livewire\Public\ClassCatalog;
use App\Livewire\Public\LecturerDirectory;
use App\Livewire\Public\LecturerPortfolioPage;
use App\Livewire\Public\PublicApplicationForm;
use App\Livewire\Shared\AnnouncementBoard;
use App\Livewire\Shared\ChatInbox;
use App\Livewire\Shared\NotificationCentre;
use App\Livewire\Station\AttendanceStation;
use App\Livewire\Station\PrintingStation;
use App\Livewire\Student\AssignmentList;
use App\Livewire\Student\AssignmentShow;
use App\Livewire\Student\LiveQuizRunner;
use App\Livewire\Student\MaterialsLibrary;
use App\Livewire\Student\QuizAttemptRunner;
use App\Livewire\Student\StudentDashboard;
use App\Livewire\Student\StudentProfile;
use App\Livewire\Teacher\ActivityManager;
use App\Livewire\Teacher\ActivityReviewManager;
use App\Livewire\Teacher\AssignmentManager;
use App\Livewire\Teacher\AssignmentReviewManager;
use App\Livewire\Teacher\LecturerApplicationQueue;
use App\Livewire\Teacher\LiveQuizConsole;
use App\Livewire\Teacher\MaterialManager;
use App\Livewire\Teacher\PortfolioEditor;
use App\Livewire\Teacher\QuestionBank;
use App\Livewire\Teacher\QuizAnalytics;
use App\Livewire\Teacher\QuizBuilder;
use App\Livewire\Teacher\QuizGradingQueue;
use App\Livewire\Teacher\TeacherDashboard;
use App\Models\Institution;
use App\Models\User;
use App\Services\RoleDashboardAnalyticsService;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    $institution = current_institution() ?? Institution::first();

    return view('welcome', compact('institution'));
})->name('home');

Route::get('/about', function () {
    $institution = current_institution() ?? Institution::first();

    return view('about', compact('institution'));
})->name('public.about');

Route::get('/offline', function () {
    return view('offline');
})->name('offline');

Route::get('/locale/{locale}', [LocaleController::class, 'switch'])
    ->name('locale.switch');

// Teacher / User Invitation Acceptance
Route::get('/invitation/{token}', AcceptInvitation::class)
    ->middleware('throttle:public-submissions')
    ->name('invitation.accept');

// Public Faculty Directory & Class Listings (§5.5, T-2.4)
Route::get('/lecturers', LecturerDirectory::class)->name('public.lecturers');
Route::get('/lecturers/{id}', LecturerPortfolioPage::class)->name('public.lecturers.show');
Route::get('/classes', ClassCatalog::class)->name('public.classes');

// Public Student Admission Application Form (§5.3, T-7.1)
Route::get('/apply/{classId?}', PublicApplicationForm::class)
    ->middleware('throttle:public-submissions')
    ->name('public.apply');

// Student Portal Self-Service Account Activation (§7.2, T-7.8)
Route::get('/student/activate', StudentActivation::class)
    ->middleware(['guest', 'throttle:public-submissions'])
    ->name('student.activate');

// Authenticated Routes
Route::middleware(['auth'])->group(function () {
    // Awaiting Approval Screen (for pending parents/users)
    Route::get('/awaiting-approval', function () {
        /** @var User|null $user */
        $user = auth()->user();
        $profile = $user !== null ? $user->parentProfile()->with('children')->first() : null;

        return view('auth.awaiting-approval', [
            'user' => $user,
            'profile' => $profile,
        ]);
    })->name('awaiting-approval');

    // Phone verification via SMS OTP (§5.2)
    Route::post('/verification/phone/send', [PhoneVerificationController::class, 'sendOtp'])
        ->middleware('throttle:phone-verification')
        ->name('verification.phone.send');
    Route::post('/verification/phone/verify', [PhoneVerificationController::class, 'verifyOtp'])
        ->middleware('throttle:phone-verification')
        ->name('verification.phone.verify');

    // Two-Factor Authentication Management
    Route::get('/user/two-factor-setup', TwoFactorSetup::class)
        ->name('two-factor.setup');

    // User Profile, Security, Language & Notification Preferences (§1.7)
    Route::get('/user/profile', UserProfileManager::class)
        ->name('profile.show');

    // Central Dashboard Redirect (routes user to their specific dashboard based on role)
    Route::get('/dashboard', function () {
        $user = auth()->user();
        if ($user && $user->isPending()) {
            return redirect()->route('awaiting-approval');
        }

        return redirect(app(LoginResponse::class)->getRedirectUrlForUser($user));
    })->name('dashboard');

    // Role-specific Dashboards
    Route::get('/admin/dashboard', function (RoleDashboardAnalyticsService $analytics) {
        /** @var User|null $user */
        $user = auth()->user();
        $institutionId = (int) (current_institution_id() ?? ($user !== null ? $user->institution_id : null) ?? 1);

        return view('dashboards.admin', [
            'analytics' => $analytics->getAdminAnalytics($institutionId),
        ]);
    })->middleware(['role:super_admin|admin', 'two_factor.enforce'])->name('admin.dashboard');

    // Faculty & User Management
    Route::get('/admin/teachers/invite', TeacherInvite::class)
        ->middleware(['role:super_admin|admin', 'two_factor.enforce'])
        ->name('admin.teachers.invite');

    // Parent Approvals Queue (§5.2)
    Route::get('/admin/approvals/parents', ParentApprovalsQueue::class)
        ->middleware(['role:super_admin|admin', 'two_factor.enforce'])
        ->name('admin.approvals.parents');

    // Nursery Students & Guardians Roster (§6.5, T-1.6)
    Route::get('/admin/nursery/students', NurseryStudentManager::class)
        ->middleware(['role:super_admin|admin', 'two_factor.enforce'])
        ->name('admin.nursery.students');

    // Admin User Directory (§4, §13, T-1.9)
    Route::get('/admin/users', UserManager::class)
        ->middleware(['role:super_admin|admin', 'two_factor.enforce'])
        ->name('admin.users');

    // Institute Student Registration & Registry (§5.3, §7.3, T-7.3)
    Route::get('/admin/students', StudentRegistrationManager::class)
        ->middleware(['role:super_admin|admin', 'two_factor.enforce'])
        ->name('admin.students');

    // Printable Student ID Card PDF (§7.3, T-7.5) & Lost Card Reissuance (§7.3, T-7.6)
    Route::get('/admin/students/{student}/id-card', [StudentIdCardController::class, 'download'])
        ->middleware(['role:super_admin|admin', 'two_factor.enforce'])
        ->name('admin.students.id-card');
    Route::post('/admin/students/{student}/id-card/reissue', [StudentIdCardController::class, 'reissue'])
        ->middleware(['role:super_admin|admin', 'two_factor.enforce'])
        ->name('admin.students.id-card.reissue');
    Route::post('/admin/students/{student}/id-card/revoke', [StudentIdCardController::class, 'revoke'])
        ->middleware(['role:super_admin|admin', 'two_factor.enforce'])
        ->name('admin.students.id-card.revoke');
    Route::get('/students/{student}/id-card', [StudentIdCardController::class, 'download'])
        ->middleware(['two_factor.enforce'])
        ->name('students.id-card');
    Route::get('/students/{student}/id-card/stream', [StudentIdCardController::class, 'stream'])
        ->middleware(['two_factor.enforce'])
        ->name('students.id-card.stream');

    // Student Private Profile (§7.2, T-7.7)
    Route::get('/students/{student}/profile', StudentProfile::class)
        ->middleware(['two_factor.enforce'])
        ->name('students.profile');
    Route::get('/student/profile', StudentProfile::class)
        ->middleware(['two_factor.enforce'])
        ->name('student.profile');

    // Free-Card Management (§5.4, T-7.9)
    Route::get('/admin/free-cards', FreeCardManager::class)
        ->middleware(['role:super_admin|admin', 'two_factor.enforce'])
        ->name('admin.free-cards.index');

    // Printing Reprint Approval Queue (§7.7, T-11.3)
    Route::get('/admin/reprints', ReprintApprovalQueue::class)
        ->middleware(['role:super_admin|admin', 'two_factor.enforce'])
        ->name('admin.reprints.index');

    // Daily Print Report & Print Audit Trail (§7.7, §13, T-11.4)
    Route::get('/admin/printing/reports', DailyPrintReport::class)
        ->middleware(['role:super_admin|admin|printing_staff', 'two_factor.enforce'])
        ->name('admin.printing.reports');

    // Lecturer Portfolio Approval Queue (§5.5, T-2.3)
    Route::get('/admin/portfolios', PortfolioReviewQueue::class)
        ->middleware(['role:super_admin|admin', 'two_factor.enforce'])
        ->name('admin.portfolios');

    // Academic Structure: Years, Terms & Batches (§7.1, T-3.1)
    Route::get('/admin/academics', AcademicStructureManager::class)
        ->middleware(['role:super_admin|admin', 'two_factor.enforce'])
        ->name('admin.academics');

    // Year-End Academic Rollover Wizard (§7.1, T-3.7)
    Route::get('/admin/academics/rollover', AcademicRolloverManager::class)
        ->middleware(['role:super_admin|admin', 'two_factor.enforce'])
        ->name('admin.academics.rollover');

    // Classes Management CRUD (§7.1, T-3.2)
    Route::get('/admin/classes', ClassManager::class)
        ->middleware(['role:super_admin|admin', 'two_factor.enforce'])
        ->name('admin.classes');

    // Class Schedules & Session Generator (§7.1, T-3.3)
    Route::get('/admin/classes/{classId}/schedule', ClassScheduleManager::class)
        ->middleware(['role:super_admin|admin', 'two_factor.enforce'])
        ->name('admin.classes.schedule');

    // Class Student Enrollments & Roster (§7.1, T-3.5)
    Route::get('/admin/classes/{classId}/enrollments', ClassEnrollmentManager::class)
        ->middleware(['role:super_admin|admin', 'two_factor.enforce'])
        ->name('admin.classes.enrollments');

    // Teacher & Faculty Workspace Dashboard (§4, §7.1, T-3.6)
    Route::get('/teacher/dashboard', TeacherDashboard::class)
        ->middleware('role:teacher')
        ->name('teacher.dashboard');

    // Nursery Module Activities Manager (§6.1, T-4.1)
    Route::get('/teacher/activities', ActivityManager::class)
        ->middleware(['role:super_admin|admin|teacher', 'two_factor.enforce'])
        ->name('teacher.activities');

    // Nursery Module Teacher Submissions Review Screen (§6.4, T-4.7)
    Route::get('/teacher/activities/{activity}/reviews', ActivityReviewManager::class)
        ->middleware(['role:super_admin|admin|teacher', 'two_factor.enforce'])
        ->name('teacher.activities.reviews');

    // Assignments Manager (§8, T-5.1)
    Route::get('/teacher/assignments', AssignmentManager::class)
        ->middleware(['role:super_admin|admin|teacher', 'two_factor.enforce'])
        ->name('teacher.assignments');

    // Assignment Submissions Review Screen (§8, T-5.4)
    Route::get('/teacher/assignments/{assignment}/reviews', AssignmentReviewManager::class)
        ->middleware(['role:super_admin|admin|teacher', 'two_factor.enforce'])
        ->name('teacher.assignments.reviews');

    // Lecture Materials Manager (§7.6, T-10.1)
    Route::get('/teacher/materials', MaterialManager::class)
        ->middleware(['role:super_admin|admin|teacher', 'two_factor.enforce'])
        ->name('teacher.materials.index');

    // Question Bank with Tags & All Question Types (§9, T-6.1)
    Route::get('/teacher/question-bank', QuestionBank::class)
        ->middleware(['role:super_admin|admin|teacher', 'two_factor.enforce'])
        ->name('teacher.questions.index');

    // Quiz Builder & Quizzes Management (§9, T-6.3)
    Route::get('/teacher/quizzes', QuizBuilder::class)
        ->middleware(['role:super_admin|admin|teacher', 'two_factor.enforce'])
        ->name('teacher.quizzes.index');

    // Quiz Manual Marking Queue (§9, T-6.6)
    Route::get('/teacher/quizzes/grading/{quiz?}', QuizGradingQueue::class)
        ->middleware(['role:super_admin|admin|teacher', 'two_factor.enforce'])
        ->name('teacher.quizzes.grading');

    // Quiz Results & Analytics (§9, T-6.8)
    Route::get('/teacher/quizzes/{quiz}/analytics', QuizAnalytics::class)
        ->middleware(['role:super_admin|admin|teacher', 'two_factor.enforce'])
        ->name('teacher.quizzes.analytics');

    // Live Classroom Quiz Run Console (§7.8, T-12.1)
    Route::get('/teacher/quizzes/{quiz}/live/{run?}', LiveQuizConsole::class)
        ->middleware(['role:super_admin|admin|teacher', 'two_factor.enforce'])
        ->name('teacher.quizzes.live');

    // Quizzes route handler
    Route::get('/quizzes', function () {
        return redirect()->route('teacher.quizzes.index');
    })->middleware(['auth'])->name('quizzes.index');

    // Quiz Runner & Attempts (§9, T-6.4)
    Route::get('/quizzes/{quiz}', QuizAttemptRunner::class)
        ->middleware(['auth'])
        ->name('quizzes.show');

    Route::get('/quizzes/{quiz}/attempt/{attempt?}', QuizAttemptRunner::class)
        ->middleware(['auth'])
        ->name('quizzes.attempt');

    Route::get('/student/quizzes/{quiz}', QuizAttemptRunner::class)
        ->middleware(['auth'])
        ->name('student.quizzes.show');

    // Student & Parent Coursework Assignments Hub (§8, T-5.5)
    Route::get('/student/assignments', AssignmentList::class)
        ->middleware(['auth'])
        ->name('student.assignments.index');

    Route::get('/assignments', function () {
        /** @var User|null $user */
        $user = auth()->user();
        if ($user !== null && ($user->hasRole(RoleName::Student->value) || $user->hasRole(RoleName::Parent->value))) {
            return redirect()->route('student.assignments.index');
        }

        return redirect()->route('teacher.assignments');
    })->middleware(['auth'])->name('assignments.index');

    // Assignment Show & Submissions (§8, T-5.2)
    Route::get('/assignments/{assignment}', AssignmentShow::class)
        ->middleware(['auth'])
        ->name('assignments.show');

    Route::get('/student/assignments/{assignment}', AssignmentShow::class)
        ->middleware(['auth'])
        ->name('student.assignments.show');

    Route::get('/activities', function () {
        /** @var User|null $user */
        $user = auth()->user();
        if ($user !== null && $user->hasRole(RoleName::Parent->value)) {
            return redirect()->route('parent.activities');
        }

        return redirect()->route('teacher.activities');
    })->middleware(['auth'])->name('activities.index');

    // Nursery Module Parent Activity Feed & Show (§6.6, T-4.4)
    Route::get('/parent/activities', ParentActivityFeed::class)
        ->middleware('role:parent')
        ->name('parent.activities');

    Route::get('/parent/activities/{activity}', ParentActivityShow::class)
        ->middleware('role:parent')
        ->name('parent.activities.show');

    // Nursery Module Parent Child Health & Safety Manager (§6.5, T-4.8)
    Route::get('/parent/safety/{student?}', ParentChildSafetyManager::class)
        ->middleware('role:parent')
        ->name('parent.safety');

    Route::get('/parent/children/{student}/safety', ParentChildSafetyManager::class)
        ->middleware('role:parent')
        ->name('parent.children.safety');

    // Nursery Module Parent Child Learning Progress & Milestones (§6.6, T-4.9)
    Route::get('/parent/progress/{student?}', ParentChildProgressView::class)
        ->middleware('role:parent')
        ->name('parent.progress');

    Route::get('/parent/children/{student}/progress', ParentChildProgressView::class)
        ->middleware('role:parent')
        ->name('parent.children.progress');

    // Lecturer Portfolio Editor (§5.5, T-2.2)
    Route::get('/teacher/portfolio', PortfolioEditor::class)
        ->middleware('role:teacher')
        ->name('teacher.portfolio');

    // Lecturer Class Applications Queue & Review (§5.3, T-7.2)
    Route::get('/teacher/applications', LecturerApplicationQueue::class)
        ->middleware(['role:super_admin|admin|teacher', 'two_factor.enforce'])
        ->name('teacher.applications.index');

    Route::get('/parent/dashboard', function (RoleDashboardAnalyticsService $analytics) {
        /** @var User $user */
        $user = auth()->user();
        $institutionId = (int) (current_institution_id() ?? $user->institution_id ?? 1);

        return view('dashboards.parent', [
            'analytics' => $analytics->getParentAnalytics($user, $institutionId),
        ]);
    })->middleware('role:parent')->name('parent.dashboard');

    Route::get('/student/dashboard', StudentDashboard::class)
        ->middleware(['role:student', 'two_factor.enforce'])
        ->name('student.dashboard');

    // Monthly Fees & Payment Slip Upload (§7.5, T-9.2)
    Route::get('/student/fees/{student?}', StudentFeePayments::class)
        ->middleware(['role:super_admin|admin|cashier|student|parent', 'two_factor.enforce'])
        ->name('student.fees');

    // Student Lecture Materials Library Grouped by Month & Session (§7.6, T-10.3)
    Route::get('/student/materials/{student?}', MaterialsLibrary::class)
        ->middleware(['role:super_admin|admin|student|parent', 'two_factor.enforce'])
        ->name('student.materials.index');

    // Student Live In-Class Quiz Room (§7.8, T-12.2)
    Route::get('/student/live-quiz/{run?}', LiveQuizRunner::class)
        ->middleware(['role:student'])
        ->name('student.live-quiz');

    Route::get('/cashier/dashboard', PaymentVerificationQueue::class)
        ->middleware(['role:super_admin|admin|cashier', 'two_factor.enforce'])
        ->name('cashier.dashboard');

    // Payment Slip Verification Queue (§7.5, T-9.3)
    Route::get('/finance/payments', PaymentVerificationQueue::class)
        ->middleware(['role:super_admin|admin|cashier', 'two_factor.enforce'])
        ->name('finance.payments');

    // Unpaid Students & Fee Reminders (§7.5, T-9.5)
    Route::get('/finance/unpaid', UnpaidStudentsManager::class)
        ->middleware(['role:super_admin|admin|cashier', 'two_factor.enforce'])
        ->name('finance.unpaid');

    // Fee Discounts Management — Sibling, Half-Fee, Merit & Custom (§7.5, T-9.6)
    Route::get('/finance/discounts', DiscountManager::class)
        ->middleware(['role:super_admin|admin|cashier', 'two_factor.enforce'])
        ->name('finance.discounts');

    // Monthly Collection & Unpaid Fee Report (§13, T-9.7)
    Route::get('/finance/reports', MonthlyCollectionReport::class)
        ->middleware(['role:super_admin|admin|cashier', 'two_factor.enforce'])
        ->name('finance.reports');

    // Official Fee Receipt PDF Downloads (§7.5, T-9.4)
    Route::get('/finance/receipts/{receipt}/download', [ReceiptController::class, 'download'])
        ->name('finance.receipts.download');

    Route::get('/finance/payments/{payment}/receipt', [ReceiptController::class, 'forPayment'])
        ->name('finance.payments.receipt');

    Route::get('/printing/dashboard', function (RoleDashboardAnalyticsService $analytics) {
        /** @var User|null $user */
        $user = auth()->user();
        $institutionId = (int) (current_institution_id() ?? ($user !== null ? $user->institution_id : null) ?? 1);

        return view('dashboards.printing', [
            'analytics' => $analytics->getPrintingAnalytics($institutionId),
        ]);
    })->middleware('role:super_admin|admin|printing_staff')->name('printing.dashboard');

    Route::get('/attendance/dashboard', AttendanceDashboard::class)
        ->middleware(['role:super_admin|admin|attendance_marshal', 'two_factor.enforce'])
        ->name('attendance.dashboard');

    // Manual Attendance Management & Overrides (§7.4, T-8.4)
    Route::get('/admin/attendance/manual', ManualAttendanceManager::class)
        ->middleware(['role:super_admin|admin', 'two_factor.enforce'])
        ->name('admin.attendance.manual');

    // Attendance Reports & Parent Absence Alerts (§7.4, §13, T-8.5)
    Route::get('/admin/attendance/reports', AttendanceReportManager::class)
        ->middleware(['role:super_admin|admin|attendance_marshal|teacher', 'two_factor.enforce'])
        ->name('admin.attendance.reports');

    // Station Mode (Kiosk) Routes (§7.4, T-8.2, T-8.3)
    Route::get('/station/attendance', AttendanceStation::class)
        ->middleware(['role:super_admin|admin|attendance_marshal', 'two_factor.enforce'])
        ->name('station.attendance');

    Route::post('/station/attendance/scan', [AttendanceScanController::class, 'scan'])
        ->middleware(['role:super_admin|admin|attendance_marshal', 'two_factor.enforce', 'throttle:attendance-scan'])
        ->name('station.attendance.scan');

    // Printing Counter Station (§7.7, T-11.2)
    Route::get('/station/printing', PrintingStation::class)
        ->middleware(['role:super_admin|admin|printing_staff', 'two_factor.enforce'])
        ->name('station.printing');

    // Private 1:1 Class Chat (§11, T-13.2)
    Route::get('/chat/{thread?}', ChatInbox::class)
        ->middleware(['role:teacher|parent|student'])
        ->name('chat.index');

    // Institution, Class & Group Announcements (§12, T-14.2)
    Route::get('/announcements', AnnouncementBoard::class)
        ->middleware(['two_factor.enforce'])
        ->name('announcements.index');

    Route::get('/admin/announcements', AnnouncementManager::class)
        ->middleware(['role:super_admin|admin|teacher', 'two_factor.enforce'])
        ->name('admin.announcements');

    // In-App Notification Centre & PWA Web Push Subscriptions (§12, T-14.3)
    Route::get('/notifications', NotificationCentre::class)
        ->middleware(['two_factor.enforce'])
        ->name('notifications.index');

    Route::post('/notifications/push-subscriptions', [PushSubscriptionController::class, 'store'])
        ->name('push-subscriptions.store');

    Route::delete('/notifications/push-subscriptions', [PushSubscriptionController::class, 'destroy'])
        ->name('push-subscriptions.destroy');

    // File Management
    Route::post('/files/upload/chunk', [ChunkUploadController::class, 'upload'])
        ->middleware('throttle:file-uploads')
        ->name('files.chunk-upload');

    Route::get('/files/download/{uuid}', [FileDownloadController::class, 'download'])
        ->name('files.download')
        ->middleware(['signed', 'throttle:file-downloads']);

    // Lecture Material Signed Download & HTTP Byte-Range Video/Media Streaming (§7.6, §10, T-10.4)
    Route::get('/materials/{material}/download', [MaterialFileController::class, 'download'])
        ->name('materials.download')
        ->middleware(['signed', 'two_factor.enforce', 'throttle:file-downloads']);

    Route::get('/materials/{material}/stream', [MaterialFileController::class, 'stream'])
        ->name('materials.stream')
        ->middleware(['signed', 'two_factor.enforce']);

    // Admin Tools
    Route::get('/admin/audit', AuditLogViewer::class)
        ->middleware(['permission:audit.view', 'two_factor.enforce'])
        ->name('admin.audit');

    // Admin Private Chat Audit & Flagged Reports (§11, §14, T-13.4)
    Route::get('/admin/chat-audit/{thread?}', ChatAuditViewer::class)
        ->middleware(['permission:chat.audit', 'two_factor.enforce'])
        ->name('admin.chat-audit');

    // Admin Notification Templates (§13, T-14.4)
    Route::get('/admin/notification-templates', NotificationTemplateManager::class)
        ->middleware(['permission:settings.manage', 'two_factor.enforce'])
        ->name('admin.notification-templates');

    // Institution & Portal Settings (§13, §19, T-15.1)
    Route::get('/admin/settings', PortalSettingsManager::class)
        ->middleware(['permission:settings.manage', 'two_factor.enforce'])
        ->name('admin.settings');

    // Unified Reports & Exports Hub (§13, T-15.2)
    Route::get('/admin/reports', ReportsHub::class)
        ->middleware(['permission:reports.view', 'two_factor.enforce'])
        ->name('admin.reports');

    // Bulk CSV Import & Export Tool (§13, T-15.3)
    Route::get('/admin/bulk-data', BulkCsvManager::class)
        ->middleware(['role:super_admin|admin', 'two_factor.enforce'])
        ->name('admin.bulk-csv');

    // Student & Guardian Data Privacy Exports & Erasure (§14, T-16.5)
    Route::get('/privacy/export/self', [DataPrivacyController::class, 'exportSelf'])
        ->middleware(['two_factor.enforce', 'throttle:file-downloads'])
        ->name('privacy.export.self');

    Route::get('/privacy/export/student/{student}', [DataPrivacyController::class, 'exportStudent'])
        ->middleware(['two_factor.enforce', 'throttle:file-downloads'])
        ->name('privacy.export.student');

    Route::get('/admin/privacy', DataPrivacyManager::class)
        ->middleware(['role:super_admin|admin', 'two_factor.enforce'])
        ->name('admin.privacy');

    // System Backup Schedule & Status Console (§15, T-15.6)
    Route::get('/admin/backups', BackupStatusManager::class)
        ->middleware(['role:super_admin|admin', 'two_factor.enforce'])
        ->name('admin.backups');
});
