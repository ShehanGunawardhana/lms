<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Enums\AnnouncementScope;
use App\Enums\RoleName;
use App\Models\Announcement;
use App\Models\Batch;
use App\Models\SchoolClass;
use App\Models\User;
use App\Services\AnnouncementService;
use App\Support\Scopes\InstitutionScope;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
class AnnouncementManager extends Component
{
    use WithPagination;

    public string $scopeFilter = 'all';

    public string $search = '';

    public bool $showCreateModal = false;

    public string $scope = 'everyone';

    public ?int $classId = null;

    public ?int $batchId = null;

    public string $targetGroup = '';

    public string $groupMode = 'batch';

    public string $title = '';

    public string $body = '';

    public bool $isPinned = false;

    public string $publishAt = '';

    public string $statusMessage = '';

    public string $errorMessage = '';

    public function mount(): void
    {
        $user = $this->requirePublisher();
        if (! $user->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value])) {
            $this->scope = AnnouncementScope::ClassTarget->value;
        }
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedScopeFilter(): void
    {
        $this->resetPage();
    }

    public function openCreateModal(): void
    {
        $user = $this->requirePublisher();
        $this->errorMessage = '';
        $this->statusMessage = '';
        $this->title = '';
        $this->body = '';
        $this->isPinned = false;
        $this->publishAt = '';
        $this->classId = null;
        $this->batchId = null;
        $this->targetGroup = '';
        $this->scope = $user->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value])
            ? AnnouncementScope::Everyone->value
            : AnnouncementScope::ClassTarget->value;
        $this->showCreateModal = true;
    }

    public function closeCreateModal(): void
    {
        $this->showCreateModal = false;
    }

    public function createAnnouncement(AnnouncementService $service): void
    {
        $this->errorMessage = '';
        $this->statusMessage = '';

        $user = $this->requirePublisher();
        $institutionId = $this->resolveInstitutionId($user);

        $this->validate([
            'scope' => ['required', 'in:everyone,class,group'],
            'title' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:10000'],
            'publishAt' => ['nullable', 'date'],
        ]);

        try {
            $announcement = $service->createAnnouncement(
                actor: $user,
                data: [
                    'scope' => $this->scope,
                    'class_id' => $this->scope === AnnouncementScope::ClassTarget->value ? $this->classId : null,
                    'batch_id' => ($this->scope === AnnouncementScope::Group->value && $this->groupMode === 'batch') ? $this->batchId : null,
                    'target_group' => ($this->scope === AnnouncementScope::Group->value && $this->groupMode === 'named') ? $this->targetGroup : null,
                    'title' => $this->title,
                    'body' => $this->body,
                    'is_pinned' => $this->isPinned,
                    'publish_at' => trim($this->publishAt) !== '' ? $this->publishAt : null,
                ],
                institutionId: $institutionId,
            );
        } catch (AuthorizationException $e) {
            abort(403, $e->getMessage());
        } catch (InvalidArgumentException $e) {
            $this->errorMessage = $e->getMessage();

            return;
        }

        $this->showCreateModal = false;
        $this->resetPage();
        $this->statusMessage = $announcement->sent_at !== null
            ? __('Announcement published and sent to :count recipient(s).', ['count' => $announcement->recipients_count])
            : __('Announcement scheduled for :date.', ['date' => $announcement->publish_at?->format('M j, Y H:i') ?? '']);
    }

    public function togglePin(int $announcementId): void
    {
        $user = $this->requirePublisher();
        $announcement = Announcement::withoutGlobalScope(InstitutionScope::class)->findOrFail($announcementId);

        if (! Gate::forUser($user)->allows('update', $announcement)) {
            abort(403, __('You are not authorized to update this announcement.'));
        }

        $announcement->update(['is_pinned' => ! $announcement->is_pinned]);
        $this->statusMessage = $announcement->is_pinned ? __('Announcement pinned.') : __('Announcement unpinned.');
    }

    public function dispatchNow(int $announcementId, AnnouncementService $service): void
    {
        $user = $this->requirePublisher();
        $announcement = Announcement::withoutGlobalScope(InstitutionScope::class)->findOrFail($announcementId);

        if (! Gate::forUser($user)->allows('update', $announcement)) {
            abort(403, __('You are not authorized to dispatch this announcement.'));
        }

        if ($announcement->publish_at !== null && $announcement->publish_at->isFuture()) {
            $announcement->update(['publish_at' => now()]);
        }

        $count = $service->publishAndNotify($announcement, $user);
        $this->statusMessage = __('Announcement dispatched to :count recipient(s).', ['count' => $count]);
    }

    public function deleteAnnouncement(int $announcementId, AnnouncementService $service): void
    {
        $user = $this->requirePublisher();
        $announcement = Announcement::withoutGlobalScope(InstitutionScope::class)->findOrFail($announcementId);

        try {
            $service->deleteAnnouncement($user, $announcement);
        } catch (AuthorizationException $e) {
            abort(403, $e->getMessage());
        }

        $this->statusMessage = __('Announcement deleted.');
    }

    public function render(AnnouncementService $service): View
    {
        $user = $this->requirePublisher();
        $institutionId = $this->resolveInstitutionId($user);
        $isAdmin = $user->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value]);

        $cleanSearch = trim($this->search);

        $announcements = Announcement::withoutGlobalScope(InstitutionScope::class)
            ->with(['schoolClass', 'batch', 'creator'])
            ->where('institution_id', $institutionId)
            ->when(! $isAdmin, fn ($q) => $q->where('created_by', $user->id))
            ->when($this->scopeFilter !== 'all', fn ($q) => $q->where('scope', $this->scopeFilter))
            ->when($cleanSearch !== '', function ($q) use ($cleanSearch): void {
                $like = "%{$cleanSearch}%";
                $q->where(function ($sq) use ($like): void {
                    $sq->where('title', 'like', $like)
                        ->orWhere('body', 'like', $like);
                });
            })
            ->orderByDesc('is_pinned')
            ->latest('id')
            ->paginate(12);

        $classes = SchoolClass::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $institutionId)
            ->when(! $isAdmin, fn ($q) => $q->where('teacher_id', $user->id))
            ->orderBy('title')
            ->get();

        $batches = $isAdmin
            ? Batch::withoutGlobalScope(InstitutionScope::class)
                ->where('institution_id', $institutionId)
                ->orderBy('name')
                ->get()
            : collect();

        return view('livewire.admin.announcement-manager', [
            'isAdmin' => $isAdmin,
            'announcements' => $announcements,
            'classes' => $classes,
            'batches' => $batches,
            'namedGroups' => $service->availableTargetGroups(),
        ])->layout('layouts.app', [
            'title' => __('Announcements'),
            'header' => __('Manage Announcements'),
        ]);
    }

    private function requirePublisher(): User
    {
        /** @var User|null $user */
        $user = auth()->user();

        if ($user === null || $user->isSuspended() || $user->isDeactivated()) {
            abort(403, __('Unauthorized.'));
        }

        if (! $user->hasAnyRole([
            RoleName::SuperAdmin->value,
            RoleName::Admin->value,
            RoleName::Teacher->value,
        ])) {
            abort(403, __('Only administrators, teachers, and lecturers can publish announcements.'));
        }

        return $user;
    }

    private function resolveInstitutionId(User $user): int
    {
        $resolved = current_institution_id() ?? $user->institution_id;
        if ($resolved === null) {
            abort(403, __('No active institution resolved.'));
        }

        return (int) $resolved;
    }
}
