<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Enums\RoleName;
use App\Models\Student;
use App\Models\User;
use App\Services\DataPrivacyService;
use App\Support\Scopes\InstitutionScope;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;
use Spatie\Activitylog\Models\Activity;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

#[Layout('layouts.app')]
class DataPrivacyManager extends Component
{
    use AuthorizesRequests;
    use WithPagination;

    public string $tab = 'students'; // 'students' | 'guardians'

    public string $search = '';

    public bool $showErasureModal = false;

    public string $subjectType = 'student'; // 'student' | 'guardian'

    public ?int $subjectId = null;

    public string $subjectLabel = '';

    public string $erasureMode = 'anonymize'; // 'anonymize' | 'delete'

    public string $confirmationText = '';

    public string $erasureReason = '';

    public ?string $statusMessage = null;

    public function mount(): void
    {
        $this->requireAdmin();
    }

    public function setTab(string $tab): void
    {
        if (in_array($tab, ['students', 'guardians'], true)) {
            $this->tab = $tab;
            $this->resetPage();
        }
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function exportStudent(int $studentId, DataPrivacyService $privacyService): BinaryFileResponse
    {
        $actor = $this->requireAdmin();
        $student = $this->findScopedStudent($actor, $studentId);
        $zipPath = $privacyService->buildStudentExportZip($actor, $student);

        return response()->download(
            $zipPath,
            "student-data-{$student->student_code}.zip",
            ['Content-Type' => 'application/zip']
        )->deleteFileAfterSend(true);
    }

    public function exportGuardian(int $userId, DataPrivacyService $privacyService): BinaryFileResponse
    {
        $actor = $this->requireAdmin();
        $guardianUser = $this->findScopedGuardianUser($actor, $userId);
        $zipPath = $privacyService->buildGuardianExportZip($actor, $guardianUser);

        return response()->download(
            $zipPath,
            "guardian-data-{$guardianUser->id}.zip",
            ['Content-Type' => 'application/zip']
        )->deleteFileAfterSend(true);
    }

    public function openErasureModal(string $subjectType, int $subjectId, string $mode): void
    {
        $actor = $this->requireAdmin();
        abort_unless(in_array($subjectType, ['student', 'guardian'], true), 404);
        abort_unless(in_array($mode, ['anonymize', 'delete'], true), 404);

        if ($subjectType === 'student') {
            $student = $this->findScopedStudent($actor, $subjectId);
            $this->subjectLabel = "{$student->full_name} ({$student->student_code})";
        } else {
            $guardianUser = $this->findScopedGuardianUser($actor, $subjectId);
            $this->subjectLabel = "{$guardianUser->name} ({$guardianUser->email})";
        }

        $this->subjectType = $subjectType;
        $this->subjectId = $subjectId;
        $this->erasureMode = $mode;
        $this->confirmationText = '';
        $this->erasureReason = '';
        $this->resetValidation();
        $this->showErasureModal = true;
    }

    public function closeErasureModal(): void
    {
        $this->showErasureModal = false;
        $this->subjectId = null;
        $this->subjectLabel = '';
        $this->confirmationText = '';
        $this->erasureReason = '';
        $this->resetValidation();
    }

    public function executeErasure(DataPrivacyService $privacyService): void
    {
        $actor = $this->requireAdmin();
        $expectedWord = $this->erasureMode === 'delete' ? 'DELETE' : 'ANONYMIZE';

        $this->validate([
            'confirmationText' => ['required', 'string', Rule::in([$expectedWord])],
            'erasureReason' => ['nullable', 'string', 'max:500'],
        ], [
            'confirmationText.in' => __('Please type :word exactly to confirm this action.', ['word' => $expectedWord]),
        ]);

        if ($this->subjectId === null) {
            return;
        }

        if ($this->subjectType === 'student') {
            $student = $this->findScopedStudent($actor, $this->subjectId);
            $privacyService->anonymizeOrDeleteStudent($actor, $student, $this->erasureMode, $this->erasureReason);
            $this->statusMessage = $this->erasureMode === 'delete'
                ? __('Student PII scrubbed and record deleted cleanly (§14).')
                : __('Student PII anonymized while preserving ledger & attendance integrity (§14).');
        } else {
            $guardianUser = $this->findScopedGuardianUser($actor, $this->subjectId);
            $privacyService->anonymizeOrDeleteGuardian($actor, $guardianUser, $this->erasureMode, $this->erasureReason);
            $this->statusMessage = $this->erasureMode === 'delete'
                ? __('Guardian profile deleted and PII purged cleanly (§14).')
                : __('Guardian profile anonymized and account deactivated cleanly (§14).');
        }

        $this->closeErasureModal();
    }

    public function render(): View
    {
        $actor = $this->requireAdmin();
        $institutionId = $this->resolveInstitutionId($actor);
        $term = trim($this->search);

        $students = null;
        $guardians = null;

        if ($this->tab === 'students') {
            $query = Student::withoutGlobalScope(InstitutionScope::class)
                ->with(['guardians.user', 'user'])
                ->where('institution_id', $institutionId);

            if ($term !== '') {
                $query->where(function ($q) use ($term): void {
                    $q->where('first_name', 'like', "%{$term}%")
                        ->orWhere('last_name', 'like', "%{$term}%")
                        ->orWhere('student_code', 'like', "%{$term}%");
                });
            }

            $students = $query->orderByDesc('id')->paginate(12);
        } else {
            $query = User::query()
                ->with(['guardian.students', 'parentProfile'])
                ->where('institution_id', $institutionId)
                ->whereHas('roles', static fn ($q) => $q->where('name', RoleName::Parent->value));

            if ($term !== '') {
                $query->where(function ($q) use ($term): void {
                    $q->where('name', 'like', "%{$term}%")
                        ->orWhere('email', 'like', "%{$term}%")
                        ->orWhere('phone', 'like', "%{$term}%");
                });
            }

            $guardians = $query->orderByDesc('id')->paginate(12);
        }

        $recentPrivacyLogs = Schema::hasTable('activity_log')
            ? Activity::query()
                ->where('event', 'like', 'privacy.%')
                ->where('properties->institution_id', $institutionId)
                ->latest('id')
                ->limit(8)
                ->get()
            : collect();

        return view('livewire.admin.data-privacy-manager', [
            'students' => $students,
            'guardians' => $guardians,
            'recentPrivacyLogs' => $recentPrivacyLogs,
        ])->layoutData([
            'title' => __('Data Privacy, Exports & Erasure'),
        ]);
    }

    private function requireAdmin(): User
    {
        $user = auth()->user();
        abort_unless(
            $user instanceof User && $user->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value]),
            403,
            __('Access restricted to institution administrators.')
        );

        return $user;
    }

    private function resolveInstitutionId(User $actor): int
    {
        return (int) (current_institution_id() ?? $actor->institution_id ?? 1);
    }

    private function findScopedStudent(User $actor, int $studentId): Student
    {
        $student = Student::withoutGlobalScope(InstitutionScope::class)->findOrFail($studentId);

        if (! $actor->hasRole(RoleName::SuperAdmin->value) && (int) $student->institution_id !== $this->resolveInstitutionId($actor)) {
            abort(403, __('Student belongs to another institution.'));
        }

        return $student;
    }

    private function findScopedGuardianUser(User $actor, int $userId): User
    {
        $user = User::query()
            ->whereHas('roles', static fn ($q) => $q->where('name', RoleName::Parent->value))
            ->findOrFail($userId);

        if (! $actor->hasRole(RoleName::SuperAdmin->value) && (int) $user->institution_id !== $this->resolveInstitutionId($actor)) {
            abort(403, __('Guardian belongs to another institution.'));
        }

        return $user;
    }
}
