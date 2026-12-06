<?php

declare(strict_types=1);

namespace App\Livewire\Shared;

use App\Enums\RoleName;
use App\Models\User;
use App\Services\AnnouncementService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
class AnnouncementBoard extends Component
{
    use WithPagination;

    public string $scopeFilter = 'all';

    public string $search = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedScopeFilter(): void
    {
        $this->resetPage();
    }

    public function render(AnnouncementService $service): View
    {
        /** @var User|null $user */
        $user = auth()->user();
        if ($user === null || $user->isSuspended() || $user->isDeactivated() || $user->institution_id === null) {
            abort(403, __('Unauthorized.'));
        }

        $cleanSearch = trim($this->search);

        $announcements = $service->queryVisibleForUser($user)
            ->when($this->scopeFilter !== 'all', fn ($q) => $q->where('scope', $this->scopeFilter))
            ->when($cleanSearch !== '', function ($q) use ($cleanSearch): void {
                $like = "%{$cleanSearch}%";
                $q->where(function ($sq) use ($like): void {
                    $sq->where('title', 'like', $like)
                        ->orWhere('body', 'like', $like);
                });
            })
            ->paginate(10);

        return view('livewire.shared.announcement-board', [
            'announcements' => $announcements,
            'canManage' => $user->hasAnyRole([
                RoleName::SuperAdmin->value,
                RoleName::Admin->value,
                RoleName::Teacher->value,
            ]),
        ])->layout('layouts.app', [
            'title' => __('Announcements'),
            'header' => __('Portal Noticeboard & Announcements'),
        ]);
    }
}
