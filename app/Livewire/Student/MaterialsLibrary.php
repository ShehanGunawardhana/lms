<?php

declare(strict_types=1);

namespace App\Livewire\Student;

use App\Enums\EnrollmentStatus;
use App\Enums\MaterialKind;
use App\Enums\RoleName;
use App\Models\LearningMaterial;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use App\Services\MaterialAccessService;
use App\Support\Scopes\InstitutionScope;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('layouts.app')]
class MaterialsLibrary extends Component
{
    #[Url(as: 'student')]
    public ?int $selectedStudentId = null;

    #[Url(as: 'class')]
    public string $classFilter = 'all';

    #[Url(as: 'month')]
    public string $monthFilter = '';

    #[Url(as: 'kind')]
    public string $kindFilter = 'all';

    #[Url(as: 'access')]
    public string $accessFilter = 'all'; // 'all' | 'unlocked' | 'locked'

    #[Url(as: 'search')]
    public string $search = '';

    public bool $showNoteModal = false;

    public ?int $readingMaterialId = null;

    public string $readingTitle = '';

    public string $readingClassTitle = '';

    public string $readingMonthLabel = '';

    public string $readingContent = '';

    public bool $showPlayerModal = false;

    public ?int $playingMaterialId = null;

    public string $playingTitle = '';

    public string $playingClassTitle = '';

    public string $playingMonthLabel = '';

    public string $playingStreamUrl = '';

    public string $playingMime = 'video/mp4';

    public bool $playingIsVideo = true;

    public bool $playingCanDownload = false;

    public function mount(?int $student = null): void
    {
        $actor = $this->resolveActor();

        abort_unless(
            $actor->hasAnyRole([
                RoleName::SuperAdmin->value,
                RoleName::Admin->value,
                RoleName::Student->value,
                RoleName::Parent->value,
            ]),
            403,
            __('Access to the lecture materials library is restricted to enrolled students, parents, and administrators.')
        );

        $accessible = $this->accessibleStudents();
        $requestedId = $student ?? $this->selectedStudentId;

        if ($requestedId !== null && $accessible->isNotEmpty()) {
            $matched = $accessible->firstWhere('id', $requestedId);
            if ($matched === null && $this->isStudentOrParentOnly($actor)) {
                abort(403, __('You may only inspect lecture materials for your own linked student profile.'));
            }
            $fallbackStudent = $accessible->first();
            $this->selectedStudentId = $matched !== null ? $matched->id : $fallbackStudent->id;
        } else {
            $this->selectedStudentId = $accessible->first()?->id;
        }
    }

    public function updatedSelectedStudentId(): void
    {
        $actor = $this->resolveActor();
        $accessible = $this->accessibleStudents();

        if ($this->selectedStudentId !== null && $accessible->firstWhere('id', $this->selectedStudentId) === null) {
            if ($this->isStudentOrParentOnly($actor)) {
                abort(403);
            }
            $this->selectedStudentId = $accessible->first()?->id;
        }

        $this->classFilter = 'all';
        $this->closeNoteModal();
        $this->closeMediaPlayer();
    }

    public function resetFilters(): void
    {
        $this->reset(['search', 'monthFilter']);
        $this->classFilter = 'all';
        $this->kindFilter = 'all';
        $this->accessFilter = 'all';
    }

    public function openMaterialNote(int $materialId, MaterialAccessService $accessService): void
    {
        $student = $this->activeStudent();
        abort_if($student === null, 403);

        $material = LearningMaterial::withoutGlobalScope(InstitutionScope::class)
            ->with(['schoolClass', 'session'])
            ->where('institution_id', $this->resolveInstitutionId($student))
            ->find($materialId);

        abort_if($material === null, 404);

        $eval = $accessService->evaluateAccess($student, $material);
        abort_unless($eval['allowed'], 403, __('Unlock this month to view full lecture notes.'));

        if ($material->kind !== MaterialKind::Note) {
            return;
        }

        $this->readingMaterialId = $material->id;
        $this->readingTitle = $material->title;
        $this->readingClassTitle = $material->schoolClass !== null ? $material->schoolClass->title : '';
        $this->readingMonthLabel = $material->month->format('F Y');
        $this->readingContent = $material->content ?? '';
        $this->showNoteModal = true;
    }

