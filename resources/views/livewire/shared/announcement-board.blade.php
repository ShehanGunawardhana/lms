<div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-slate-900">{{ __('Announcements') }}</h1>
            <p class="mt-1 text-sm text-slate-600">
                {{ __('Important institution notices, class updates, and group bulletins (§12).') }}
            </p>
        </div>

        @if ($canManage)
            <a
                href="{{ route('admin.announcements') }}"
                class="inline-flex items-center justify-center rounded-xl bg-brand-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-brand-700 transition"
            >
                {{ __('Manage Announcements') }}
            </a>
        @endif
    </div>

    <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap gap-2">
            @foreach (['all' => __('All'), 'everyone' => __('Institution'), 'class' => __('My Classes'), 'group' => __('My Groups')] as $key => $label)
                <button
                    type="button"
                    wire:click="$set('scopeFilter', '{{ $key }}')"
                    class="px-3.5 py-2 rounded-xl text-xs font-bold transition cursor-pointer {{ $scopeFilter === $key ? 'bg-brand-600 text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' }}"
                >
                    {{ $label }}
                </button>
            @endforeach
        </div>

        <input
            type="text"
            wire:model.live.debounce.300ms="search"
            placeholder="{{ __('Search announcements...') }}"
            class="w-64 rounded-xl border border-slate-300 px-3.5 py-2 text-xs focus:border-brand-500 focus:ring-brand-500"
        />
    </div>

    <div class="space-y-4">
        @forelse ($announcements as $item)
            <article class="bg-white rounded-2xl border {{ $item->is_pinned ? 'border-rose-200 ring-1 ring-rose-100' : 'border-slate-200' }} p-6 shadow-xs space-y-2.5">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex flex-wrap items-center gap-2">
                        @if ($item->is_pinned)
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold bg-rose-100 text-rose-800 border border-rose-200">
                                📌 {{ __('Pinned') }}
                            </span>
                        @endif
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-semibold border {{ $item->scope->badgeClass() }}">
                            {{ $item->audienceLabel() }}
                        </span>
                    </div>

                    <span class="text-xs font-mono text-slate-400">
                        {{ ($item->publish_at ?? $item->created_at)?->format('M j, Y • g:i A') }}
                    </span>
                </div>

                <h2 class="text-lg font-bold text-slate-900">{{ $item->title }}</h2>
                <div class="text-sm text-slate-700 whitespace-pre-wrap leading-relaxed">{{ $item->body }}</div>

                <div class="pt-1 text-xs text-slate-500">
                    {{ __('Posted by :author', ['author' => $item->creator->name ?? __('Administration')]) }}
                </div>
            </article>
        @empty
            <div class="bg-white rounded-2xl border border-slate-200 p-10 text-center text-sm text-slate-500">
                {{ __('No announcements to display.') }}
            </div>
        @endforelse

        @if ($announcements->hasPages())
            <div>
                {{ $announcements->links() }}
            </div>
        @endif
    </div>
</div>
