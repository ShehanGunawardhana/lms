<?php

declare(strict_types=1);

namespace App\Livewire\Teacher;

use App\Enums\ClassKind;
use App\Enums\MaterialKind;
use App\Enums\MaterialVisibility;
use App\Enums\QuizMode;
use App\Enums\QuizStatus;
use App\Enums\RoleName;
use App\Models\ClassSession;
use App\Models\LearningMaterial;
use App\Models\Quiz;
use App\Models\SchoolClass;
use App\Models\User;
use App\Services\FeeCalculationService;
use App\Services\LearningMaterialService;
use App\Support\Scopes\InstitutionScope;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

#[Layout('layouts.app')]
class MaterialManager extends Component
{
    use AuthorizesRequests;
    use WithFileUploads;
    use WithPagination;

    #[Url(as: 'search')]
    public string $search = '';

    #[Url(as: 'class')]
    public string $classFilter = 'all';

    #[Url(as: 'session')]
    public string $sessionFilter = 'all';

    #[Url(as: 'month')]
    public string $monthFilter = '';

    #[Url(as: 'kind')]
    public string $kindFilter = 'all';

    #[Url(as: 'visibility')]
    public string $visibilityFilter = 'all';

    // Modal state
    public bool $showFormModal = false;

    public bool $showDeleteModal = false;

    public ?int $editingMaterialId = null;

    public ?int $deletingMaterialId = null;

    // Form fields
    public ?int $formClassId = null;

    public ?int $formSessionId = null;

    public string $formTitle = '';

    public string $formDescription = '';

    public string $formKind = 'file';

    public mixed $formFile = null;

    public ?string $existingFileName = null;

    public ?int $formQuizId = null;

    public string $formUrl = '';

    public string $formContent = '';

    public string $formVisibility = 'paid_only';

    public bool $formIsPrintable = false;

    public bool $formIsDownloadable = true;

    public string $formMonth = '';

    public int $formSort = 0;

    public function mount(): void
    {
        $actor = $this->resolveActor();
        abort_unless(
            $actor->hasAnyRole([
                RoleName::SuperAdmin->value,
                RoleName::Admin->value,
                RoleName::Teacher->value,
            ]),
            403
        );
        abort_if($actor->isNurseryOnlyTeacher(), 403);
        $this->authorize('viewAny', LearningMaterial::class);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedClassFilter(): void
    {
        $this->sessionFilter = 'all';
        $this->resetPage();
    }

    public function updatedSessionFilter(): void
    {
        $this->resetPage();
    }

    public function updatedMonthFilter(): void
    {
        $this->resetPage();
    }

    public function updatedKindFilter(): void
    {
        $this->resetPage();
    }

    public function updatedVisibilityFilter(): void
    {
        $this->resetPage();
    }

    public function updatedFormClassId(): void
    {
        $this->formSessionId = null;
        $this->formQuizId = null;
    }

    public function updatedFormSessionId(mixed $value): void
    {
        if (! $value || $this->formClassId === null) {
            return;
        }

        $session = ClassSession::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $this->resolveInstitutionId())
            ->where('class_id', $this->formClassId)
            ->find((int) $value);

        if ($session !== null) {
            $this->formMonth = $session->date->format('Y-m');
        }
    }

    public function resetFilters(): void
    {
        $this->reset(['search', 'monthFilter']);
        $this->classFilter = 'all';
        $this->sessionFilter = 'all';
        $this->kindFilter = 'all';
        $this->visibilityFilter = 'all';
        $this->resetPage();
    }

    public function openCreateModal(FeeCalculationService $feeCalculationService): void
    {
        $this->authorize('create', LearningMaterial::class);
        $this->resetForm();

        $classes = $this->availableClasses();
        if ($this->classFilter !== 'all' && is_numeric($this->classFilter)) {
            $selectedClass = $classes->firstWhere('id', (int) $this->classFilter);
            $this->formClassId = $selectedClass !== null ? $selectedClass->id : $classes->first()?->id;
        } else {
            $this->formClassId = $classes->first()?->id;
        }

        $tz = $feeCalculationService->resolveInstitutionTimezone($this->resolveInstitutionId());
        $this->formMonth = $this->monthFilter !== ''
            ? $this->monthFilter
            : now($tz)->format('Y-m');

        $this->showFormModal = true;
    }