    public function closeNoteModal(): void
    {
        $this->showNoteModal = false;
        $this->readingMaterialId = null;
        $this->readingTitle = '';
        $this->readingClassTitle = '';
        $this->readingMonthLabel = '';
        $this->readingContent = '';
    }

    public function openMediaPlayer(int $materialId, MaterialAccessService $accessService): void
    {
        $student = $this->activeStudent();
        abort_if($student === null, 403);

        $material = LearningMaterial::withoutGlobalScope(InstitutionScope::class)
            ->with(['schoolClass', 'file'])
            ->where('institution_id', $this->resolveInstitutionId($student))
            ->find($materialId);

        abort_if($material === null, 404);

        $eval = $accessService->evaluateAccess($student, $material);
        abort_unless($eval['allowed'], 403, __('Unlock this month to stream this lecture media.'));

        if (! $material->isFile() || $material->file === null) {
            return;
        }

        if (! $material->file->isVideo() && ! $material->file->isAudio()) {
            return;
        }

        $this->playingMaterialId = $material->id;
        $this->playingTitle = $material->title;
        $this->playingClassTitle = $material->schoolClass !== null ? $material->schoolClass->title : '';
        $this->playingMonthLabel = $material->month->format('F Y');
        $this->playingStreamUrl = $material->getStreamUrl(60, $student->id);
        $this->playingMime = $material->file->mime_verified ?: ($material->file->isVideo() ? 'video/mp4' : 'audio/mpeg');
        $this->playingIsVideo = $material->file->isVideo();
        $this->playingCanDownload = $eval['can_download'];
        $this->showPlayerModal = true;
    }

    public function closeMediaPlayer(): void
    {
        $this->showPlayerModal = false;
        $this->playingMaterialId = null;
        $this->playingTitle = '';
        $this->playingClassTitle = '';
        $this->playingMonthLabel = '';
        $this->playingStreamUrl = '';
        $this->playingMime = 'video/mp4';
        $this->playingIsVideo = true;
        $this->playingCanDownload = false;
    }

