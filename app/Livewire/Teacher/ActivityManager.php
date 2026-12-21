<?php

namespace App\Livewire\Teacher;

use App\Enums\ActivityStatus;
use App\Enums\ClassKind;
use App\Enums\RoleName;
use App\Models\Activity;
use App\Models\ActivityMaterial;
use App\Models\ActivityVideo;
use App\Models\SchoolClass;
use App\Models\User;
use App\Services\DeadlineExtensionService;
use App\Services\FileService;
use App\Services\NotificationService;
use App\Services\YoutubeService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

#[Layout('layouts.app')]
class ActivityManager extends Component
{
    use AuthorizesRequests, WithFileUploads, WithPagination;

    #[Url(as: 'search')]
    public string $search = '';

    #[Url(as: 'status')]
    public string $statusFilter = 'all'; // 'all', 'draft', 'published', 'closed'

    #[Url(as: 'class')]
    public string $classFilter = 'all';

    // Modal state
    public bool $showFormModal = false;

    public bool $showDeleteModal = false;

    public ?int $editingActivityId = null;

    public ?int $activityToDeleteId = null;

    // Form fields
    public ?int $classId = null;

    public string $title = '';

    public string $description = '';

    public string $instructions = '';

    public string $ageGroup = '3-4 years';

    public string $publishDate = '';

    public string $deadline = '';

    public bool $allowLate = true;

    public string $status = 'draft';

    /**
     * Attached videos for this activity:
     * list of array{id: ?int, youtube_url: string, video_id: string, title: string, thumbnail_url: string, sort_order: int}
     *
     * @var list<array{id: ?int, youtube_url: string, video_id: string, title: string, thumbnail_url: string, sort_order: int}>
     */
    public array $videos = [];

    public string $newVideoUrl = '';

    /**
     * @var array{video_id: string, title: string, thumbnail_url: string, author_name: ?string, author_url: ?string, embed_url: string, is_valid: bool}|null
     */
    public ?array $pendingVideoPreview = null;

    public string $videoError = '';

    // Watch Video Modal state
    public bool $showWatchModal = false;

    public ?string $watchVideoId = null;

    public ?string $watchVideoTitle = null;

    /**
     * Attached learning materials for this activity:
     * list of array{id: ?int, type: string, title: string, url: ?string, file_asset_id: ?int, file_name: ?string, file_size: ?string, sort_order: int}
     *
     * @var list<array{id: ?int, type: string, title: string, url: ?string, file_asset_id: ?int, file_name: ?string, file_size: ?string, sort_order: int}>
     */
    public array $materials = [];

    public string $materialTab = 'file'; // 'file' or 'link'

    public string $materialTitle = '';

    public string $materialUrl = '';

    /**
     * @var mixed
     */
    public $materialFile = null;

    public string $materialError = '';

    // Extension Modal state (§6.2, T-4.5)
    public bool $showExtensionModal = false;

    public ?int $extendingActivityId = null;

    public string $extensionTarget = 'everyone'; // 'everyone' or 'individual'

    public ?int $extensionStudentId = null;

    public string $newDeadline = '';

    public string $extensionReason = '';

    public string $extensionError = '';

    // Extension Log History Modal state
    public bool $showExtensionLogModal = false;

    public ?int $extensionLogActivityId = null;

    /**
     * @var list<string>
     */
    public array $ageGroupPresets = [
        '1-2 years',
        '2-3 years',
        '3-4 years',
        '4-5 years',
        'All Nursery',
    ];

    /**
     * @return array<string, array<int, string>>
     */
    protected function rules(): array
    {
        return [
            'classId' => ['required', 'integer', 'exists:school_classes,id'],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
            'instructions' => ['required', 'string', 'min:5'],
            'ageGroup' => ['required', 'string', 'max:50'],
            'publishDate' => ['required', 'date'],
            'deadline' => ['nullable', 'date', 'after_or_equal:publishDate'],
            'allowLate' => ['boolean'],
            'status' => ['required', 'in:draft,published,closed'],
        ];
    }

