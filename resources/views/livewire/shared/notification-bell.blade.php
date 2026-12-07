<div class="relative" wire:poll.15s @click.outside="notifDropdown = false" @keydown.escape.window="notifDropdown = false">
    <button
        type="button"
        @click="notifDropdown = !notifDropdown"
        :aria-expanded="notifDropdown"
        aria-haspopup="menu"
        class="p-2 rounded-lg text-slate-600 hover:text-slate-900 hover:bg-slate-100 relative cursor-pointer min-h-[44px] min-w-[44px] inline-flex items-center justify-center"
        aria-label="{{ __('Notifications') }}"
    >
        <svg class="w-5 h-5" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
        </svg>
        @if ($unreadCount > 0)
            <span class="absolute -top-0.5 -right-0.5 inline-flex items-center justify-center min-w-[18px] h-[18px] px-1 rounded-full bg-rose-600 text-white text-[10px] font-bold ring-2 ring-white">
                {{ $unreadCount > 99 ? '99+' : $unreadCount }}
            </span>
        @endif
    </button>

    <div
        x-show="notifDropdown"
        x-transition
        x-cloak
        role="menu"
        aria-label="{{ __('Recent Notifications') }}"
        class="absolute right-0 mt-2 w-[calc(100vw-2rem)] sm:w-96 max-w-sm bg-white rounded-2xl shadow-xl border border-slate-200 overflow-hidden z-50"
    >
        <div class="px-4 py-2.5 bg-slate-50 border-b border-slate-100 flex items-center justify-between">
            <span class="text-xs font-bold text-slate-800 uppercase tracking-wider">
                {{ __('Notifications') }}
                @if ($unreadCount > 0)
                    <span class="ml-1 text-rose-600">({{ $unreadCount }})</span>
                @endif
            </span>
            @if ($unreadCount > 0)
                <button
                    type="button"
                    wire:click="markAllRead"
                    class="text-[11px] text-brand-600 hover:text-brand-800 font-semibold cursor-pointer"
                >
                    {{ __('Mark all read') }}
                </button>
            @endif
        </div>

        <div class="max-h-80 overflow-y-auto divide-y divide-slate-100">
            @forelse ($recentNotifications as $notif)
                @php
                    $payload = is_array($notif->data) ? $notif->data : [];
                    $title = (string) ($payload['title'] ?? __('Portal Notification'));
                    $message = (string) ($payload['message'] ?? '');
                    $isUnread = $notif->read_at === null;
                @endphp
                <button
                    type="button"
                    wire:click="openNotification('{{ $notif->id }}')"
                    class="w-full text-left px-4 py-3 hover:bg-slate-50 transition flex items-start gap-2.5 cursor-pointer {{ $isUnread ? 'bg-indigo-50/40' : '' }}"
                >
                    <span class="mt-1.5 w-2 h-2 rounded-full shrink-0 {{ $isUnread ? 'bg-brand-600' : 'bg-transparent' }}"></span>
                    <div class="min-w-0 flex-1 space-y-0.5">
                        <div class="text-xs font-bold text-slate-900 truncate">{{ $title }}</div>
                        @if ($message !== '')
                            <div class="text-xs text-slate-600 line-clamp-2">{{ $message }}</div>
                        @endif
                        <div class="text-[10px] text-slate-500">
                            {{ $notif->created_at?->diffForHumans() }}
                        </div>
                    </div>
                </button>
            @empty
                <div class="py-8 text-center text-xs text-slate-500">
                    {{ __('No notifications yet') }}
                </div>
            @endforelse
        </div>

        <div class="px-4 py-2.5 bg-slate-50 border-t border-slate-100 text-center">
            <a
                href="{{ route('notifications.index') }}"
                class="text-xs font-bold text-brand-600 hover:text-brand-800 hover:underline"
            >
                {{ __('Open Notification Centre & Push Settings →') }}
            </a>
        </div>
    </div>
</div>
