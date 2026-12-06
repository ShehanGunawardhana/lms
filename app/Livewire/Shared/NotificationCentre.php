<?php

declare(strict_types=1);

namespace App\Livewire\Shared;

use App\Models\PushSubscription;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Contracts\View\View;
use Illuminate\Notifications\DatabaseNotification;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
class NotificationCentre extends Component
{
    use WithPagination;

    public string $statusFilter = 'all';

    public string $eventFilter = 'all';

    public string $search = '';

    public string $statusMessage = '';

    public string $errorMessage = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatedEventFilter(): void
    {
        $this->resetPage();
    }

    #[On('notifications-updated')]
    public function syncList(): void {}

    public function markRead(string $notificationId): void
    {
        $user = $this->requireActiveUser();
        /** @var DatabaseNotification|null $notification */
        $notification = $user->notifications()->where('id', $notificationId)->first();

        if ($notification === null) {
            abort(404);
        }

        if ($notification->read_at === null) {
            $notification->markAsRead();
        }
    }

    public function markUnread(string $notificationId): void
    {
        $user = $this->requireActiveUser();
        /** @var DatabaseNotification|null $notification */
        $notification = $user->notifications()->where('id', $notificationId)->first();

        if ($notification === null) {
            abort(404);
        }

        $notification->update(['read_at' => null]);
    }

    public function openNotification(string $notificationId): mixed
    {
        $user = $this->requireActiveUser();
        /** @var DatabaseNotification|null $notification */
        $notification = $user->notifications()->where('id', $notificationId)->first();

        if ($notification === null) {
            abort(404);
        }

        if ($notification->read_at === null) {
            $notification->markAsRead();
        }

        $target = $this->resolveSafeUrl($notification->data);

        return $this->redirect($target, navigate: false);
    }

    public function deleteNotification(string $notificationId): void
    {
        $user = $this->requireActiveUser();
        /** @var DatabaseNotification|null $notification */
        $notification = $user->notifications()->where('id', $notificationId)->first();

        if ($notification === null) {
            abort(404);
        }

        $notification->delete();
        $this->statusMessage = __('Notification deleted.');
    }

    public function markAllRead(): void
    {
        $user = $this->requireActiveUser();
        $user->unreadNotifications()->update(['read_at' => now()]);
        $this->statusMessage = __('All notifications marked as read.');
    }

    public function clearRead(): void
    {
        $user = $this->requireActiveUser();
        $user->readNotifications()->delete();
        $this->statusMessage = __('Read notifications cleared.');
    }

    public function removeSubscription(int $subscriptionId): void
    {
        $user = $this->requireActiveUser();
        $subscription = PushSubscription::query()
            ->where('user_id', $user->id)
            ->find($subscriptionId);

        if ($subscription === null) {
            abort(403, __('Push subscription does not belong to your account.'));
        }

        $subscription->delete();
        $this->statusMessage = __('Push device removed.');
    }

    public function sendTestPush(NotificationService $service): void
    {
        $this->errorMessage = '';
        $this->statusMessage = '';
        $user = $this->requireActiveUser();

        if (! $user->pushSubscriptions()->exists()) {
            $this->errorMessage = __('Register this browser first using "Enable Browser Push" before sending a test push.');

            return;
        }

        $channels = $service->send(
            user: $user,
            eventType: 'announcement',
            title: __('PWA Web Push Test'),
            message: __('Push notifications are active for your account on this device.'),
            data: ['test' => true],
            url: route('notifications.index'),
            overrideChannels: ['push'],
        );

        if (in_array('push', $channels, true)) {
            $this->statusMessage = __('Test push notification dispatched to your registered device(s).');
        } else {
            $this->errorMessage = __('Web Push delivery was skipped because push notifications are disabled in preferences or server config.');
        }
    }

    public function render(NotificationService $notificationService): View
    {
        $user = $this->requireActiveUser();
        $cleanSearch = trim($this->search);

        $notifications = $user->notifications()
            ->when($this->statusFilter === 'unread', static fn ($q) => $q->whereNull('read_at'))
            ->when($this->statusFilter === 'read', static fn ($q) => $q->whereNotNull('read_at'))
            ->when($this->eventFilter !== 'all', function ($q): void {
                $event = $this->eventFilter;
                $q->where(function ($eq) use ($event): void {
                    $eq->where('data->event_type', $event)
                        ->orWhere('data->type', $event);
                });
            })
            ->when($cleanSearch !== '', function ($q) use ($cleanSearch): void {
                $like = "%{$cleanSearch}%";
                $q->where('data', 'like', $like);
            })
            ->latest('created_at')
            ->paginate(15);

        $subscriptions = PushSubscription::query()
            ->where('user_id', $user->id)
            ->latest('id')
            ->get();

        return view('livewire.shared.notification-centre', [
            'notifications' => $notifications,
            'unreadCount' => $user->unreadNotifications()->count(),
            'totalCount' => $user->notifications()->count(),
            'eventTypes' => $notificationService->getAvailableEventTypes(),
            'subscriptions' => $subscriptions,
            'vapidPublicKey' => (string) config('portal.web_push.vapid_public_key', ''),
            'webPushEnabled' => (bool) config('portal.web_push.enabled', true),
        ])->layout('layouts.app', [
            'title' => __('Notification Centre'),
            'header' => __('Notification Centre & PWA Web Push'),
        ]);
    }

    private function requireActiveUser(): User
    {
        /** @var User|null $user */
        $user = auth()->user();
        if ($user === null || $user->isSuspended() || $user->isDeactivated()) {
            abort(403, __('Unauthorized.'));
        }

        return $user;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function resolveSafeUrl(array $data): string
    {
        $raw = $data['url'] ?? ($data['action_url'] ?? null);
        if (! is_string($raw) || trim($raw) === '') {
            return route('notifications.index');
        }

        $trimmed = trim($raw);
        if (str_starts_with($trimmed, '/')) {
            return $trimmed;
        }

        $appHost = parse_url((string) config('app.url'), PHP_URL_HOST);
        $targetHost = parse_url($trimmed, PHP_URL_HOST);

        if ($appHost !== null && $targetHost === $appHost) {
            return $trimmed;
        }

        return route('notifications.index');
    }
}