    public function mount(): void
    {
        /** @var User|null $user */
        $user = auth()->user();
        abort_if($user instanceof User && $user->isInstituteOnlyTeacher(), 403);

        $this->publishDate = now()->toDateString();
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatingClassFilter(): void
    {
        $this->resetPage();
    }

    public function openCreateModal(): void
    {
        $this->resetValidation();
        $this->editingActivityId = null;

        /** @var User $user */
        $user = auth()->user();
        $institutionId = current_institution_id() ?? 1;

        // Pick default class (prefer first assigned nursery group)
        $firstClass = SchoolClass::where('institution_id', $institutionId)
            ->when(! $user->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value]), function (Builder $q) use ($user) {
                $q->where('teacher_id', $user->id);
            })
            ->first();

        $this->classId = $firstClass?->id;
        $this->title = '';
        $this->description = '';
        $this->instructions = '';
        $this->ageGroup = '3-4 years';
        $this->publishDate = now()->toDateString();
        $this->deadline = '';
        $this->allowLate = true;
        $this->status = 'draft';
        $this->videos = [];
        $this->newVideoUrl = '';
        $this->pendingVideoPreview = null;
        $this->videoError = '';
        $this->materials = [];
        $this->materialTab = 'file';
        $this->materialTitle = '';
        $this->materialUrl = '';
        $this->materialFile = null;
        $this->materialError = '';

