<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">
    {{-- Page Header --}}
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-slate-900">{{ __('Lecture Materials Library') }}</h1>
            <p class="mt-1 text-sm text-slate-600">
                {{ __('Browse class notes, files, and links organized by billing month and session.') }}
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-3">
            @if ($studentsList->count() > 1)
                <select
                    wire:model.live="selectedStudentId"
                    class="rounded-xl border-slate-300 text-sm font-medium focus:border-brand-500 focus:ring-brand-500"
                >
                    @foreach ($studentsList as $studentOption)
                        <option value="{{ $studentOption->id }}">
                            {{ $studentOption->full_name }} ({{ $studentOption->student_code }})
                        </option>
                    @endforeach
                </select>
            @endif

            @if ($activeStudent)
                <a
                    href="{{ route('student.fees', ['student' => $activeStudent->id]) }}"
                    class="inline-flex items-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-2 text-sm font-semibold text-emerald-700 hover:bg-emerald-100 transition"
                >
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12" />
                    </svg>
                    <span>{{ __('My Fees & Payment Slips') }}</span>
                </a>
            @endif
        </div>
    </div>

    @if (! $activeStudent)
        <div class="rounded-2xl border border-amber-200 bg-amber-50 p-8 text-center space-y-2">
            <h2 class="text-lg font-bold text-slate-900">{{ __('No Linked Student Profile') }}</h2>
            <p class="text-sm text-slate-600">
                {{ __('Link or activate a student profile to view lecture materials for enrolled classes.') }}
            </p>
        </div>
    @else
        {{-- KPI Strip --}}
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">{{ __('Total Materials') }}</p>
                <p class="mt-1 text-2xl font-bold text-slate-900">{{ $kpiStats['total'] }}</p>
            </div>
            <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                <p class="text-xs font-semibold uppercase tracking-wider text-emerald-600">{{ __('Unlocked') }}</p>
                <p class="mt-1 text-2xl font-bold text-slate-900">{{ $kpiStats['unlocked'] }}</p>
            </div>
            <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                <p class="text-xs font-semibold uppercase tracking-wider text-rose-600">{{ __('Locked') }}</p>
                <p class="mt-1 text-2xl font-bold text-slate-900">{{ $kpiStats['locked'] }}</p>
            </div>
            <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                <p class="text-xs font-semibold uppercase tracking-wider text-amber-600">{{ __('Months Awaiting Slip') }}</p>
                <p class="mt-1 text-2xl font-bold text-slate-900">{{ $kpiStats['needs_slip_count'] }}</p>
            </div>
        </div>

        {{-- Filters --}}
        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm space-y-3">
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3">
                <div class="lg:col-span-2">
                    <label class="block text-xs font-semibold text-slate-600 mb-1">{{ __('Search') }}</label>
                    <input
                        type="text"
                        wire:model.live.debounce.300ms="search"
                        placeholder="{{ __('Title or description...') }}"
                        class="w-full rounded-xl border-slate-300 text-sm focus:border-brand-500 focus:ring-brand-500"
                    />
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">{{ __('Enrolled Class') }}</label>
                    <select wire:model.live="classFilter" class="w-full rounded-xl border-slate-300 text-sm focus:border-brand-500 focus:ring-brand-500">
                        <option value="all">{{ __('All Enrolled Classes') }}</option>
                        @foreach ($enrolledClasses as $schoolClass)
                            <option value="{{ $schoolClass->id }}">{{ $schoolClass->title }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">{{ __('Month') }}</label>
                    <input
                        type="month"
                        wire:model.live="monthFilter"
                        class="w-full rounded-xl border-slate-300 text-sm focus:border-brand-500 focus:ring-brand-500"
                    />
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">{{ __('Type') }}</label>
                    <select wire:model.live="kindFilter" class="w-full rounded-xl border-slate-300 text-sm focus:border-brand-500 focus:ring-brand-500">
                        <option value="all">{{ __('All Types') }}</option>
                        @foreach ($kinds as $kindCase)
                            <option value="{{ $kindCase->value }}">{{ $kindCase->shortLabel() }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">{{ __('Access') }}</label>
                    <select wire:model.live="accessFilter" class="w-full rounded-xl border-slate-300 text-sm focus:border-brand-500 focus:ring-brand-500">
                        <option value="all">{{ __('All Items') }}</option>
                        <option value="unlocked">{{ __('Unlocked Only') }}</option>
                        <option value="locked">{{ __('Locked Only') }}</option>
                    </select>
                </div>
            </div>

            <div class="flex justify-end">
                <button
                    type="button"
                    wire:click="resetFilters"
                    class="text-xs font-semibold text-slate-600 hover:text-brand-600 transition"
                >
                    {{ __('Reset Filters') }}
                </button>
            </div>
        </div>

        {{-- Grouped By Month & Session --}}
        @if ($enrolledClasses->isEmpty())
            <div class="rounded-2xl border border-slate-200 bg-white p-10 text-center space-y-2">
                <p class="text-base font-semibold text-slate-800">{{ __('No active class enrollments found') }}</p>
                <p class="text-sm text-slate-500">
                    {{ __('Materials appear here automatically once enrolled in a class.') }}
                </p>
            </div>
        @elseif ($monthGroups->isEmpty())
            <div class="rounded-2xl border border-slate-200 bg-white p-10 text-center space-y-2">
                <p class="text-base font-semibold text-slate-800">{{ __('No lecture materials match your filters') }}</p>
                <p class="text-sm text-slate-500">
                    {{ __('Check back later or clear active search filters to browse all published months.') }}
                </p>
            </div>
        @else
            <div class="space-y-8">
                @foreach ($monthGroups as $monthGroup)
                    <section wire:key="month-{{ $monthGroup['month_key'] }}" class="space-y-4">
                        {{-- Month Banner --}}
                        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 border-b border-slate-200 pb-2">
                            <div class="flex items-center gap-3">
                                <h2 class="text-lg font-bold text-slate-900">{{ $monthGroup['month_label'] }}</h2>
                                <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-700">
                                    {{ __(':unlocked / :total unlocked', ['unlocked' => $monthGroup['unlocked_count'], 'total' => $monthGroup['total_count']]) }}
                                </span>
                            </div>
                        </div>

                        {{-- Clear Month-Level Locked Prompts ("Upload your slip") --}}
                        @foreach ($monthGroup['locked_class_prompts'] as $prompt)
                            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 rounded-2xl border border-rose-200 bg-rose-50/90 px-4 py-3.5">
                                <div class="space-y-0.5">
                                    <p class="text-sm font-bold text-rose-900">
                                        {{ __('Locked materials in :class (:month)', ['class' => $prompt['class_title'], 'month' => $monthGroup['month_label']]) }}
                                    </p>
                                    <p class="text-xs text-rose-700">
                                        @if ($prompt['reason'] === 'payment_rejected' && $prompt['reject_reason'])
                                            {{ __('Previous slip rejected (:reason). Upload your slip to unlock full month access.', ['reason' => $prompt['reject_reason']]) }}
                                        @elseif ($prompt['net_amount'] !== null && $prompt['net_amount'] > 0)
                                            {{ __('Upload your slip (:amount due) to unlock paid-only materials for this month.', ['amount' => number_format($prompt['net_amount'], 2)]) }}
                                        @else
                                            {{ __('Upload your slip to unlock paid-only materials for this month.') }}
                                        @endif
                                    </p>
                                </div>
                                <a
                                    href="{{ $prompt['fee_url'] }}"
                                    class="inline-flex shrink-0 items-center justify-center gap-1.5 rounded-xl bg-rose-600 px-4 py-2 text-xs font-bold text-white shadow-sm hover:bg-rose-700 transition"
                                >
                                    <span>{{ __('Upload your slip') }}</span>
                                    <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6" />
                                    </svg>
                                </a>
                            </div>
                        @endforeach

                        {{-- Sessions inside this Month --}}
                        <div class="space-y-4">
                            @foreach ($monthGroup['sessions'] as $sessionGroup)
                                <div wire:key="session-{{ $monthGroup['month_key'] }}-{{ $sessionGroup['group_key'] }}" class="rounded-2xl border border-slate-200 bg-white shadow-sm overflow-hidden">
                                    <div class="bg-slate-50 border-b border-slate-200 px-5 py-3 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-1">
                                        <div>
                                            <h3 class="text-sm font-bold text-slate-900">{{ $sessionGroup['session_title'] }}</h3>
                                            <p class="text-xs text-slate-500">
                                                {{ $sessionGroup['class_title'] }} &middot; {{ $sessionGroup['session_meta'] }}
                                            </p>
                                        </div>
                                        <span class="text-xs font-medium text-slate-500">
                                            {{ trans_choice('{1} :count item|[2,*] :count items', $sessionGroup['items']->count(), ['count' => $sessionGroup['items']->count()]) }}
                                        </span>
                                    </div>

                                    <div class="divide-y divide-slate-100">
                                        @foreach ($sessionGroup['items'] as $entry)
                                            @php($material = $entry['material'])
                                            @php($eval = $entry['eval'])
                                            <div wire:key="item-{{ $material->id }}" class="px-5 py-4 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4 {{ $eval['allowed'] ? 'bg-white' : 'bg-slate-50/70' }}">
                                                <div class="flex items-start gap-3 min-w-0">
                                                    @if ($eval['allowed'])
                                                        <span class="mt-0.5 inline-flex shrink-0 items-center rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $material->kind->badgeClass() }}">
                                                            {{ $material->kind->shortLabel() }}
                                                        </span>
                                                    @else
                                                        <span class="mt-0.5 inline-flex shrink-0 items-center gap-1 rounded-full bg-rose-100 px-2.5 py-0.5 text-xs font-semibold text-rose-700">
                                                            <svg class="h-3 w-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                                                            </svg>
                                                            {{ __('Locked') }}
                                                        </span>
                                                    @endif

                                                    <div class="min-w-0 space-y-1">
                                                        <div class="flex flex-wrap items-center gap-2">
                                                            <p class="text-sm font-semibold {{ $eval['allowed'] ? 'text-slate-900' : 'text-slate-700' }}">
                                                                {{ $material->title }}
                                                            </p>

                                                            @if ($eval['allowed'])
                                                                @if ($eval['reason'] === 'paid')
                                                                    <span class="rounded-full bg-emerald-100 px-2 py-0.5 text-[11px] font-semibold text-emerald-700">{{ __('Paid') }}</span>
                                                                @elseif ($eval['reason'] === 'free_card')
                                                                    <span class="rounded-full bg-purple-100 px-2 py-0.5 text-[11px] font-semibold text-purple-700">{{ __('Free Card') }}</span>
                                                                @elseif ($eval['reason'] === 'exempt')
                                                                    <span class="rounded-full bg-purple-100 px-2 py-0.5 text-[11px] font-semibold text-purple-700">{{ __('Fee Exempt') }}</span>
                                                                @elseif ($eval['reason'] === 'preview')
                                                                    <span class="rounded-full bg-teal-100 px-2 py-0.5 text-[11px] font-semibold text-teal-700">{{ __('Free Preview') }}</span>
                                                                @elseif ($eval['reason'] === 'within_grace')
                                                                    <span class="rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-semibold text-amber-800">
                                                                        {{ __('Grace Access (until :date)', ['date' => $eval['grace_ends_on']?->format('M j') ?? '']) }}
                                                                    </span>
                                                                @endif
                                                            @else
                                                                @if ($eval['reason'] === 'payment_pending')
                                                                    <span class="rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-semibold text-amber-800">{{ __('Slip Pending Verification') }}</span>
                                                                @elseif ($eval['reason'] === 'payment_rejected')
                                                                    <span class="rounded-full bg-rose-100 px-2 py-0.5 text-[11px] font-semibold text-rose-700">{{ __('Slip Rejected') }}</span>
                                                                @endif
                                                            @endif

                                                            @if ($material->is_printable)
                                                                <span class="rounded-full bg-indigo-50 px-2 py-0.5 text-[11px] font-medium text-indigo-700">{{ __('Printable at Counter') }}</span>
                                                            @endif
                                                        </div>

                                                        @if ($material->description)
                                                            <p class="text-xs text-slate-600">{{ $material->description }}</p>
                                                        @endif

                                                        @if (! $eval['allowed'])
                                                            <p class="text-xs text-rose-600 font-medium">
                                                                @if ($eval['reason'] === 'payment_pending')
                                                                    {{ __('Your payment slip is awaiting verification by a cashier.') }}
                                                                @elseif ($eval['reason'] === 'payment_rejected')
                                                                    {{ __('Your previous slip was rejected: :reason', ['reason' => $eval['reject_reason'] ?? __('Please re-submit a valid slip')]) }}
                                                                @else
                                                                    {{ __('Upload your slip for :month to open this :kind item.', ['month' => $monthGroup['month_label'], 'kind' => strtolower($material->kind->shortLabel())]) }}
                                                                @endif
                                                            </p>
                                                        @endif
                                                    </div>
                                                </div>

                                                {{-- Actions Area --}}
                                                <div class="shrink-0 flex flex-wrap items-center gap-2">
                                                    @if ($eval['allowed'])
                                                        @if ($material->isFile() && $material->file)
                                                            @if ($material->file->isVideo() || $material->file->isAudio())
                                                                <button
                                                                    type="button"
                                                                    wire:click="openMediaPlayer({{ $material->id }})"
                                                                    class="inline-flex items-center gap-1.5 rounded-xl border border-indigo-200 bg-indigo-50 px-3.5 py-2 text-xs font-semibold text-indigo-700 hover:bg-indigo-100 transition"
                                                                >
                                                                    <span>{{ $material->file->isVideo() ? __('Watch Video') : __('Play Audio') }}</span>
                                                                </button>
                                                            @else
                                                                <a
                                                                    href="{{ $material->getStreamUrl(60, $activeStudent->id) }}"
                                                                    target="_blank"
                                                                    rel="noopener noreferrer"
                                                                    class="inline-flex items-center gap-1.5 rounded-xl border border-brand-200 bg-brand-50 px-3.5 py-2 text-xs font-semibold text-brand-700 hover:bg-brand-100 transition"
                                                                >
                                                                    <span>{{ __('View / Stream') }}</span>
                                                                </a>
                                                            @endif

                                                            @if ($eval['can_download'])
                                                                <a
                                                                    href="{{ $material->getDownloadUrl(60, $activeStudent->id) }}"
                                                                    target="_blank"
                                                                    rel="noopener noreferrer"
                                                                    class="inline-flex items-center gap-1.5 rounded-xl bg-brand-600 px-3.5 py-2 text-xs font-semibold text-white hover:bg-brand-700 transition"
                                                                >
                                                                    <span>{{ __('Download File') }}</span>
                                                                </a>
                                                            @endif
                                                        @elseif ($material->isLink() && $material->url)
                                                            <a
                                                                href="{{ $material->url }}"
                                                                target="_blank"
                                                                rel="noopener noreferrer"
                                                                class="inline-flex items-center gap-1.5 rounded-xl bg-sky-600 px-3.5 py-2 text-xs font-semibold text-white hover:bg-sky-700 transition"
                                                            >
                                                                <span>{{ __('Open Link') }}</span>
                                                            </a>
                                                        @elseif ($material->isNote())
                                                            <button
                                                                type="button"
                                                                wire:click="openMaterialNote({{ $material->id }})"
                                                                class="inline-flex items-center gap-1.5 rounded-xl bg-amber-600 px-3.5 py-2 text-xs font-semibold text-white hover:bg-amber-700 transition"
                                                            >
                                                                <span>{{ __('Read Notes') }}</span>
                                                            </button>
                                                        @elseif ($material->isPaper() && $material->quiz)
                                                            @if ($material->quiz->isPublished())
                                                                <a
                                                                    href="{{ $material->getPaperUrl() }}"
                                                                    class="inline-flex items-center gap-1.5 rounded-xl bg-purple-600 px-3.5 py-2 text-xs font-semibold text-white shadow-sm hover:bg-purple-700 transition"
                                                                >
                                                                    <span>{{ __('Open Online Paper') }}</span>
                                                                    @if ($material->quiz->time_limit_minutes)
                                                                        <span class="opacity-85">({{ __(':min min', ['min' => $material->quiz->time_limit_minutes]) }})</span>
                                                                    @endif
                                                                </a>
                                                            @else
                                                                <span class="inline-flex items-center rounded-xl border border-slate-200 bg-slate-100 px-3.5 py-2 text-xs font-semibold text-slate-600">
                                                                    {{ __('Paper Scheduled Soon') }}
                                                                </span>
                                                            @endif
                                                        @endif
                                                    @else
                                                        @if ($eval['needs_slip_upload'])
                                                            <a
                                                                href="{{ $entry['fee_url'] }}"
                                                                class="inline-flex items-center gap-1.5 rounded-xl bg-rose-600 px-3.5 py-2 text-xs font-semibold text-white shadow-sm hover:bg-rose-700 transition"
                                                            >
                                                                <span>{{ __('Upload your slip') }}</span>
                                                            </a>
                                                        @else
                                                            <a
                                                                href="{{ $entry['fee_url'] }}"
                                                                class="inline-flex items-center gap-1.5 rounded-xl border border-amber-300 bg-amber-50 px-3.5 py-2 text-xs font-semibold text-amber-800 hover:bg-amber-100 transition"
                                                            >
                                                                <span>{{ __('View Verification Status') }}</span>
                                                            </a>
                                                        @endif
                                                    @endif
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </section>
                @endforeach
            </div>
        @endif
    @endif

    {{-- Lecture Note Reader Modal --}}
    @if ($showNoteModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
            <div class="w-full max-w-2xl rounded-2xl bg-white shadow-xl border border-slate-200 overflow-hidden">
                <div class="flex items-center justify-between border-b border-slate-200 px-6 py-4">
                    <div>
                        <h3 class="text-lg font-bold text-slate-900">{{ $readingTitle }}</h3>
                        <p class="text-xs text-slate-500">{{ $readingClassTitle }} &middot; {{ $readingMonthLabel }}</p>
                    </div>
                    <button
                        type="button"
                        wire:click="closeNoteModal"
                        class="rounded-lg p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-600"
                    >
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <div class="p-6 max-h-[70vh] overflow-y-auto">
                    <div class="whitespace-pre-wrap text-sm text-slate-800 leading-relaxed">{{ $readingContent }}</div>
                </div>

                <div class="border-t border-slate-200 px-6 py-3 flex justify-end">
                    <button
                        type="button"
                        wire:click="closeNoteModal"
                        class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50"
                    >
                        {{ __('Close') }}
                    </button>
                </div>
            </div>
        </div>
    @endif

    {{-- Video / Audio Streaming Player Modal (§10 Range Streaming) --}}
    @if ($showPlayerModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/75 p-4">
            <div class="w-full max-w-3xl rounded-2xl bg-slate-950 text-white shadow-2xl border border-slate-800 overflow-hidden">
                <div class="flex items-center justify-between border-b border-slate-800 px-6 py-4">
                    <div>
                        <h3 class="text-lg font-bold text-white">{{ $playingTitle }}</h3>
                        <p class="text-xs text-slate-400">{{ $playingClassTitle }} &middot; {{ $playingMonthLabel }}</p>
                    </div>
                    <button
                        type="button"
                        wire:click="closeMediaPlayer"
                        class="rounded-lg p-1 text-slate-400 hover:bg-slate-800 hover:text-white"
                    >
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <div class="p-4 sm:p-6 bg-black flex items-center justify-center">
                    @if ($playingIsVideo)
                        <video
                            controls
                            preload="metadata"
                            @if (! $playingCanDownload) controlsList="nodownload" oncontextmenu="return false;" @endif
                            class="w-full max-h-[65vh] rounded-xl bg-black"
                        >
                            <source src="{{ $playingStreamUrl }}" type="{{ $playingMime }}" />
                            {{ __('Your browser does not support embedded video streaming.') }}
                        </video>
                    @else
                        <audio
                            controls
                            preload="metadata"
                            @if (! $playingCanDownload) controlsList="nodownload" @endif
                            class="w-full"
                        >
                            <source src="{{ $playingStreamUrl }}" type="{{ $playingMime }}" />
                        </audio>
                    @endif
                </div>

                <div class="border-t border-slate-800 px-6 py-3 flex items-center justify-between text-xs text-slate-400">
                    <span>
                        {{ $playingCanDownload ? __('Download & streaming enabled') : __('Stream-only protected media (direct downloads disabled)') }}
                    </span>
                    <button
                        type="button"
                        wire:click="closeMediaPlayer"
                        class="rounded-xl bg-slate-800 px-4 py-2 text-xs font-semibold text-white hover:bg-slate-700"
                    >
                        {{ __('Close') }}
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
