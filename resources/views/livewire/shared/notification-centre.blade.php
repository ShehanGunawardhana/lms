<div
    class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6"
    x-data="pwaPushManager({
        subscribeUrl: '{{ route('push-subscriptions.store') }}',
        unsubscribeUrl: '{{ route('push-subscriptions.destroy') }}',
        csrfToken: '{{ csrf_token() }}',
        vapidPublicKey: '{{ $vapidPublicKey }}'
    })"
>
    {{-- Header --}}
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-slate-900">{{ __('In-App Notification Centre') }}</h1>
            <p class="mt-1 text-sm text-slate-600">
                {{ __('Review portal alerts, announcements, and PWA browser push subscriptions (§12).') }}
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @if ($unreadCount > 0)
                <button
                    type="button"
                    wire:click="markAllRead"
                    class="rounded-xl bg-brand-600 px-4 py-2 text-xs font-bold text-white hover:bg-brand-700 cursor-pointer"
                >
                    {{ __('Mark All Read') }} ({{ $unreadCount }})
                </button>
            @endif
            <button
                type="button"
                wire:click="clearRead"
                class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer"
            >
                {{ __('Clear Read') }}
            </button>
        </div>
    </div>

    @if ($statusMessage !== '')
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800">
            {{ $statusMessage }}
        </div>
    @endif

    @if ($errorMessage !== '')
        <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-medium text-rose-800">
            {{ $errorMessage }}
        </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        {{-- Left Column: Notification Feed --}}
        <div class="lg:col-span-8 space-y-4">
            <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs flex flex-wrap items-center justify-between gap-3">
                <div class="flex flex-wrap gap-2">
                    @foreach (['all' => __('All') . " ({$totalCount})", 'unread' => __('Unread') . " ({$unreadCount})", 'read' => __('Read')] as $key => $label)
                        <button
                            type="button"
                            wire:click="$set('statusFilter', '{{ $key }}')"
                            class="px-3.5 py-2 rounded-xl text-xs font-bold transition cursor-pointer {{ $statusFilter === $key ? 'bg-brand-600 text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' }}"
                        >
                            {{ $label }}
                        </button>
                    @endforeach
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <select wire:model.live="eventFilter" class="rounded-xl border border-slate-300 px-3 py-2 text-xs text-slate-700">
                        <option value="all">{{ __('All Events') }}</option>
                        @foreach ($eventTypes as $evKey => $evLabel)
                            <option value="{{ $evKey }}">{{ $evLabel }}</option>
                        @endforeach
                    </select>

                    <input
                        type="text"
                        wire:model.live.debounce.300ms="search"
                        placeholder="{{ __('Search notifications...') }}"
                        class="w-48 rounded-xl border border-slate-300 px-3 py-2 text-xs"
                    />
                </div>
            </div>

            <div class="bg-white rounded-2xl border border-slate-200 shadow-xs divide-y divide-slate-100 overflow-hidden">
                @forelse ($notifications as $notif)
                    @php
                        $payload = is_array($notif->data) ? $notif->data : [];
                        $title = (string) ($payload['title'] ?? __('Portal Notification'));
                        $message = (string) ($payload['message'] ?? '');
                        $eventType = (string) ($payload['event_type'] ?? ($payload['type'] ?? 'portal'));
                        $isUnread = $notif->read_at === null;
                    @endphp
                    <div class="p-4 sm:p-5 flex flex-col sm:flex-row sm:items-start sm:justify-between gap-4 {{ $isUnread ? 'bg-indigo-50/35' : '' }}">
                        <div class="space-y-1 flex-1 min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                @if ($isUnread)
                                    <span class="w-2 h-2 rounded-full bg-brand-600 shrink-0"></span>
                                @endif
                                <span class="text-sm font-bold text-slate-900">{{ $title }}</span>
                                <span class="inline-flex items-center px-2 py-0.5 rounded bg-slate-100 text-slate-600 font-mono text-[10px]">
                                    {{ $eventType }}
                                </span>
                            </div>

                            @if ($message !== '')
                                <p class="text-xs text-slate-600 leading-relaxed">{{ $message }}</p>
                            @endif

                            <div class="text-[11px] text-slate-400">
                                {{ $notif->created_at?->format('M j, Y • g:i A') }} ({{ $notif->created_at?->diffForHumans() }})
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center gap-2 shrink-0">
                            <button
                                type="button"
                                wire:click="openNotification('{{ $notif->id }}')"
                                class="rounded-lg bg-brand-50 px-3 py-1.5 text-xs font-bold text-brand-700 hover:bg-brand-100 cursor-pointer"
                            >
                                {{ __('Open') }}
                            </button>
                            @if ($isUnread)
                                <button
                                    type="button"
                                    wire:click="markRead('{{ $notif->id }}')"
                                    class="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer"
                                >
                                    {{ __('Mark Read') }}
                                </button>
                            @else
                                <button
                                    type="button"
                                    wire:click="markUnread('{{ $notif->id }}')"
                                    class="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer"
                                >
                                    {{ __('Unread') }}
                                </button>
                            @endif
                            <button
                                type="button"
                                wire:click="deleteNotification('{{ $notif->id }}')"
                                class="rounded-lg border border-rose-200 bg-rose-50 px-2.5 py-1.5 text-xs font-semibold text-rose-700 hover:bg-rose-100 cursor-pointer"
                            >
                                {{ __('Delete') }}
                            </button>
                        </div>
                    </div>
                @empty
                    <div class="p-10 text-center text-sm text-slate-500">
                        {{ __('No notifications match your current filter.') }}
                    </div>
                @endforelse
            </div>

            @if ($notifications->hasPages())
                <div>
                    {{ $notifications->links() }}
                </div>
            @endif
        </div>

        {{-- Right Column: PWA Web Push Controls (§12) --}}
        <div class="lg:col-span-4 space-y-4">
            <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-xs space-y-4">
                <div>
                    <h2 class="text-base font-bold text-slate-900">{{ __('PWA Web Push') }}</h2>
                    <p class="mt-1 text-xs text-slate-500">
                        {{ __('Receive instant browser & mobile lockscreen alerts even when the portal tab is closed.') }}
                    </p>
                </div>

                @if (! $webPushEnabled)
                    <div class="rounded-xl border border-amber-200 bg-amber-50 p-3 text-xs font-medium text-amber-800">
                        {{ __('PWA Web Push is currently disabled by portal configuration.') }}
                    </div>
                @else
                    <div class="rounded-xl border border-slate-200 bg-slate-50 p-3 text-xs space-y-1">
                        <div class="font-semibold text-slate-700">
                            {{ __('Browser status') }}:
                            <span x-text="statusLabel" class="font-bold text-indigo-700"></span>
                        </div>
                        <template x-if="clientNotice">
                            <p class="text-[11px] text-slate-600" x-text="clientNotice"></p>
                        </template>
                    </div>

                    <div class="flex flex-col gap-2">
                        <button
                            type="button"
                            @click="enablePush()"
                            x-show="!isBrowserSubscribed"
                            class="w-full rounded-xl bg-brand-600 px-4 py-2.5 text-xs font-bold text-white hover:bg-brand-700 cursor-pointer"
                        >
                            📲 {{ __('Enable Browser Push') }}
                        </button>

                        <button
                            type="button"
                            @click="disablePush()"
                            x-show="isBrowserSubscribed"
                            x-cloak
                            class="w-full rounded-xl border border-rose-300 bg-rose-50 px-4 py-2.5 text-xs font-bold text-rose-700 hover:bg-rose-100 cursor-pointer"
                        >
                            {{ __('Disable Browser Push') }}
                        </button>

                        <button
                            type="button"
                            wire:click="sendTestPush"
                            class="w-full rounded-xl border border-slate-300 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer"
                        >
                            {{ __('Send Test Push') }}
                        </button>
                    </div>
                @endif

                <div class="pt-3 border-t border-slate-100 space-y-2.5">
                    <div class="text-xs font-bold uppercase tracking-wider text-slate-500">
                        {{ __('Registered Devices') }} ({{ $subscriptions->count() }})
                    </div>

                    @forelse ($subscriptions as $sub)
                        <div class="rounded-xl border border-slate-200 p-3 text-xs flex items-start justify-between gap-2">
                            <div class="min-w-0 space-y-0.5">
                                <div class="font-semibold text-slate-800 truncate">
                                    {{ $sub->user_agent ?: __('Browser Device') }}
                                </div>
                                <div class="text-[11px] text-slate-400">
                                    {{ __('Last active') }}: {{ ($sub->last_used_at ?? $sub->updated_at)?->diffForHumans() }}
                                </div>
                            </div>
                            <button
                                type="button"
                                wire:click="removeSubscription({{ $sub->id }})"
                                class="text-xs font-semibold text-rose-600 hover:underline shrink-0 cursor-pointer"
                            >
                                {{ __('Remove') }}
                            </button>
                        </div>
                    @empty
                        <p class="text-xs text-slate-400">{{ __('No push devices subscribed yet.') }}</p>
                    @endforelse
                </div>

                <div class="pt-2 border-t border-slate-100">
                    <a href="{{ route('profile.show') }}" class="text-xs font-bold text-brand-600 hover:underline">
                        {{ __('Configure per-event channel preferences →') }}
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