    public function openEditModal(int $materialId): void
    {
        $material = $this->findScopedMaterialOrFail($materialId);
        $this->authorize('update', $material);

        $this->resetForm();
        $this->editingMaterialId = $material->id;
        $this->formClassId = $material->class_id;
        $this->formSessionId = $material->session_id;
        $this->formTitle = $material->title;
        $this->formDescription = $material->description ?? '';
        $this->formKind = $material->kind->value;
        $this->existingFileName = $material->file !== null ? $material->file->original_name : null;
        $this->formQuizId = $material->quiz_id;
        $this->formUrl = $material->url ?? '';
        $this->formContent = $material->content ?? '';
        $this->formVisibility = $material->visibility->value;
        $this->formIsPrintable = (bool) $material->is_printable;
        $this->formIsDownloadable = (bool) $material->is_downloadable;
        $this->formMonth = $material->month->format('Y-m');
        $this->formSort = (int) $material->sort;

        $this->showFormModal = true;
    }

    public function saveMaterial(
        LearningMaterialService $learningMaterialService,
        FeeCalculationService $feeCalculationService,
    ): void {
        $this->resetValidation();
        $actor = $this->resolveActor();
        $institutionId = $this->resolveInstitutionId();

        $rules = [
            'formClassId' => ['required', 'integer'],
            'formSessionId' => ['nullable', 'integer'],
            'formTitle' => ['required', 'string', 'min:2', 'max:200'],
            'formDescription' => ['nullable', 'string', 'max:2000'],
            'formKind' => ['required', Rule::in(array_map(fn (MaterialKind $k): string => $k->value, MaterialKind::cases()))],
            'formVisibility' => ['required', Rule::in(array_map(fn (MaterialVisibility $v): string => $v->value, MaterialVisibility::cases()))],
            'formIsPrintable' => ['boolean'],
            'formIsDownloadable' => ['boolean'],
            'formMonth' => ['required', 'regex:/^\d{4}-\d{2}$/'],
            'formSort' => ['integer', 'min:0', 'max:9999'],
            'formUrl' => [$this->formKind === MaterialKind::Link->value ? 'required' : 'nullable', 'url', 'max:1000'],
            'formContent' => [$this->formKind === MaterialKind::Note->value ? 'required' : 'nullable', 'string', 'max:50000'],
            'formQuizId' => [$this->formKind === MaterialKind::Paper->value ? 'required' : 'nullable', 'integer'],
            'formFile' => [
                $this->formKind === MaterialKind::File->value && $this->editingMaterialId === null ? 'required' : 'nullable',
                'file',
                'max:51200',
                'mimes:pdf,mp4,mov,webm,mp3,wav,ogg,m4a,jpg,jpeg,png,zip',
            ],
        ];

        $this->validate($rules);

        $schoolClass = SchoolClass::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $institutionId)
            ->find((int) $this->formClassId);

        if ($schoolClass === null) {
            $this->addError('formClassId', __('Selected class was not found in your institution.'));

            return;
        }

        $tz = $feeCalculationService->resolveInstitutionTimezone($institutionId);
        $monthDate = $feeCalculationService->normalizeMonth($this->formMonth, $tz)->toDateString();

        $uploadedFile = $this->formFile instanceof UploadedFile ? $this->formFile : null;

        $payload = [
            'class_id' => $schoolClass->id,
            'session_id' => $this->formSessionId,
            'title' => $this->formTitle,
            'description' => $this->formDescription,
            'kind' => $this->formKind,
            'quiz_id' => $this->formQuizId,
            'url' => $this->formUrl,
            'content' => $this->formContent,
            'visibility' => $this->formVisibility,
            'is_printable' => $this->formIsPrintable,
            'is_downloadable' => $this->formIsDownloadable,
            'month' => $monthDate,
            'sort' => $this->formSort,
        ];

        try {
            if ($this->editingMaterialId !== null) {
                $material = $this->findScopedMaterialOrFail($this->editingMaterialId);
                $this->authorize('update', $material);
                $this->authorize('createForClass', [LearningMaterial::class, $schoolClass]);

                $learningMaterialService->update($material, $actor, $payload, $uploadedFile);
                $flashMessage = __('Lecture material updated successfully.');
            } else {
                $this->authorize('createForClass', [LearningMaterial::class, $schoolClass]);

                $learningMaterialService->create($actor, $schoolClass, $payload, $uploadedFile);
                $flashMessage = __('Lecture material published successfully.');
            }
        } catch (InvalidArgumentException $e) {
            $this->addError('formTitle', $e->getMessage());

            return;
        }

