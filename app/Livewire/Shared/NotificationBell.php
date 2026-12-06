<?php

declare(strict_types=1);

namespace App\Livewire\Shared;

use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Notifications\DatabaseNotification;
use Livewire\Component;

class NotificationBell extends Component
{
    public function markAllRead(): void
    {
        /** @var User|null $user */
        $user = auth()->user();
        if ($user === null) {
            return;
        }

        $user->unreadNotifications()->update(['read_at' => now()]);
        $this->dispatch('notifications-updated');
    }

    public function openNotification(string $notificationId): mixed
    {
        /** @var User|null $user */
        $user = auth()->user();
        if ($user === null) {
            return null;
        }

        /** @var DatabaseNotification|null $notification */
        $notification = $user->notifications()->where('id', $notificationId)->first();
        if ($notification === null) {
            return null;
        }

        if ($notification->read_at === null) {
            $notification->markAsRead();
        }

        $this->dispatch('notifications-updated');

        $target = $this->resolveSafeUrl($notification->data);

        return $this->redirect($target, navigate: false);
    }

    public function render(): View
    {
        /** @var User|null $user */
        $user = auth()->user();

        if ($user === null) {
            return view('livewire.shared.notification-bell', [
                'unreadCount' => 0,
                'recentNotifications' => collect(),
            ]);
        }

        $unreadCount = $user->unreadNotifications()->count();
        $recent = $user->notifications()->latest('created_at')->limit(8)->get();

        return view('livewire.shared.notification-bell', [
            'unreadCount' => $unreadCount,
            'recentNotifications' => $recent,
        ]);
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