@script
<script>
    Alpine.data('pwaPushManager', (config) => ({
        statusLabel: 'Checking...',
        isBrowserSubscribed: false,
        clientNotice: '',

        async init() {
            if (!window.portalPush || !window.portalPush.isSupported()) {
                this.statusLabel = 'Not Supported';
                this.clientNotice = 'Your browser does not support Service Worker Web Push.';
                return;
            }
            const sub = await window.portalPush.getCurrentSubscription();
            this.isBrowserSubscribed = !!sub;
            this.statusLabel = sub ? 'Subscribed' : ('Permission: ' + window.portalPush.getPermission());
        },

        async enablePush() {
            this.clientNotice = '';
            try {
                await window.portalPush.subscribe(config.subscribeUrl, config.csrfToken, config.vapidPublicKey);
                this.isBrowserSubscribed = true;
                this.statusLabel = 'Subscribed';
                this.clientNotice = 'This browser is now subscribed to PWA Web Push alerts.';
                this.$wire.$refresh();
            } catch (err) {
                this.clientNotice = err?.message || 'Could not enable Web Push.';
            }
        },

        async disablePush() {
            this.clientNotice = '';
            try {
                await window.portalPush.unsubscribe(config.unsubscribeUrl, config.csrfToken);
                this.isBrowserSubscribed = false;
                this.statusLabel = 'Unsubscribed';
                this.$wire.$refresh();
            } catch (err) {
                this.clientNotice = err?.message || 'Could not disable Web Push.';
            }
        }
    }));
</script>
@endscript