        $this->showFormModal = false;
        $this->resetForm();
        session()->flash('status', $flashMessage);
    }

    public function toggleFlag(int $materialId, string $flag, LearningMaterialService $learningMaterialService): void
    {
        $material = $this->findScopedMaterialOrFail($materialId);
        $this->authorize('update', $material);

        try {
            $learningMaterialService->toggleFlag($material, $flag, $this->resolveActor());
        } catch (InvalidArgumentException $e) {
            session()->flash('error', $e->getMessage());
        }
    }

    public function confirmDelete(int $materialId): void
    {
        $material = $this->findScopedMaterialOrFail($materialId);
        $this->authorize('delete', $material);

        $this->deletingMaterialId = $material->id;
        $this->showDeleteModal = true;
    }

    public function deleteMaterial(LearningMaterialService $learningMaterialService): void
    {
        if ($this->deletingMaterialId === null) {
            return;
        }

        $material = $this->findScopedMaterialOrFail($this->deletingMaterialId);
        $this->authorize('delete', $material);

        $learningMaterialService->delete($material, $this->resolveActor());

        $this->showDeleteModal = false;
        $this->deletingMaterialId = null;
        session()->flash('status', __('Lecture material removed.'));
    }

    /**
     * @return Collection<int, SchoolClass>
     */
    #[Computed]
    public function availableClasses(): Collection
    {
        $actor = $this->resolveActor();
        $institutionId = $this->resolveInstitutionId();

        $query = SchoolClass::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $institutionId)
            ->orderBy('title');

        if ($this->isTeacherOnly($actor)) {
            $query->where('teacher_id', $actor->id)
                ->where('kind', ClassKind::InstituteClass->value);
        }

        /** @var Collection<int, SchoolClass> $classes */
        $classes = $query->get();

        return $classes;
    }

    /**
     * @return Collection<int, ClassSession>
     */
    #[Computed]
    public function filterSessions(): Collection
    {
        if ($this->classFilter === 'all' || ! is_numeric($this->classFilter)) {
            return new Collection;
        }

        return $this->loadSessionsForClass((int) $this->classFilter);
    }

    /**
     * @return Collection<int, ClassSession>
     */
    #[Computed]
    public function formSessions(): Collection
    {
        if ($this->formClassId === null) {
            return new Collection;
        }

        return $this->loadSessionsForClass($this->formClassId);
    }

    /**
     * @return Collection<int, Quiz>
     */
    #[Computed]
    public function availableQuizzes(): Collection
    {
        if ($this->formClassId === null) {
            return new Collection;
        }

        $institutionId = $this->resolveInstitutionId();
        $classId = $this->formClassId;

        /** @var Collection<int, Quiz> $quizzes */
        $quizzes = Quiz::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $institutionId)
            ->where('status', '!=', QuizStatus::Archived->value)
            ->where(function (Builder $q) use ($classId): void {
                $q->where('class_id', $classId)
                    ->orWhereNull('class_id');
            })
            ->orderByRaw('CASE WHEN mode = ? THEN 0 ELSE 1 END', [QuizMode::Paper->value])
            ->orderBy('title')
            ->get();

        return $quizzes;
    }

    /**
     * @return array{total: int, paid_only: int, preview: int, printable: int}
     */
    #[Computed]
    public function kpiStats(): array
    {
        $base = $this->scopedMaterialQuery();

        if ($this->classFilter !== 'all' && is_numeric($this->classFilter)) {
            $base->where('class_id', (int) $this->classFilter);
        }

        $rows = (clone $base)->get(['id', 'visibility', 'is_printable']);

        $paidOnly = $rows->where('visibility', MaterialVisibility::PaidOnly)->count();
        $preview = $rows->where('visibility', MaterialVisibility::Preview)->count();
        $printable = $rows->where('is_printable', true)->count();

        return [
            'total' => $rows->count(),
            'paid_only' => $paidOnly,
            'preview' => $preview,
            'printable' => $printable,
        ];
    }

    public function render(): View
    {
        $query = $this->scopedMaterialQuery()
            ->with(['schoolClass', 'session', 'file', 'quiz', 'createdBy'])
            ->orderByDesc('month')
            ->orderBy('sort')
            ->orderByDesc('id');

        if ($this->classFilter !== 'all' && is_numeric($this->classFilter)) {
            $query->where('class_id', (int) $this->classFilter);
        }

        if ($this->sessionFilter === 'class_level') {
            $query->whereNull('session_id');
        } elseif ($this->sessionFilter !== 'all' && is_numeric($this->sessionFilter)) {
            $query->where('session_id', (int) $this->sessionFilter);
        }

        if ($this->monthFilter !== '' && preg_match('/^\d{4}-\d{2}$/', $this->monthFilter) === 1) {
            $query->whereDate('month', $this->monthFilter.'-01');
        }

        if ($this->kindFilter !== 'all') {
            $query->where('kind', $this->kindFilter);
        }

        if ($this->visibilityFilter !== 'all') {
            $query->where('visibility', $this->visibilityFilter);
        }

        if (trim($this->search) !== '') {
            $term = '%'.trim($this->search).'%';
            $query->where(function (Builder $q) use ($term): void {
                $q->where('title', 'like', $term)
                    ->orWhere('description', 'like', $term);
            });
        }

        return view('livewire.teacher.material-manager', [
            'materials' => $query->paginate(12),
            'kinds' => MaterialKind::cases(),
            'visibilities' => MaterialVisibility::cases(),
        ]);
    }

    /**
     * @return Collection<int, ClassSession>
     */
    private function loadSessionsForClass(int $classId): Collection
    {
        $institutionId = $this->resolveInstitutionId();

        $allowedClassIds = $this->availableClasses()->pluck('id')->all();
        if (! in_array($classId, $allowedClassIds, true)) {
            return new Collection;
        }

        /** @var Collection<int, ClassSession> $sessions */
        $sessions = ClassSession::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $institutionId)
            ->where('class_id', $classId)
            ->orderByDesc('date')
            ->orderBy('starts_at')
            ->limit(100)
            ->get();

        return $sessions;
    }

    /**
     * @return Builder<LearningMaterial>
     */
    private function scopedMaterialQuery(): Builder
    {
        $actor = $this->resolveActor();
        $institutionId = $this->resolveInstitutionId();

        $query = LearningMaterial::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $institutionId);

        if ($this->isTeacherOnly($actor)) {
            $teacherClassIds = SchoolClass::withoutGlobalScope(InstitutionScope::class)
                ->where('institution_id', $institutionId)
                ->where('teacher_id', $actor->id)
                ->where('kind', ClassKind::InstituteClass->value)
                ->pluck('id');

            $query->whereIn('class_id', $teacherClassIds);
        }

        return $query;
    }

    private function findScopedMaterialOrFail(int $materialId): LearningMaterial
    {
        $material = LearningMaterial::withoutGlobalScope(InstitutionScope::class)
            ->with(['schoolClass', 'session', 'file'])
            ->where('institution_id', $this->resolveInstitutionId())
            ->find($materialId);

        abort_if($material === null, 404);

        return $material;
    }

    private function resetForm(): void
    {
        $this->editingMaterialId = null;
        $this->formClassId = null;
        $this->formSessionId = null;
        $this->formTitle = '';
        $this->formDescription = '';
        $this->formKind = MaterialKind::File->value;
        $this->formFile = null;
        $this->existingFileName = null;
        $this->formQuizId = null;
        $this->formUrl = '';
        $this->formContent = '';
        $this->formVisibility = MaterialVisibility::PaidOnly->value;
        $this->formIsPrintable = false;
        $this->formIsDownloadable = true;
        $this->formMonth = '';
        $this->formSort = 0;
        $this->resetValidation();
    }

    private function isTeacherOnly(User $user): bool
    {
        return $user->hasRole(RoleName::Teacher->value)
            && ! $user->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value]);
    }

    private function resolveActor(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    private function resolveInstitutionId(): int
    {
        $actor = $this->resolveActor();

        return $actor->institution_id !== null
            ? (int) $actor->institution_id
            : (int) (current_institution_id() ?? 1);
    }
}
