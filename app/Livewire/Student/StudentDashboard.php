<?php

declare(strict_types=1);

namespace App\Livewire\Student;

use App\Enums\AssignmentStatus;
use App\Enums\QuizAttemptStatus;
use App\Enums\QuizStatus;
use App\Enums\RoleName;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\Student;
use App\Models\User;
use App\Services\QrService;
use App\Services\RoleDashboardAnalyticsService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class StudentDashboard extends Component
{
    use AuthorizesRequests;

    public ?Student $student = null;

    public bool $hasStudentRecord = false;

    public bool $showQrModal = false;

    public ?string $qrSvg = null;

    public int $enrolledClassesCount = 0;

    public int $pendingAssignmentsCount = 0;

    public int $submittedAssignmentsCount = 0;

    public int $availableQuizzesCount = 0;

    public int $completedQuizzesCount = 0;

    public string $attendanceRate = '100%';

    public function mount(): void
    {
        /** @var User|null $user */
        $user = auth()->user();
        if ($user === null) {
            abort(401);
        }

        if (! $user->hasRole(RoleName::Student->value)) {
            abort(403, __('Access restricted to students.'));
        }

        $institutionId = current_institution_id() ?? 1;

        $this->student = Student::with([
            'institution',
            'photo',
            'activeToken',
            'classes' => function ($query) {
                $query->with(['teacher']);
            },
        ])
            ->where('institution_id', $institutionId)
            ->where('user_id', $user->id)
            ->first();

        if ($this->student !== null) {
            $this->hasStudentRecord = true;

            // Only auto-generate QR active token if student is eligible (not suspended or left)
            if ($this->student->activeToken === null && ! $this->student->isSuspended() && ! $this->student->hasLeft()) {
                app(QrService::class)->generateToken($this->student, $user);
                $this->student->load('activeToken');
            }

            $this->qrSvg = $this->student->activeToken?->qr_svg;
            $this->loadMetrics();
        }
    }

    public function loadMetrics(): void
    {
        if ($this->student === null) {
            return;
        }

        $enrolledClasses = $this->student->classes;
        $this->enrolledClassesCount = $enrolledClasses->count();
        /** @var array<int> $classIds */
        $classIds = $enrolledClasses->pluck('id')->all();

        if (! empty($classIds)) {
            $this->pendingAssignmentsCount = Assignment::whereIn('class_id', $classIds)
                ->where('status', AssignmentStatus::Published)
                ->where('deadline', '>=', now())
                ->whereDoesntHave('submissions', function ($q) {
                    $q->where('student_id', $this->student->id);
                })
                ->count();

            $this->availableQuizzesCount = Quiz::whereIn('class_id', $classIds)
                ->where('status', QuizStatus::Published)
                ->count();
        } else {
            $this->pendingAssignmentsCount = 0;
            $this->availableQuizzesCount = 0;
        }

        $this->submittedAssignmentsCount = AssignmentSubmission::where('student_id', $this->student->id)->count();

        $this->completedQuizzesCount = QuizAttempt::where('student_id', $this->student->id)
            ->where('status', QuizAttemptStatus::Completed)
            ->count();
    }

    public function openQrModal(): void
    {
        $this->showQrModal = true;
    }

    public function closeQrModal(): void
    {
        $this->showQrModal = false;
    }

    public function toggleQrModal(): void
    {
        $this->showQrModal = ! $this->showQrModal;
    }

    public function render(RoleDashboardAnalyticsService $analyticsService): View
    {
        /** @var array<int> $classIds */
        $classIds = $this->student?->classes->pluck('id')->all() ?? [];

        $institutionId = (int) ($this->student !== null ? $this->student->institution_id : (current_institution_id() ?? 1));
        $charts = $analyticsService->getStudentAnalytics($this->student, $institutionId);

        /** @var Collection<int, Assignment> $pendingAssignments */
        $pendingAssignments = ! empty($classIds) && $this->student !== null
            ? Assignment::whereIn('class_id', $classIds)
                ->where('status', AssignmentStatus::Published)
                ->where('deadline', '>=', now())
                ->whereDoesntHave('submissions', function ($q) {
                    $q->where('student_id', $this->student->id);
                })
                ->with(['schoolClass'])
                ->orderBy('deadline', 'asc')
                ->take(5)
                ->get()
            : new Collection;

        /** @var Collection<int, AssignmentSubmission> $recentSubmissions */
        $recentSubmissions = $this->student !== null
            ? AssignmentSubmission::where('student_id', $this->student->id)
                ->with(['assignment.schoolClass'])
                ->latest('submitted_at')
                ->take(4)
                ->get()
            : new Collection;

        /** @var Collection<int, Quiz> $activeQuizzes */
        $activeQuizzes = ! empty($classIds)
            ? Quiz::whereIn('class_id', $classIds)
                ->where('status', QuizStatus::Published)
                ->with(['schoolClass'])
                ->latest()
                ->take(4)
                ->get()
            : new Collection;

        /** @var Collection<int, QuizAttempt> $recentQuizAttempts */
        $recentQuizAttempts = $this->student !== null
            ? QuizAttempt::where('student_id', $this->student->id)
                ->with(['quiz.schoolClass'])
                ->latest('started_at')
                ->take(4)
                ->get()
            : new Collection;

        return view('livewire.student.student-dashboard', [
            'pendingAssignments' => $pendingAssignments,
            'recentSubmissions' => $recentSubmissions,
            'activeQuizzes' => $activeQuizzes,
            'recentQuizAttempts' => $recentQuizAttempts,
            'charts' => $charts,
        ]);
    }
}