    /**
     * @return EloquentCollection<int, Student>
     */
    #[Computed]
    public function accessibleStudents(): EloquentCollection
    {
        $actor = $this->resolveActor();
        $institutionId = $actor->institution_id !== null
            ? (int) $actor->institution_id
            : (int) (current_institution_id() ?? 1);

        if ($actor->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value])) {
            /** @var EloquentCollection<int, Student> $allStudents */
            $allStudents = Student::withoutGlobalScope(InstitutionScope::class)
                ->where('institution_id', $institutionId)
                ->orderBy('first_name')
                ->orderBy('last_name')
                ->limit(100)
                ->get();

            return $allStudents;
        }

        if ($actor->hasRole(RoleName::Student->value)) {
            /** @var EloquentCollection<int, Student> $own */
            $own = Student::withoutGlobalScope(InstitutionScope::class)
                ->where('institution_id', $institutionId)
                ->where('user_id', $actor->id)
                ->get();

            return $own;
        }

        if ($actor->hasRole(RoleName::Parent->value)) {
            $guardian = $actor->guardian()->with(['students' => function ($q) use ($institutionId): void {
                $q->where('students.institution_id', $institutionId)
                    ->orderBy('first_name');
            }])->first();

            if ($guardian !== null) {
                return $guardian->students;
            }
        }

        return new EloquentCollection;
    }

    #[Computed]
    public function activeStudent(): ?Student
    {
        $students = $this->accessibleStudents();
        if ($students->isEmpty()) {
            return null;
        }

        if ($this->selectedStudentId !== null) {
            $matched = $students->firstWhere('id', $this->selectedStudentId);
            if ($matched !== null) {
                return $matched;
            }
        }

        return $students->first();
    }

    /**
     * @return EloquentCollection<int, SchoolClass>
     */
    #[Computed]
    public function enrolledClasses(): EloquentCollection
    {
        $student = $this->activeStudent();
        if ($student === null) {
            return new EloquentCollection;
        }

        /** @var EloquentCollection<int, SchoolClass> $classes */
        $classes = $student->classes()
            ->withoutGlobalScope(InstitutionScope::class)
            ->where('school_classes.institution_id', (int) $student->institution_id)
            ->wherePivot('status', EnrollmentStatus::Active->value)
            ->orderBy('title')
            ->get();

        return $classes;
    }

    public function render(MaterialAccessService $accessService): View
    {
        $student = $this->activeStudent();
        $enrolledClasses = $this->enrolledClasses();
        $enrolledClassIds = $enrolledClasses->pluck('id')->all();

        $kpiStats = [
            'total' => 0,
            'unlocked' => 0,
            'locked' => 0,
            'needs_slip_count' => 0,
        ];

        /** @var Collection<int, array<string, mixed>> $monthGroups */
        $monthGroups = collect();

        if ($student !== null && $enrolledClassIds !== []) {
            $institutionId = $this->resolveInstitutionId($student);

            $query = LearningMaterial::withoutGlobalScope(InstitutionScope::class)
                ->with(['schoolClass', 'session', 'file', 'quiz'])
                ->where('institution_id', $institutionId)
                ->whereIn('class_id', $enrolledClassIds)
                ->orderByDesc('month')
                ->orderByRaw('session_id IS NULL ASC')
                ->orderBy('sort')
                ->orderByDesc('id');

            if ($this->classFilter !== 'all' && is_numeric($this->classFilter)) {
                $targetClassId = (int) $this->classFilter;
                if (in_array($targetClassId, $enrolledClassIds, true)) {
                    $query->where('class_id', $targetClassId);
                } else {
                    $query->whereRaw('1 = 0');
                }
            }

            if ($this->monthFilter !== '' && preg_match('/^\d{4}-\d{2}$/', $this->monthFilter) === 1) {
                $query->whereDate('month', $this->monthFilter.'-01');
            }

            if ($this->kindFilter !== 'all') {
                $query->where('kind', $this->kindFilter);
            }

            if (trim($this->search) !== '') {
                $term = '%'.trim($this->search).'%';
                $query->where(function (Builder $q) use ($term): void {
                    $q->where('title', 'like', $term)
                        ->orWhere('description', 'like', $term);
                });
            }

            /** @var EloquentCollection<int, LearningMaterial> $materials */
            $materials = $query->get();

            $evaluations = $accessService->evaluateMany($student, $materials);

            $lockedSlots = [];
            foreach ($materials as $item) {
                $eval = $evaluations[$item->id];
                $kpiStats['total']++;
                if ($eval['allowed']) {
                    $kpiStats['unlocked']++;
                } else {
                    $kpiStats['locked']++;
                    if ($eval['needs_slip_upload']) {
                        $lockedSlots[$item->class_id.':'.$item->month->toDateString()] = true;
                    }
                }
            }
            $kpiStats['needs_slip_count'] = count($lockedSlots);

            $filteredMaterials = $materials->filter(function (LearningMaterial $item) use ($evaluations): bool {
                $eval = $evaluations[$item->id];

                return match ($this->accessFilter) {
                    'unlocked' => $eval['allowed'],
                    'locked' => ! $eval['allowed'],
                    default => true,
                };
            });

            $monthGroups = $this->buildGroupedHierarchy($student, $filteredMaterials, $evaluations);
        }

        return view('livewire.student.materials-library', [
            'studentsList' => $this->accessibleStudents(),
            'activeStudent' => $student,
            'enrolledClasses' => $enrolledClasses,
            'monthGroups' => $monthGroups,
            'kpiStats' => $kpiStats,
            'kinds' => MaterialKind::cases(),
        ]);
    }

    /**
     * Group evaluated materials hierarchically by billing month and then by class session (§7.6).
     *
     * @param  Collection<int, LearningMaterial>  $materials
     * @param  array<int, array<string, mixed>>  $evaluations
     * @return Collection<int, array{
     *     month_key: string,
     *     month_label: string,
     *     total_count: int,
     *     unlocked_count: int,
     *     locked_count: int,
     *     locked_class_prompts: list<array{class_id: int, class_title: string, fee_url: string, net_amount: float|null, reason: string, reject_reason: string|null}>,
     *     sessions: Collection<int, array{
     *         group_key: string,
     *         is_session: bool,
     *         session_title: string,
     *         session_meta: string,
     *         class_title: string,
     *         sort_key: string,
     *         items: Collection<int, array<string, mixed>>
     *     }>
     * }>
     */
    private function buildGroupedHierarchy(
        Student $student,
        Collection $materials,
        array $evaluations,
    ): Collection {
        if ($materials->isEmpty()) {
            return collect();
        }

        return $materials
            ->groupBy(fn (LearningMaterial $m): string => $m->month->toDateString())
            ->sortKeysDesc()
            ->map(function (Collection $monthItems, string $monthKey) use ($student, $evaluations): array {
                $unlockedCount = 0;
                $lockedCount = 0;
                $lockedPrompts = [];

                foreach ($monthItems as $item) {
                    $eval = $evaluations[$item->id];
                    if ($eval['allowed']) {
                        $unlockedCount++;
                    } else {
                        $lockedCount++;
                        if ($eval['needs_slip_upload']) {
                            $classId = $item->class_id;
                            if (! isset($lockedPrompts[$classId])) {
                                $lockedPrompts[$classId] = [
                                    'class_id' => $classId,
                                    'class_title' => $item->schoolClass !== null ? $item->schoolClass->title : (string) __('Class'),
                                    'fee_url' => route('student.fees', [
                                        'student' => $student->id,
                                        'class_id' => $classId,
                                        'month' => $monthKey,
                                    ]),
                                    'net_amount' => isset($eval['fee_summary']['net_amount']) ? (float) $eval['fee_summary']['net_amount'] : null,
                                    'reason' => (string) $eval['reason'],
                                    'reject_reason' => $eval['reject_reason'] !== null ? (string) $eval['reject_reason'] : null,
                                ];
                            }
                        }
                    }
                }

                $sessionGroups = $monthItems
                    ->groupBy(function (LearningMaterial $m): string {
                        if ($m->session !== null) {
                            return 'session:'.$m->session->id;
                        }

                        return 'class:'.$m->class_id;
                    })
                    ->map(function (Collection $groupItems, string $groupKey) use ($student, $monthKey, $evaluations): array {
                        /** @var LearningMaterial $first */
                        $first = $groupItems->first();
                        $session = $first->session;
                        $classTitle = $first->schoolClass !== null ? $first->schoolClass->title : (string) __('Class');

                        if ($session !== null) {
                            $sessionTitle = $session->title ?: (string) __('Class Session');
                            $sessionMeta = $session->date->format('D, M j, Y').' · '.substr((string) $session->starts_at, 0, 5);
                            $sortKey = '0_'.$session->date->toDateString().'_'.$session->starts_at;
                        } else {
                            $sessionTitle = (string) __('Class-Level Resources');
                            $sessionMeta = (string) __('General monthly handouts and references');
                            $sortKey = '1_'.$classTitle;
                        }

                        /** @var Collection<int, array<string, mixed>> $mappedItems */
                        $mappedItems = $groupItems
                            ->sortBy([
                                ['sort', 'asc'],
                                ['id', 'asc'],
                            ])
                            ->values()
                            ->map(function (LearningMaterial $m) use ($student, $monthKey, $evaluations): array {
                                return [
                                    'material' => $m,
                                    'eval' => $evaluations[$m->id],
                                    'fee_url' => route('student.fees', [
                                        'student' => $student->id,
                                        'class_id' => $m->class_id,
                                        'month' => $monthKey,
                                    ]),
                                ];
                            });

                        return [
                            'group_key' => $groupKey,
                            'is_session' => $session !== null,
                            'session_title' => $sessionTitle,
                            'session_meta' => $sessionMeta,
                            'class_title' => $classTitle,
                            'sort_key' => $sortKey,
                            'items' => $mappedItems,
                        ];
                    })
                    ->sortByDesc('sort_key')
                    ->values();

                /** @var LearningMaterial $sample */
                $sample = $monthItems->first();

                return [
                    'month_key' => $monthKey,
                    'month_label' => $sample->month->format('F Y'),
                    'total_count' => $monthItems->count(),
                    'unlocked_count' => $unlockedCount,
                    'locked_count' => $lockedCount,
                    'locked_class_prompts' => array_values($lockedPrompts),
                    'sessions' => $sessionGroups,
                ];
            })
            ->values();
    }

    private function isStudentOrParentOnly(User $user): bool
    {
        return ! $user->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value]);
    }

    private function resolveActor(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    private function resolveInstitutionId(?Student $student = null): int
    {
        if ($student !== null) {
            return (int) $student->institution_id;
        }

        $actor = $this->resolveActor();

        return $actor->institution_id !== null
            ? (int) $actor->institution_id
            : (int) (current_institution_id() ?? 1);
    }
}