        $this->showFormModal = true;
    }

    public function openEditModal(int $id): void
    {
        $this->resetValidation();
        $institutionId = current_institution_id() ?? 1;

        /** @var Activity $activity */
        $activity = Activity::where('institution_id', $institutionId)
            ->with(['videos', 'materials.fileAsset'])
            ->findOrFail($id);
        $this->authorize('update', $activity);

        $this->editingActivityId = $activity->id;
        $this->classId = $activity->class_id;
        $this->title = $activity->title;
        $this->description = $activity->description ?? '';
        $this->instructions = $activity->instructions;
        $this->ageGroup = $activity->age_group;
        $this->publishDate = $activity->publish_date ? $activity->publish_date->toDateString() : now()->toDateString();
        $this->deadline = $activity->deadline ? $activity->deadline->format('Y-m-d\TH:i') : '';
        $this->allowLate = $activity->allow_late;
        $this->status = $activity->status->value;

        /** @var list<array{id: ?int, youtube_url: string, video_id: string, title: string, thumbnail_url: string, sort_order: int}> $loadedVideos */
        $loadedVideos = [];
        foreach ($activity->videos as $i => $v) {
            $loadedVideos[] = [
                'id' => $v->id,
                'youtube_url' => $v->youtube_url,
                'video_id' => $v->video_id,
                'title' => $v->title ?? "YouTube Video ({$v->video_id})",
                'thumbnail_url' => $v->thumbnailUrl(),
                'sort_order' => $v->sort_order,
            ];
        }
        $this->videos = $loadedVideos;
        $this->newVideoUrl = '';
        $this->pendingVideoPreview = null;
        $this->videoError = '';

        /** @var list<array{id: ?int, type: string, title: string, url: ?string, file_asset_id: ?int, file_name: ?string, file_size: ?string, sort_order: int}> $loadedMaterials */
        $loadedMaterials = [];
        foreach ($activity->materials as $m) {
            $loadedMaterials[] = [
                'id' => $m->id,
                'type' => $m->type,
                'title' => $m->title,
                'url' => $m->url,
                'file_asset_id' => $m->file_asset_id,
                'file_name' => $m->fileAsset?->original_name,
                'file_size' => $m->formattedSize(),
                'sort_order' => $m->sort_order,
            ];
        }
        $this->materials = $loadedMaterials;
        $this->materialTab = 'file';
        $this->materialTitle = '';
        $this->materialUrl = '';
        $this->materialFile = null;
        $this->materialError = '';

        $this->showFormModal = true;
    }

    public function saveActivity(): void
    {
        $validated = $this->validate();
        $institutionId = current_institution_id() ?? 1;
        /** @var User $user */
        $user = auth()->user();

        // Verify target class belongs to same institution
        $class = SchoolClass::where('institution_id', $institutionId)->findOrFail($this->classId);

        $data = [
            'institution_id' => $institutionId,
            'class_id' => $class->id,
            'title' => trim($this->title),
            'description' => trim($this->description) !== '' ? trim($this->description) : null,
            'instructions' => trim($this->instructions),
            'age_group' => trim($this->ageGroup),
            'publish_date' => $this->publishDate ? Carbon::parse($this->publishDate)->toDateString() : now()->toDateString(),
            'deadline' => $this->deadline ? Carbon::parse($this->deadline) : null,
            'allow_late' => (bool) $this->allowLate,
            'status' => $this->status,
        ];

        $becamePublished = false;

        if ($this->editingActivityId) {
            /** @var Activity $activity */
            $activity = Activity::where('institution_id', $institutionId)->findOrFail($this->editingActivityId);
            $this->authorize('update', $activity);
            $wasPublished = $activity->status === ActivityStatus::Published;
            $activity->update($data);
            $becamePublished = ! $wasPublished && $this->status === ActivityStatus::Published->value;
            session()->flash('success', __('Activity updated successfully.'));
        } else {
            $this->authorize('create', Activity::class);
            $data['created_by'] = $user->id;
            $activity = Activity::create($data);
            $becamePublished = $this->status === ActivityStatus::Published->value;
            session()->flash('success', __('New activity created successfully.'));
        }

        // Synchronize activity videos
        $keptVideoIds = [];
        foreach ($this->videos as $i => $videoData) {
            $video = null;
            if (! empty($videoData['id'])) {
                $video = ActivityVideo::where('activity_id', $activity->id)->find($videoData['id']);
            }

            if ($video) {
                $video->update([
                    'youtube_url' => $videoData['youtube_url'],
                    'video_id' => $videoData['video_id'],
                    'title' => $videoData['title'],
                    'thumbnail_url' => $videoData['thumbnail_url'],
                    'sort_order' => $i,
                ]);
            } else {
                $video = ActivityVideo::create([
                    'activity_id' => $activity->id,
                    'youtube_url' => $videoData['youtube_url'],
                    'video_id' => $videoData['video_id'],
                    'title' => $videoData['title'],
                    'thumbnail_url' => $videoData['thumbnail_url'],
                    'sort_order' => $i,
                    'is_healthy' => true,
                ]);
            }
            $keptVideoIds[] = $video->id;
        }

        ActivityVideo::where('activity_id', $activity->id)
            ->whereNotIn('id', $keptVideoIds)
            ->delete();

        // Synchronize learning materials
        $keptMaterialIds = [];
        foreach ($this->materials as $i => $matData) {
            $mat = null;
            if (! empty($matData['id'])) {
                $mat = ActivityMaterial::where('activity_id', $activity->id)->find($matData['id']);
            }

            if ($mat) {
                $mat->update([
                    'type' => $matData['type'],
                    'title' => $matData['title'],
                    'url' => $matData['url'],
                    'file_asset_id' => $matData['file_asset_id'],
                    'sort_order' => $i,
                ]);
            } else {
                $mat = ActivityMaterial::create([
                    'activity_id' => $activity->id,
                    'type' => $matData['type'],
                    'title' => $matData['title'],
                    'url' => $matData['url'],
                    'file_asset_id' => $matData['file_asset_id'],
                    'sort_order' => $i,
                ]);
            }
            $keptMaterialIds[] = $mat->id;
        }

        ActivityMaterial::where('activity_id', $activity->id)
            ->whereNotIn('id', $keptMaterialIds)
            ->delete();

        if ($becamePublished) {
            $this->notifyActivityPublished($activity);
        }

        $this->showFormModal = false;
        $this->resetPage();
    }

    public function updatedNewVideoUrl(): void
    {
        $url = trim($this->newVideoUrl);
        if ($url === '') {
            $this->pendingVideoPreview = null;
            $this->videoError = '';

            return;
        }

        $youtube = app(YoutubeService::class);
        if (! $youtube->isValid($url)) {
            $this->pendingVideoPreview = null;
            $this->videoError = __('Please enter a valid YouTube video URL (e.g. watch, youtu.be, shorts, or embed).');

            return;
        }

        $this->videoError = '';
        $this->pendingVideoPreview = $youtube->fetchOEmbed($url);
    }

    public function addVideo(): void
    {
        $url = trim($this->newVideoUrl);
        if ($url === '') {
            return;
        }

        $youtube = app(YoutubeService::class);
        $preview = $this->pendingVideoPreview ?? $youtube->fetchOEmbed($url);

        if (! $preview['is_valid']) {
            $this->videoError = __('Please enter a valid YouTube video URL.');

            return;
        }

        // Avoid duplicate video IDs
        foreach ($this->videos as $v) {
            if ($v['video_id'] === $preview['video_id']) {
                $this->videoError = __('This video has already been added.');

                return;
            }
        }

        $this->videos[] = [
            'id' => null,
            'youtube_url' => $url,
            'video_id' => $preview['video_id'],
            'title' => $preview['title'],
            'thumbnail_url' => $preview['thumbnail_url'],
            'sort_order' => count($this->videos),
        ];

        $this->newVideoUrl = '';
        $this->pendingVideoPreview = null;
        $this->videoError = '';
    }

    public function removeVideo(int $index): void
    {
        if (isset($this->videos[$index])) {
            unset($this->videos[$index]);
            $this->videos = array_values($this->videos);
            foreach ($this->videos as $i => $v) {
                $this->videos[$i]['sort_order'] = $i;
            }
        }
    }

    public function moveVideoUp(int $index): void
    {
        if ($index > 0 && isset($this->videos[$index])) {
            $prev = $this->videos[$index - 1];
            $this->videos[$index - 1] = $this->videos[$index];
            $this->videos[$index] = $prev;

            $this->videos[$index - 1]['sort_order'] = $index - 1;
            $this->videos[$index]['sort_order'] = $index;
        }
    }

    public function moveVideoDown(int $index): void
    {
        if ($index < count($this->videos) - 1 && isset($this->videos[$index])) {
            $next = $this->videos[$index + 1];
            $this->videos[$index + 1] = $this->videos[$index];
            $this->videos[$index] = $next;

            $this->videos[$index]['sort_order'] = $index;
            $this->videos[$index + 1]['sort_order'] = $index + 1;
        }
    }

    public function watchVideo(string $videoId, string $title = ''): void
    {
        $this->watchVideoId = $videoId;
        $this->watchVideoTitle = $title;
        $this->showWatchModal = true;
    }

    public function closeWatchModal(): void
    {
        $this->showWatchModal = false;
        $this->watchVideoId = null;
        $this->watchVideoTitle = null;
    }

    public function addLinkMaterial(): void
    {
        $this->materialError = '';
        $title = trim($this->materialTitle);
        $url = trim($this->materialUrl);

        if ($title === '') {
            $this->materialError = __('Please provide a title for the learning resource.');

            return;
        }

        if ($url === '' || ! filter_var($url, FILTER_VALIDATE_URL)) {
            $this->materialError = __('Please provide a valid web link (e.g. https://...).');

            return;
        }

        $this->materials[] = [
            'id' => null,
            'type' => 'link',
            'title' => $title,
            'url' => $url,
            'file_asset_id' => null,
            'file_name' => null,
            'file_size' => null,
            'sort_order' => count($this->materials),
        ];

        $this->materialTitle = '';
        $this->materialUrl = '';
        $this->materialError = '';
    }

    public function uploadFileMaterial(): void
    {
        $this->materialError = '';

        if (! $this->materialFile) {
            $this->materialError = __('Please select a file to upload.');

            return;
        }

        $this->validate([
            'materialFile' => ['required', 'file', 'max:51200'],
        ]);

        /** @var User $user */
        $user = auth()->user();
        $fileService = app(FileService::class);

        $title = trim($this->materialTitle);
        if ($title === '') {
            $origName = $this->materialFile->getClientOriginalName();
            $title = pathinfo($origName, PATHINFO_FILENAME);
        }

        try {
            $fileAsset = $fileService->store(
                $this->materialFile,
                'material',
                ['pdf', 'jpg', 'jpeg', 'png', 'zip', 'doc', 'docx', 'mp4'],
                $user
            );

            $this->materials[] = [
                'id' => null,
                'type' => 'file',
                'title' => $title,
                'url' => null,
                'file_asset_id' => $fileAsset->id,
                'file_name' => $fileAsset->original_name,
                'file_size' => $this->formatFileSize($fileAsset->size),
                'sort_order' => count($this->materials),
            ];

            $this->materialFile = null;
            $this->materialTitle = '';
            $this->materialError = '';
        } catch (\Throwable $e) {
            $this->materialError = $e->getMessage();
        }
    }

    public function removeMaterial(int $index): void
    {
        if (isset($this->materials[$index])) {
            unset($this->materials[$index]);
            $this->materials = array_values($this->materials);
            foreach ($this->materials as $i => $m) {
                $this->materials[$i]['sort_order'] = $i;
            }
        }
    }

    public function moveMaterialUp(int $index): void
    {
        if ($index > 0 && isset($this->materials[$index])) {
            $prev = $this->materials[$index - 1];
            $this->materials[$index - 1] = $this->materials[$index];
            $this->materials[$index] = $prev;

            $this->materials[$index - 1]['sort_order'] = $index - 1;
            $this->materials[$index]['sort_order'] = $index;
        }
    }

    public function moveMaterialDown(int $index): void
    {
        if ($index < count($this->materials) - 1 && isset($this->materials[$index])) {
            $next = $this->materials[$index + 1];
            $this->materials[$index + 1] = $this->materials[$index];
            $this->materials[$index] = $next;

            $this->materials[$index]['sort_order'] = $index;
            $this->materials[$index + 1]['sort_order'] = $index + 1;
        }
    }

    protected function formatFileSize(?int $bytes): ?string
    {
        if (! $bytes) {
            return null;
        }

        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 1).' MB';
        }

        return number_format($bytes / 1024, 0).' KB';
    }

    public function publishActivity(int $id): void
    {
        $institutionId = current_institution_id() ?? 1;
        /** @var Activity $activity */
        $activity = Activity::where('institution_id', $institutionId)->findOrFail($id);
        $this->authorize('publish', $activity);

        $wasPublished = $activity->status === ActivityStatus::Published;
        $activity->update(['status' => ActivityStatus::Published->value]);

        if (! $wasPublished) {
            $this->notifyActivityPublished($activity);
        }

        session()->flash('success', __("Activity ':title' published.", ['title' => $activity->title]));
    }

    private function notifyActivityPublished(Activity $activity): void
    {
        $activity->loadMissing('schoolClass');
        $schoolClass = $activity->schoolClass;
        if ($schoolClass === null) {
            return;
        }

        app(NotificationService::class)->notifyClassRecipients(
            schoolClass: $schoolClass,
            eventType: 'activity_material',
            title: __('🎨 New Nursery Activity: :title', ['title' => $activity->title]),
            message: __('A new activity ":title" has been published for :class.', [
                'title' => $activity->title,
                'class' => $schoolClass->title,
            ]),
            data: [
                'activity_id' => $activity->id,
                'class_id' => $schoolClass->id,
            ],
            url: route('parent.activities.show', ['activity' => $activity->id]),
            includeStudents: false,
            includeGuardians: true,
        );
    }

    public function closeActivity(int $id): void
    {
        $institutionId = current_institution_id() ?? 1;
        /** @var Activity $activity */
        $activity = Activity::where('institution_id', $institutionId)->findOrFail($id);
        $this->authorize('close', $activity);

        $activity->update(['status' => ActivityStatus::Closed->value]);
        session()->flash('success', __("Activity ':title' closed.", ['title' => $activity->title]));
    }

    public function reopenActivity(int $id): void
    {
        $institutionId = current_institution_id() ?? 1;
        /** @var Activity $activity */
        $activity = Activity::where('institution_id', $institutionId)->findOrFail($id);
        $this->authorize('publish', $activity);

        $activity->update(['status' => ActivityStatus::Published->value]);
        session()->flash('success', __("Activity ':title' reopened.", ['title' => $activity->title]));
    }

    public function confirmDelete(int $id): void
    {
        $institutionId = current_institution_id() ?? 1;
        /** @var Activity $activity */
        $activity = Activity::where('institution_id', $institutionId)->findOrFail($id);
        $this->authorize('delete', $activity);

        $this->activityToDeleteId = $activity->id;
        $this->showDeleteModal = true;
    }

    public function deleteActivity(): void
    {
        if (! $this->activityToDeleteId) {
            return;
        }

        $institutionId = current_institution_id() ?? 1;
        /** @var Activity $activity */
        $activity = Activity::where('institution_id', $institutionId)->findOrFail($this->activityToDeleteId);
        $this->authorize('delete', $activity);

        $title = $activity->title;
        $activity->delete();

        $this->showDeleteModal = false;
        $this->activityToDeleteId = null;

        session()->flash('success', __("Activity ':title' deleted.", ['title' => $title]));
    }

    public function openExtensionModal(int $activityId): void
    {
        $institutionId = current_institution_id() ?? 1;
        /** @var Activity $activity */
        $activity = Activity::where('institution_id', $institutionId)->findOrFail($activityId);
        $this->authorize('update', $activity);

        $this->extendingActivityId = $activityId;
        $this->extensionTarget = 'everyone';
        $this->extensionStudentId = null;
        $this->extensionReason = '';
        $this->extensionError = '';

        $effectiveDeadline = $activity->effectiveDeadlineForStudent();
        $this->newDeadline = $effectiveDeadline !== null
            ? $effectiveDeadline->copy()->addDays(2)->format('Y-m-d\TH:i')
            : now()->addDays(2)->format('Y-m-d\TH:i');

        $this->showExtensionModal = true;
    }

    public function closeExtensionModal(): void
    {
        $this->showExtensionModal = false;
        $this->extendingActivityId = null;
        $this->extensionTarget = 'everyone';
        $this->extensionStudentId = null;
        $this->newDeadline = '';
        $this->extensionReason = '';
        $this->extensionError = '';
    }

    public function saveExtension(?DeadlineExtensionService $extensionService = null): void
    {
        $extensionService ??= app(DeadlineExtensionService::class);

        if ($this->extendingActivityId === null) {
            return;
        }

        $institutionId = current_institution_id() ?? 1;
        /** @var Activity $activity */
        $activity = Activity::where('institution_id', $institutionId)->findOrFail($this->extendingActivityId);
        $this->authorize('update', $activity);

        $rules = [
            'extensionTarget' => ['required', 'in:everyone,individual'],
            'newDeadline' => ['required', 'date'],
            'extensionReason' => ['required', 'string', 'min:5', 'max:500'],
        ];

        if ($this->extensionTarget === 'individual') {
            $rules['extensionStudentId'] = ['required', 'integer', 'exists:students,id'];
        }

        $this->validate($rules);

        $newDeadlineCarbon = Carbon::parse($this->newDeadline);
        $currentDeadline = $activity->effectiveDeadlineForStudent($this->extensionTarget === 'individual' ? $this->extensionStudentId : null);

        if ($currentDeadline !== null && $newDeadlineCarbon->lte($currentDeadline)) {
            $this->extensionError = __('The new deadline must be strictly after the current deadline (:date).', [
                'date' => $currentDeadline->format('M j, Y • g:i A'),
            ]);

            return;
        }

        if ($newDeadlineCarbon->isPast()) {
            $this->extensionError = __('The new extended deadline cannot be in the past.');

            return;
        }

        try {
            /** @var User $currentUser */
            $currentUser = auth()->user();

            $extensionService->extendActivityDeadline(
                activity: $activity,
                extendedBy: $currentUser,
                newDeadline: $newDeadlineCarbon,
                reason: $this->extensionReason,
                studentId: $this->extensionTarget === 'individual' ? $this->extensionStudentId : null,
            );

            session()->flash('success', __('Deadline extension granted successfully and parents notified.'));
            $this->closeExtensionModal();
        } catch (\Throwable $e) {
            $this->extensionError = $e->getMessage();
        }
    }

    public function openExtensionLogModal(int $activityId): void
    {
        $institutionId = current_institution_id() ?? 1;
        /** @var Activity $activity */
        $activity = Activity::where('institution_id', $institutionId)->findOrFail($activityId);
        $this->authorize('view', $activity);

        $this->extensionLogActivityId = $activityId;
        $this->showExtensionLogModal = true;
    }

    public function closeExtensionLogModal(): void
    {
        $this->showExtensionLogModal = false;
        $this->extensionLogActivityId = null;
    }

    public function render(): View
    {
        $institutionId = current_institution_id() ?? 1;
        /** @var User $user */
        $user = auth()->user();

        // Available classes for dropdown and filter
        $classes = SchoolClass::where('institution_id', $institutionId)
            ->when(! $user->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value]), function (Builder $q) use ($user) {
                $q->where('kind', ClassKind::NurseryGroup->value)
                    ->where(function (Builder $sub) use ($user) {
                        $sub->where('teacher_id', $user->id)
                            ->orWhere('kind', ClassKind::NurseryGroup->value);
                    });
            })
            ->orderBy('title')
            ->get();

        // Query activities
        $query = Activity::where('institution_id', $institutionId)
            ->with(['schoolClass', 'creator', 'videos', 'materials.fileAsset', 'extensions.student', 'extensions.extendedBy']);

        if ($this->statusFilter !== 'all') {
            $query->where('status', $this->statusFilter);
        }

        if ($this->classFilter !== 'all') {
            $query->where('class_id', (int) $this->classFilter);
        }

        if (! empty(trim($this->search))) {
            $term = '%'.trim($this->search).'%';
            $query->where(function (Builder $q) use ($term) {
                $q->where('title', 'like', $term)
                    ->orWhere('description', 'like', $term)
                    ->orWhere('instructions', 'like', $term);
            });
        }

        $activities = $query->orderByDesc('created_at')->paginate(10);

        // Stats summary
        $stats = [
            'total' => Activity::where('institution_id', $institutionId)->count(),
            'published' => Activity::where('institution_id', $institutionId)->where('status', ActivityStatus::Published->value)->count(),
            'draft' => Activity::where('institution_id', $institutionId)->where('status', ActivityStatus::Draft->value)->count(),
            'closed' => Activity::where('institution_id', $institutionId)->where('status', ActivityStatus::Closed->value)->count(),
        ];

        /** @var Activity|null $extendingActivity */
        $extendingActivity = $this->extendingActivityId !== null
            ? Activity::with('schoolClass.students')->where('institution_id', $institutionId)->find($this->extendingActivityId)
            : null;

        /** @var Activity|null $extensionLogActivity */
        $extensionLogActivity = $this->extensionLogActivityId !== null
            ? Activity::with(['extensions.student', 'extensions.extendedBy'])->where('institution_id', $institutionId)->find($this->extensionLogActivityId)
            : null;

        return view('livewire.teacher.activity-manager', [
            'activities' => $activities,
            'classes' => $classes,
            'stats' => $stats,
            'extendingActivity' => $extendingActivity,
            'extensionLogActivity' => $extensionLogActivity,
        ]);
    }
}
