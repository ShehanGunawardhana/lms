<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">
    <!-- Breadcrumb & Status Bar -->
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div class="flex items-center gap-2 text-xs font-semibold text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-slate-700 dark:hover:text-slate-200 transition-colors">{{ __('Dashboard') }}</a>
            <span>&rsaquo;</span>
            @if (auth()->user()->hasAnyRole([\App\Enums\RoleName::SuperAdmin->value, \App\Enums\RoleName::Admin->value]))
                <a href="{{ route('admin.students') }}" class="hover:text-slate-700 dark:hover:text-slate-200 transition-colors">{{ __('Students') }}</a>
                <span>&rsaquo;</span>
            @endif
            <span class="text-slate-900 dark:text-white font-bold">{{ $student->full_name }}</span>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @if ($canPrintCard)
                <a
                    href="{{ route('students.id-card', $student) }}"
                    target="_blank"
                    class="px-3 py-1.5 rounded-xl text-xs font-semibold text-brand-700 bg-brand-50 hover:bg-brand-100 dark:text-brand-300 dark:bg-brand-950/80 border border-brand-200 dark:border-brand-800 transition-colors inline-flex items-center gap-1.5"
                >
                    <svg class="w-3.5 h-3.5" aria-hidden="true" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3" />
                    </svg>
                    <span>{{ __('ID Card PDF') }}</span>
                </a>
                <a
                    href="{{ route('students.id-card', ['student' => $student, 'format' => 'sheet', 'stream' => 1]) }}"
                    target="_blank"
                    class="px-3 py-1.5 rounded-xl text-xs font-semibold text-slate-700 bg-white hover:bg-slate-50 dark:text-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 border border-slate-200 dark:border-slate-700 transition-colors inline-flex items-center gap-1.5"
                >
                    <svg class="w-3.5 h-3.5" aria-hidden="true" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6.72 13.829c-.24-1.076-.641-2.115-1.18-3.088a9.96 9.96 0 0 1 12.92 0 10.02 10.02 0 0 1-1.18 3.088m-6.42 2.671H9a3 3 0 0 1-3-3v-1.5m6.42 4.5h2.16m-2.16 0V18m0 0a3 3 0 0 0 3-3v-1.5m-6 4.5a3 3 0 0 1-3-3m9 3a3 3 0 0 0 3-3m-6-13.5v2.25m-3.75 3.75-1.591-1.591m12.682 0-1.591 1.591" />
                    </svg>
                    <span>{{ __('Print Badge (A4)') }}</span>
                </a>
            @endif

            @if (auth()->user()?->hasAnyRole(['super_admin', 'admin', 'parent', 'student']))
                <a
                    href="{{ route('privacy.export.student', $student) }}"
                    class="px-3 py-1.5 rounded-xl text-xs font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 border border-slate-200 transition-colors inline-flex items-center gap-1.5"
                >
                    <span>{{ __('Export Data ZIP (§14)') }}</span>
                </a>
            @endif

            @if ($canChangeStatus && ! empty($student->resolvedStatus()->allowedTransitions()))
                <button
                    type="button"
                    wire:click="openStatusModal"
                    class="px-3 py-1.5 rounded-xl text-xs font-semibold text-indigo-700 bg-indigo-50 hover:bg-indigo-100 dark:text-indigo-300 dark:bg-indigo-950/80 border border-indigo-200 dark:border-indigo-800 transition-colors inline-flex items-center gap-1.5"
                >
                    <span>{{ __('Change Status') }}</span>
                </button>
            @endif

            @if ($canEdit)
                <button
                    type="button"
                    wire:click="openEditModal"
                    class="px-3.5 py-1.5 rounded-xl text-xs font-bold text-white bg-slate-900 hover:bg-slate-800 dark:bg-slate-100 dark:text-slate-900 dark:hover:bg-white transition-colors inline-flex items-center gap-1.5 shadow-xs"
                >
                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L6.832 19.82a4.5 4.5 0 0 1-1.897 1.13l-2.685.8.8-2.685a4.5 4.5 0 0 1 1.13-1.897L16.863 4.487Zm0 0L19.5 7.125" />
                    </svg>
                    <span>{{ __('Edit Profile') }}</span>
                </button>
            @endif
        </div>
    </div>

    <!-- Flash Notifications -->
    @if (session()->has('success'))
        <div class="p-4 rounded-2xl bg-emerald-50 text-emerald-800 border border-emerald-200 dark:bg-emerald-950/60 dark:text-emerald-200 dark:border-emerald-900 text-xs font-semibold flex items-center justify-between">
            <div class="flex items-center gap-2">
                <svg class="w-4 h-4 text-emerald-600 dark:text-emerald-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                </svg>
                <span>{{ session('success') }}</span>
            </div>
            <button type="button" wire:click="$refresh" class="text-emerald-600 hover:text-emerald-800 text-xs font-bold">&times;</button>
        </div>
    @endif

    <!-- Suspension / Withdrawal Banner (§5.3) -->
    @if ($student->isSuspended() || $student->hasLeft())
        <div class="p-4 rounded-2xl border {{ $student->hasLeft() ? 'bg-rose-50 text-rose-900 border-rose-200 dark:bg-rose-950/60 dark:text-rose-200 dark:border-rose-900' : 'bg-amber-50 text-amber-900 border-amber-200 dark:bg-amber-950/60 dark:text-amber-200 dark:border-amber-900' }} text-xs flex flex-wrap items-center justify-between gap-3">
            <div class="space-y-0.5">
                <p class="font-bold">
                    {{ $student->hasLeft() ? __('Student Enrollment Closed (Left Institution)') : __('Student Account Temporarily Suspended') }}
                </p>
                @if ($student->status_reason)
                    <p>{{ __('Reason:') }} {{ $student->status_reason }}</p>
                @endif
            </div>
            @if ($student->status_changed_at)
                <span class="font-mono text-[11px] opacity-80">
                    {{ $student->status_changed_at->format('M d, Y H:i') }}
                    @if ($student->statusChangedBy)
                        &bull; {{ $student->statusChangedBy->name }}
                    @endif
                </span>
            @endif
        </div>
    @endif

    <!-- Profile Hero Card (§7.2) -->
    <div class="bg-white dark:bg-slate-900 rounded-3xl border border-slate-200 dark:border-slate-800 p-6 shadow-xs">
        <div class="flex flex-col md:flex-row items-start md:items-center justify-between gap-6">
            <div class="flex items-center gap-5">
                <!-- Avatar / Photo -->
                <div class="relative group">
                    @if ($student->photo)
                        <img
                            src="{{ Storage::url($student->photo->path) }}"
                            alt="{{ $student->full_name }}"
                            class="w-20 h-20 md:w-24 md:h-24 rounded-2xl object-cover border-2 border-slate-200 dark:border-slate-700 shadow-xs"
                        />
                    @else
                        <div class="w-20 h-20 md:w-24 md:h-24 rounded-2xl bg-gradient-to-br from-slate-100 to-slate-200 dark:from-slate-800 dark:to-slate-700 text-slate-700 dark:text-slate-200 font-extrabold flex items-center justify-center text-2xl border-2 border-slate-200 dark:border-slate-700 shadow-xs">
                            {{ strtoupper(substr($student->first_name, 0, 1) . substr($student->last_name, 0, 1)) }}
                        </div>
                    @endif

                    @if ($canChangeStatus && ! empty($student->resolvedStatus()->allowedTransitions()))
                <button
                    type="button"
                    wire:click="openStatusModal"
                    class="px-3 py-1.5 rounded-xl text-xs font-semibold text-indigo-700 bg-indigo-50 hover:bg-indigo-100 dark:text-indigo-300 dark:bg-indigo-950/80 border border-indigo-200 dark:border-indigo-800 transition-colors inline-flex items-center gap-1.5"
                >
                    <span>{{ __('Change Status') }}</span>
                </button>
            @endif

            @if ($canEdit)
                        <button
                            type="button"
                            wire:click="openPhotoModal"
                            class="absolute -bottom-1 -right-1 p-1.5 bg-brand-600 hover:bg-brand-700 text-white rounded-xl shadow-md transition-transform hover:scale-105"
                            title="{{ __('Update Photo') }}"
                        >
                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6.827 6.175A2.31 2.31 0 0 1 5.186 7.23c-.38.054-.757.112-1.134.175C2.999 7.58 2.25 8.507 2.25 9.574V18a2.25 2.25 0 0 0 2.25 2.25h15A2.25 2.25 0 0 0 21.75 18V9.574c0-1.067-.75-1.994-1.802-2.169a47.865 47.865 0 0 0-1.134-.175 2.31 2.31 0 0 1-1.64-1.055l-.822-1.316a2.192 2.192 0 0 0-1.736-1.039 48.774 48.774 0 0 0-5.232 0 2.192 2.192 0 0 0-1.736 1.039l-.821 1.316Z" />
                                <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 12.75a4.5 4.5 0 1 1-9 0 4.5 4.5 0 0 1 9 0ZM18.75 10.5h.008v.008h-.008V10.5Z" />
                            </svg>
                        </button>
                    @endif
                </div>

                <!-- Names & Badges -->
                <div>
                    <div class="flex items-center gap-2.5 flex-wrap">
                        <h1 class="text-xl md:text-2xl font-black text-slate-900 dark:text-white tracking-tight">
                            {{ $student->full_name }}
                        </h1>
                        <span class="font-mono text-xs font-bold px-2.5 py-0.5 rounded-lg bg-brand-50 text-brand-700 dark:bg-brand-950 dark:text-brand-300 border border-brand-200 dark:border-brand-800">
                            {{ $student->student_code }}
                        </span>
                        <span class="text-[11px] font-bold px-2.5 py-0.5 rounded-full border {{ $student->resolvedStatus()->badgeClasses() }}">
                            {{ $student->resolvedStatus()->label() }}
                        </span>
                    </div>

                    <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-slate-500 dark:text-slate-400 mt-2">
                        <span>{{ $student->dob->format('M d, Y') }} ({{ $student->age_years }} {{ __('years') }})</span>
                        <span>&bull;</span>
                        <span>{{ ucfirst($student->gender ?: 'N/A') }}</span>
                        @if ($student->blood_group)
                            <span>&bull;</span>
                            <span class="font-bold text-rose-600 dark:text-rose-400">{{ __('Blood:') }} {{ $student->blood_group }}</span>
                        @endif
                        @if ($student->classes->isNotEmpty())
                            <span>&bull;</span>
                            <span class="font-semibold text-brand-600 dark:text-brand-400">{{ $student->classes->first()?->title }}</span>
                        @endif
                        <span>&bull;</span>
                        <span>{{ $student->institution?->name }}</span>
                    </div>
                </div>
            </div>

            <!-- Header Quick Metrics -->
            <div class="grid grid-cols-3 gap-3 w-full md:w-auto text-center border-t md:border-t-0 md:border-l border-slate-100 dark:border-slate-800 pt-4 md:pt-0 md:pl-6">
                <div class="px-3">
                    <div class="text-lg font-black text-slate-900 dark:text-white">{{ $enrolledClassesCount }}</div>
                    <div class="text-[10px] uppercase font-bold text-slate-400">{{ __('Classes') }}</div>
                </div>
                <div class="px-3 border-x border-slate-100 dark:border-slate-800">
                    <div class="text-lg font-black text-slate-900 dark:text-white">{{ $assignmentSubmissionsCount }}</div>
                    <div class="text-[10px] uppercase font-bold text-slate-400">{{ __('Submissions') }}</div>
                </div>
                <div class="px-3">
                    <div class="text-lg font-black {{ $averageQuizScore !== null && $averageQuizScore >= 50 ? 'text-emerald-600' : 'text-slate-900 dark:text-white' }}">
                        {{ $averageQuizScore !== null ? $averageQuizScore . '%' : 'N/A' }}
                    </div>
                    <div class="text-[10px] uppercase font-bold text-slate-400">{{ __('Avg Quiz') }}</div>
                </div>
            </div>
        </div>

        <!-- Navigation Tabs Bar (§7.2) -->
        <div class="flex items-center gap-1 overflow-x-auto border-t border-slate-100 dark:border-slate-800 mt-6 pt-3 text-xs font-bold text-slate-500 scrollbar-none">
            <button
                type="button"
                wire:click="setTab('overview')"
                class="px-4 py-2 rounded-xl transition-all shrink-0 {{ $tab === 'overview' ? 'bg-slate-900 text-white dark:bg-white dark:text-slate-900 shadow-xs' : 'hover:bg-slate-100 dark:hover:bg-slate-800 text-slate-600 dark:text-slate-300' }}"
            >
                {{ __('Overview & Personal') }}
            </button>
            <button
                type="button"
                wire:click="setTab('id-card')"
                class="px-4 py-2 rounded-xl transition-all shrink-0 {{ $tab === 'id-card' ? 'bg-slate-900 text-white dark:bg-white dark:text-slate-900 shadow-xs' : 'hover:bg-slate-100 dark:hover:bg-slate-800 text-slate-600 dark:text-slate-300' }}"
            >
                {{ __('ID Card & QR (§7.3)') }}
            </button>
            <button
                type="button"
                wire:click="setTab('classes')"
                class="px-4 py-2 rounded-xl transition-all shrink-0 {{ $tab === 'classes' ? 'bg-slate-900 text-white dark:bg-white dark:text-slate-900 shadow-xs' : 'hover:bg-slate-100 dark:hover:bg-slate-800 text-slate-600 dark:text-slate-300' }}"
            >
                {{ __('Enrolled Classes') }} ({{ $enrolledClassesCount }})
            </button>
            <button
                type="button"
                wire:click="setTab('academics')"
                class="px-4 py-2 rounded-xl transition-all shrink-0 {{ $tab === 'academics' ? 'bg-slate-900 text-white dark:bg-white dark:text-slate-900 shadow-xs' : 'hover:bg-slate-100 dark:hover:bg-slate-800 text-slate-600 dark:text-slate-300' }}"
            >
                {{ __('Academics & Marks') }}
            </button>
            <button
                type="button"
                wire:click="setTab('guardians')"
                class="px-4 py-2 rounded-xl transition-all shrink-0 {{ $tab === 'guardians' ? 'bg-slate-900 text-white dark:bg-white dark:text-slate-900 shadow-xs' : 'hover:bg-slate-100 dark:hover:bg-slate-800 text-slate-600 dark:text-slate-300' }}"
            >
                {{ __('Guardians & Contacts') }}
            </button>
            <button
                type="button"
                wire:click="setTab('history')"
                class="px-4 py-2 rounded-xl transition-all shrink-0 {{ $tab === 'history' ? 'bg-slate-900 text-white dark:bg-white dark:text-slate-900 shadow-xs' : 'hover:bg-slate-100 dark:hover:bg-slate-800 text-slate-600 dark:text-slate-300' }}"
            >
                {{ __('Records & Ledger') }}
            </button>
        </div>
    </div>

    <!-- TAB 1: OVERVIEW & PERSONAL DETAILS -->
    @if ($tab === 'overview')
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <!-- Personal Information Box -->
            <div class="bg-white dark:bg-slate-900 rounded-3xl border border-slate-200 dark:border-slate-800 p-6 shadow-xs">
                <div class="flex items-center justify-between pb-3 border-b border-slate-100 dark:border-slate-800 mb-4">
                    <h3 class="text-sm font-bold uppercase tracking-wider text-slate-400">{{ __('Personal Demographics') }}</h3>
                    @if ($canChangeStatus && ! empty($student->resolvedStatus()->allowedTransitions()))
                <button
                    type="button"
                    wire:click="openStatusModal"
                    class="px-3 py-1.5 rounded-xl text-xs font-semibold text-indigo-700 bg-indigo-50 hover:bg-indigo-100 dark:text-indigo-300 dark:bg-indigo-950/80 border border-indigo-200 dark:border-indigo-800 transition-colors inline-flex items-center gap-1.5"
                >
                    <span>{{ __('Change Status') }}</span>
                </button>
            @endif

            @if ($canEdit)
                        <button type="button" wire:click="openEditModal" class="text-xs font-bold text-brand-600 hover:text-brand-700 dark:text-brand-400">
                            {{ __('Edit') }}
                        </button>
                    @endif
                </div>

                <dl class="space-y-3.5 text-xs">
                    <div class="flex justify-between">
                        <dt class="text-slate-400 font-medium">{{ __('Legal Name') }}</dt>
                        <dd class="font-bold text-slate-900 dark:text-white">{{ $student->full_name }}</dd>
                    </div>
                    <div class="flex justify-between">
                        <dt class="text-slate-400 font-medium">{{ __('Date of Birth') }}</dt>
                        <dd class="font-bold text-slate-900 dark:text-white">{{ $student->dob->format('F d, Y') }}</dd>
                    </div>
                    <div class="flex justify-between">
                        <dt class="text-slate-400 font-medium">{{ __('Gender') }}</dt>
                        <dd class="font-bold text-slate-900 dark:text-white">{{ ucfirst($student->gender ?: 'N/A') }}</dd>
                    </div>
                    <div class="flex justify-between">
                        <dt class="text-slate-400 font-medium">{{ __('Blood Group') }}</dt>
                        <dd class="font-bold text-slate-900 dark:text-white">{{ $student->blood_group ?: __('Not Specified') }}</dd>
                    </div>
                    <div class="flex justify-between">
                        <dt class="text-slate-400 font-medium">{{ __('Registration Date') }}</dt>
                        <dd class="font-bold text-slate-900 dark:text-white">{{ $student->registered_at?->format('M d, Y') ?? $student->created_at->format('M d, Y') }}</dd>
                    </div>
                    @if ($student->registeredBy)
                        <div class="flex justify-between">
                            <dt class="text-slate-400 font-medium">{{ __('Registered By') }}</dt>
                            <dd class="font-bold text-slate-900 dark:text-white">{{ $student->registeredBy->name }}</dd>
                        </div>
                    @endif
                </dl>
            </div>

            <!-- Health & Medical Notes Box (§6.5, §7.2) -->
            <div class="bg-white dark:bg-slate-900 rounded-3xl border border-slate-200 dark:border-slate-800 p-6 shadow-xs">
                <div class="flex items-center justify-between pb-3 border-b border-slate-100 dark:border-slate-800 mb-4">
                    <div class="flex items-center gap-2">
                        <h3 class="text-sm font-bold uppercase tracking-wider text-slate-400">{{ __('Health & Safety Profile') }}</h3>
                        <span class="text-[10px] font-bold px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300">
                            {{ __('Encrypted') }}
                        </span>
                    </div>
                    @if ($canChangeStatus && ! empty($student->resolvedStatus()->allowedTransitions()))
                <button
                    type="button"
                    wire:click="openStatusModal"
                    class="px-3 py-1.5 rounded-xl text-xs font-semibold text-indigo-700 bg-indigo-50 hover:bg-indigo-100 dark:text-indigo-300 dark:bg-indigo-950/80 border border-indigo-200 dark:border-indigo-800 transition-colors inline-flex items-center gap-1.5"
                >
                    <span>{{ __('Change Status') }}</span>
                </button>
            @endif

            @if ($canEdit)
                        <button type="button" wire:click="openEditModal" class="text-xs font-bold text-brand-600 hover:text-brand-700 dark:text-brand-400">
                            {{ __('Update') }}
                        </button>
                    @endif
                </div>

                @if ($canViewMedical)
                    <div class="space-y-4 text-xs">
                        <div>
                            <span class="text-slate-400 block font-semibold mb-1">{{ __('Known Allergies & Dietary Restrictions:') }}</span>
                            <div class="p-3 rounded-2xl bg-slate-50 dark:bg-slate-800/60 text-slate-800 dark:text-slate-200">
                                {{ $student->allergies ?: __('No known allergies or dietary restrictions recorded.') }}
                            </div>
                        </div>

                        <div>
                            <span class="text-slate-400 block font-semibold mb-1">{{ __('Medical / Accessibility Notes:') }}</span>
                            <div class="p-3 rounded-2xl bg-slate-50 dark:bg-slate-800/60 text-slate-800 dark:text-slate-200">
                                {{ $student->medical_notes ?: __('No medical conditions or special care notes on file.') }}
                            </div>
                        </div>

                        <div>
                            <span class="text-slate-400 block font-semibold mb-1">{{ __('Emergency Protocols & Instructions:') }}</span>
                            <div class="p-3 rounded-2xl bg-rose-50/60 dark:bg-rose-950/40 text-rose-900 dark:text-rose-200 border border-rose-100 dark:border-rose-900/50">
                                {{ $student->emergency_notes ?: __('Standard emergency procedure applies.') }}
                            </div>
                        </div>
                    </div>
                @else
                    <div class="p-6 text-center text-slate-400 italic text-xs">
                        {{ __('Medical details are encrypted and restricted to authorized personnel only (§6.5).') }}
                    </div>
                @endif
            </div>
        </div>
    @endif

    <!-- TAB 2: ID CARD & QR CODE (§7.3) -->
    @if ($tab === 'id-card')
        <div class="space-y-6">
            <!-- Active Card Overview -->
            <div class="bg-white dark:bg-slate-900 rounded-3xl border border-slate-200 dark:border-slate-800 p-6 shadow-xs">
                <div class="flex flex-col md:flex-row items-start md:items-center justify-between gap-6">
                    <div class="flex items-start gap-4">
                        @if ($student->activeToken && $student->activeToken->qr_svg)
                            <div class="w-28 h-28 bg-white p-2 rounded-2xl border-2 border-slate-200 shadow-sm shrink-0 flex items-center justify-center">
                                {!! $student->activeToken->qr_svg !!}
                            </div>
                        @else
                            <div class="w-28 h-28 bg-slate-100 dark:bg-slate-800 rounded-2xl border border-dashed border-slate-300 dark:border-slate-700 shrink-0 flex items-center justify-center text-xs text-slate-400 font-bold text-center p-2">
                                {{ __('No Active QR Pass') }}
                            </div>
                        @endif

                        <div>
                            <div class="flex items-center gap-2 mb-1">
                                <h3 class="text-base font-bold text-slate-900 dark:text-white">{{ __('Active Student Attendance Pass') }}</h3>
                                @if ($student->activeToken)
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300">
                                        {{ __('Active v:v', ['v' => $student->activeToken->version]) }}
                                    </span>
                                @else
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-100 text-rose-800 dark:bg-rose-950 dark:text-rose-300">
                                        {{ __('Deactivated') }}
                                    </span>
                                @endif
                            </div>

                            <p class="text-xs text-slate-400 leading-relaxed max-w-xl">
                                {{ __('This QR code contains an opaque, unguessable security token (SHA-256 hashed). No personal data is stored in the QR payload. Used for contactless attendance scans and campus entry kiosks.') }}
                            </p>

                            @if ($student->activeToken)
                                <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-slate-500 mt-2">
                                    <span><strong>{{ __('Issued:') }}</strong> {{ $student->activeToken->issued_at->format('M d, Y H:i') }}</span>
                                    <span>&bull;</span>
                                    <span><strong>{{ __('Last Scanned:') }}</strong> {{ $student->activeToken->last_scanned_at ? $student->activeToken->last_scanned_at->format('M d, Y H:i') : __('Never') }}</span>
                                </div>
                            @endif

                            <!-- Card Action Buttons -->
                            <div class="flex flex-wrap items-center gap-2 mt-4">
                                @if ($canPrintCard)
                                    <a
                                        href="{{ route('students.id-card', $student) }}"
                                        target="_blank"
                                        class="px-3 py-1.5 rounded-xl text-xs font-semibold text-brand-700 bg-brand-50 hover:bg-brand-100 dark:text-brand-300 dark:bg-brand-950/80 border border-brand-200 dark:border-brand-800 transition-colors inline-flex items-center gap-1.5"
                                    >
                                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3" />
                                        </svg>
                                        <span>{{ __('Download ID Card (PDF)') }}</span>
                                    </a>
                                    <a
                                        href="{{ route('students.id-card', ['student' => $student, 'format' => 'sheet', 'stream' => 1]) }}"
                                        target="_blank"
                                        class="px-3 py-1.5 rounded-xl text-xs font-semibold text-slate-700 bg-white hover:bg-slate-50 dark:text-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 border border-slate-200 dark:border-slate-700 transition-colors inline-flex items-center gap-1.5"
                                    >
                                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M6.72 13.829c-.24-1.076-.641-2.115-1.18-3.088a9.96 9.96 0 0 1 12.92 0 10.02 10.02 0 0 1-1.18 3.088m-6.42 2.671H9a3 3 0 0 1-3-3v-1.5m6.42 4.5h2.16m-2.16 0V18m0 0a3 3 0 0 0 3-3v-1.5m-6 4.5a3 3 0 0 1-3-3m9 3a3 3 0 0 0 3-3m-6-13.5v2.25m-3.75 3.75-1.591-1.591m12.682 0-1.591 1.591" />
                                        </svg>
                                        <span>{{ __('Print Badge Sheet (A4)') }}</span>
                                    </a>
                                @endif

                                @if ($canManageCard)
                                    <button
                                        type="button"
                                        wire:click="openReissueModal('reissue')"
                                        class="px-3 py-1.5 rounded-xl text-xs font-semibold text-amber-700 bg-amber-50 hover:bg-amber-100 dark:text-amber-300 dark:bg-amber-950/80 border border-amber-200 dark:border-amber-800 transition-colors inline-flex items-center gap-1.5"
                                    >
                                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0 3.181 3.183a8.25 8.25 0 0 0 13.803-3.7M4.031 9.865a8.25 8.25 0 0 1 13.803-3.7l3.181 3.182m0-4.991v4.99" />
                                        </svg>
                                        <span>{{ __('Report Lost & Reissue Card (§7.3)') }}</span>
                                    </button>
                                    @if ($student->activeToken)
                                        <button
                                            type="button"
                                            wire:click="openReissueModal('revoke')"
                                            class="px-3 py-1.5 rounded-xl text-xs font-semibold text-rose-600 bg-rose-50 hover:bg-rose-100 dark:text-rose-300 dark:bg-rose-950/80 border border-rose-200 dark:border-rose-800 transition-colors inline-flex items-center gap-1.5"
                                        >
                                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M18.364 18.364A9 9 0 0 0 5.636 5.636m12.728 12.728A9 9 0 0 1 5.636 5.636m12.728 12.728L5.636 5.636" />
                                            </svg>
                                            <span>{{ __('Revoke Card') }}</span>
                                        </button>
                                    @endif
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Card History Table -->
            <div class="bg-white dark:bg-slate-900 rounded-3xl border border-slate-200 dark:border-slate-800 p-6 shadow-xs">
                <div class="flex items-center justify-between pb-3 border-b border-slate-100 dark:border-slate-800 mb-4">
                    <h3 class="text-sm font-bold uppercase tracking-wider text-slate-400">{{ __('ID Card & Security Token History') }}</h3>
                    <span class="text-xs text-slate-400 font-semibold">{{ __('Total issued: :n', ['n' => $student->tokens->count()]) }}</span>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50 dark:bg-slate-800/60 text-[10px] font-bold uppercase tracking-wider text-slate-400 border-b border-slate-200 dark:border-slate-800">
                            <tr>
                                <th class="py-2.5 px-4">{{ __('Version') }}</th>
                                <th class="py-2.5 px-4">{{ __('Status') }}</th>
                                <th class="py-2.5 px-4">{{ __('Issued Date') }}</th>
                                <th class="py-2.5 px-4">{{ __('Revocation Reason / Details') }}</th>
                                <th class="py-2.5 px-4 text-right">{{ __('Last Scanned') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            @forelse ($student->tokens as $tok)
                                <tr class="hover:bg-slate-50/60 dark:hover:bg-slate-800/40">
                                    <td class="py-2.5 px-4 font-mono font-bold text-slate-900 dark:text-white">v{{ $tok->version }}</td>
                                    <td class="py-2.5 px-4">
                                        @if ($tok->is_active)
                                            <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300">
                                                {{ __('Active') }}
                                            </span>
                                        @else
                                            <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-semibold bg-rose-100 text-rose-800 dark:bg-rose-950 dark:text-rose-300">
                                                {{ __('Revoked') }}
                                            </span>
                                        @endif
                                    </td>
                                    <td class="py-2.5 px-4 text-slate-600 dark:text-slate-300">
                                        <div>{{ $tok->issued_at->format('M d, Y H:i') }}</div>
                                        <div class="text-[10px] text-slate-400">{{ __('By :name', ['name' => $tok->issuedBy?->name ?? 'System']) }}</div>
                                    </td>
                                    <td class="py-2.5 px-4 text-slate-500">
                                        @if ($tok->revoked_at)
                                            <div class="text-rose-600 dark:text-rose-400 font-semibold">{{ $tok->revocation_reason ?: __('Revoked') }}</div>
                                            <div class="text-[10px] text-slate-400">{{ $tok->revoked_at->format('M d, Y H:i') }} &bull; {{ __('By :name', ['name' => $tok->revokedBy?->name ?? 'Admin']) }}</div>
                                        @else
                                            <span class="text-emerald-600 font-medium italic">{{ __('Current Active Security Pass') }}</span>
                                        @endif
                                    </td>
                                    <td class="py-2.5 px-4 text-right font-mono text-slate-400 text-[11px]">
                                        {{ $tok->last_scanned_at ? $tok->last_scanned_at->format('M d, H:i') : __('Never') }}
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="py-6 text-center text-slate-400 italic">{{ __('No card records found.') }}</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif

    <!-- TAB 3: ENROLLED CLASSES (§7.2) -->
    @if ($tab === 'classes')
        <div class="bg-white dark:bg-slate-900 rounded-3xl border border-slate-200 dark:border-slate-800 p-6 shadow-xs">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100 dark:border-slate-800 mb-6">
                <div>
                    <h3 class="text-sm font-bold uppercase tracking-wider text-slate-400">{{ __('Academic Enrollments') }}</h3>
                    <p class="text-xs text-slate-500 mt-0.5">{{ __('Active, completed, and waitlisted class linkages.') }}</p>
                </div>
                <span class="text-xs font-bold px-2.5 py-1 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300">
                    {{ $student->classes->count() }} {{ __('Linked Classes') }}
                </span>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                @forelse ($student->classes as $cls)
                    <div class="p-4 rounded-2xl border border-slate-200 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-800/40 space-y-3">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <h4 class="text-sm font-bold text-slate-900 dark:text-white">{{ $cls->title }}</h4>
                                <p class="text-xs text-slate-400">{{ $cls->subject ?: __('General Subject') }}</p>
                            </div>
                            <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300">
                                {{ ucfirst($cls->pivot->status ?? 'active') }}
                            </span>
                        </div>

                        <div class="text-xs text-slate-600 dark:text-slate-300 space-y-1">
                            <div class="flex items-center gap-1.5">
                                <span class="text-slate-400">{{ __('Lecturer:') }}</span>
                                <span class="font-semibold">{{ $cls->teacher?->name ?? __('Unassigned') }}</span>
                            </div>
                            @if ($cls->room_or_link)
                                <div class="flex items-center gap-1.5">
                                    <span class="text-slate-400">{{ __('Room / Link:') }}</span>
                                    <span>{{ $cls->room_or_link }}</span>
                                </div>
                            @endif
                            <div class="flex items-center gap-1.5 text-[11px] text-slate-400">
                                <span>{{ __('Enrolled on:') }}</span>
                                <span>{{ $cls->pivot->enrolled_at ? \Carbon\Carbon::parse($cls->pivot->enrolled_at)->format('M d, Y') : __('N/A') }}</span>
                            </div>
                        </div>
                    </div>
                @empty
                    <div class="col-span-2 py-12 text-center text-slate-400 italic">
                        {{ __('This student is not currently enrolled in any classes.') }}
                    </div>
                @endforelse
            </div>
        </div>
    @endif

    <!-- TAB 4: ACADEMICS & MARKS (§7.2) -->
    @if ($tab === 'academics')
        <div class="space-y-6">
            <!-- Assignment Submissions -->
            <div class="bg-white dark:bg-slate-900 rounded-3xl border border-slate-200 dark:border-slate-800 p-6 shadow-xs">
                <div class="flex items-center justify-between pb-3 border-b border-slate-100 dark:border-slate-800 mb-4">
                    <h3 class="text-sm font-bold uppercase tracking-wider text-slate-400">{{ __('Assignment Submissions & Feedback') }}</h3>
                    <span class="text-xs text-slate-400 font-semibold">{{ $student->assignmentSubmissions->count() }} {{ __('Submissions') }}</span>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50 dark:bg-slate-800/60 text-[10px] font-bold uppercase tracking-wider text-slate-400 border-b border-slate-200 dark:border-slate-800">
                            <tr>
                                <th class="py-2.5 px-4">{{ __('Assignment') }}</th>
                                <th class="py-2.5 px-4">{{ __('Class') }}</th>
                                <th class="py-2.5 px-4">{{ __('Status') }}</th>
                                <th class="py-2.5 px-4">{{ __('Marks / Grade') }}</th>
                                <th class="py-2.5 px-4 text-right">{{ __('Submitted Date') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            @forelse ($student->assignmentSubmissions as $sub)
                                <tr class="hover:bg-slate-50/60 dark:hover:bg-slate-800/40">
                                    <td class="py-2.5 px-4 font-bold text-slate-900 dark:text-white">
                                        {{ $sub->assignment?->title ?? __('Assignment') }}
                                    </td>
                                    <td class="py-2.5 px-4 text-slate-600 dark:text-slate-300">
                                        {{ $sub->assignment?->schoolClass?->title ?? 'N/A' }}
                                    </td>
                                    <td class="py-2.5 px-4">
                                        <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-semibold bg-blue-100 text-blue-800 dark:bg-blue-950 dark:text-blue-300">
                                            {{ $sub->status instanceof \App\Enums\AssignmentSubmissionStatus ? $sub->status->label() : ucfirst((string) $sub->status) }}
                                        </span>
                                    </td>
                                    <td class="py-2.5 px-4">
                                        @if ($sub->marks !== null)
                                            <span class="font-bold text-emerald-600">{{ $sub->marks }} / {{ $sub->assignment?->max_marks ?? 100 }}</span>
                                        @else
                                            <span class="text-slate-400 italic">{{ __('Pending Review') }}</span>
                                        @endif
                                    </td>
                                    <td class="py-2.5 px-4 text-right text-slate-400">
                                        {{ $sub->submitted_at->format('M d, Y') }}
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="py-6 text-center text-slate-400 italic">{{ __('No assignment submissions recorded.') }}</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Quiz Attempts -->
            <div class="bg-white dark:bg-slate-900 rounded-3xl border border-slate-200 dark:border-slate-800 p-6 shadow-xs">
                <div class="flex items-center justify-between pb-3 border-b border-slate-100 dark:border-slate-800 mb-4">
                    <h3 class="text-sm font-bold uppercase tracking-wider text-slate-400">{{ __('Online Quizzes & Assessments') }}</h3>
                    <span class="text-xs text-slate-400 font-semibold">{{ $student->quizAttempts->count() }} {{ __('Attempts') }}</span>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50 dark:bg-slate-800/60 text-[10px] font-bold uppercase tracking-wider text-slate-400 border-b border-slate-200 dark:border-slate-800">
                            <tr>
                                <th class="py-2.5 px-4">{{ __('Quiz') }}</th>
                                <th class="py-2.5 px-4">{{ __('Score') }}</th>
                                <th class="py-2.5 px-4">{{ __('Percentage') }}</th>
                                <th class="py-2.5 px-4">{{ __('Result') }}</th>
                                <th class="py-2.5 px-4 text-right">{{ __('Date') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            @forelse ($student->quizAttempts as $attempt)
                                <tr class="hover:bg-slate-50/60 dark:hover:bg-slate-800/40">
                                    <td class="py-2.5 px-4 font-bold text-slate-900 dark:text-white">
                                        {{ $attempt->quiz?->title ?? __('Quiz') }}
                                    </td>
                                    <td class="py-2.5 px-4 font-semibold text-slate-900 dark:text-white">
                                        {{ $attempt->score ?? 0 }} / {{ $attempt->total_marks ?? 100 }}
                                    </td>
                                    <td class="py-2.5 px-4 font-bold {{ ($attempt->percentage ?? 0) >= 50 ? 'text-emerald-600' : 'text-rose-600' }}">
                                        {{ $attempt->percentage !== null ? $attempt->percentage . '%' : 'N/A' }}
                                    </td>
                                    <td class="py-2.5 px-4">
                                        @if ($attempt->passed === true)
                                            <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold bg-emerald-100 text-emerald-800">
                                                {{ __('Pass') }}
                                            </span>
                                        @elseif ($attempt->passed === false)
                                            <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold bg-rose-100 text-rose-800">
                                                {{ __('Fail') }}
                                            </span>
                                        @else
                                            <span class="text-slate-400 italic">{{ __('Completed') }}</span>
                                        @endif
                                    </td>
                                    <td class="py-2.5 px-4 text-right text-slate-400">
                                        {{ $attempt->completed_at?->format('M d, Y') ?? $attempt->started_at->format('M d, Y') }}
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="py-6 text-center text-slate-400 italic">{{ __('No quiz attempts recorded.') }}</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif

    <!-- TAB 5: GUARDIANS & CONTACTS (§7.2) -->
    @if ($tab === 'guardians')
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <!-- Linked Guardians -->
            <div class="bg-white dark:bg-slate-900 rounded-3xl border border-slate-200 dark:border-slate-800 p-6 shadow-xs">
                <div class="flex items-center justify-between pb-3 border-b border-slate-100 dark:border-slate-800 mb-4">
                    <h3 class="text-sm font-bold uppercase tracking-wider text-slate-400">{{ __('Linked Guardians & Parents') }}</h3>
                </div>

                <div class="space-y-4">
                    @forelse ($student->guardians as $g)
                        <div class="p-4 rounded-2xl border border-slate-200 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-800/40 space-y-2">
                            <div class="flex items-start justify-between">
                                <div>
                                    <h4 class="text-sm font-bold text-slate-900 dark:text-white">{{ $g->name }}</h4>
                                    <p class="text-xs text-slate-400">{{ ucfirst($g->pivot->relationship ?? $g->relationship) }}</p>
                                </div>
                                @if ($g->pivot->is_primary)
                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold bg-brand-100 text-brand-800 dark:bg-brand-950 dark:text-brand-300">
                                        {{ __('Primary Guardian') }}
                                    </span>
                                @endif
                            </div>

                            <div class="text-xs text-slate-600 dark:text-slate-300 space-y-1 pt-1 border-t border-slate-200/60 dark:border-slate-700/60">
                                @if ($g->user?->phone)
                                    <div><strong>{{ __('Phone:') }}</strong> {{ $g->user->phone }}</div>
                                @endif
                                @if ($g->user?->email)
                                    <div><strong>{{ __('Email:') }}</strong> {{ $g->user->email }}</div>
                                @endif
                                @if ($g->address)
                                    <div><strong>{{ __('Address:') }}</strong> {{ $g->address }}</div>
                                @endif
                            </div>
                        </div>
                    @empty
                        <div class="py-8 text-center text-slate-400 italic text-xs">
                            {{ __('No guardians currently linked to this student.') }}
                        </div>
                    @endforelse
                </div>
            </div>

            <!-- Emergency Contacts List (§6.5) -->
            <div class="bg-white dark:bg-slate-900 rounded-3xl border border-slate-200 dark:border-slate-800 p-6 shadow-xs">
                <div class="flex items-center justify-between pb-3 border-b border-slate-100 dark:border-slate-800 mb-4">
                    <h3 class="text-sm font-bold uppercase tracking-wider text-slate-400">{{ __('Emergency Contacts') }}</h3>
                    @if ($canChangeStatus && ! empty($student->resolvedStatus()->allowedTransitions()))
                <button
                    type="button"
                    wire:click="openStatusModal"
                    class="px-3 py-1.5 rounded-xl text-xs font-semibold text-indigo-700 bg-indigo-50 hover:bg-indigo-100 dark:text-indigo-300 dark:bg-indigo-950/80 border border-indigo-200 dark:border-indigo-800 transition-colors inline-flex items-center gap-1.5"
                >
                    <span>{{ __('Change Status') }}</span>
                </button>
            @endif

            @if ($canEdit)
                        <button
                            type="button"
                            wire:click="openEmergencyContactModal"
                            class="text-xs font-bold text-brand-600 hover:text-brand-700 dark:text-brand-400"
                        >
                            + {{ __('Add Contact') }}
                        </button>
                    @endif
                </div>

                <div class="space-y-3">
                    @forelse ($student->emergencyContacts as $contact)
                        <div class="p-3.5 rounded-2xl border border-slate-200 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-800/40 flex items-center justify-between gap-3">
                            <div>
                                <div class="flex items-center gap-2">
                                    <h4 class="text-xs font-bold text-slate-900 dark:text-white">{{ $contact->name }}</h4>
                                    <span class="text-[10px] text-slate-400">({{ $contact->relationship }})</span>
                                    <span class="text-[9px] font-bold px-1.5 py-0.2 rounded bg-slate-200 dark:bg-slate-700 text-slate-600 dark:text-slate-300">
                                        #{{ $contact->priority }}
                                    </span>
                                </div>
                                <div class="text-xs text-rose-600 dark:text-rose-400 font-bold mt-1">
                                    {{ $contact->phone_primary }}
                                    @if ($contact->phone_secondary)
                                        <span class="text-slate-400 font-normal">/ {{ $contact->phone_secondary }}</span>
                                    @endif
                                </div>
                            </div>

                            @if ($canChangeStatus && ! empty($student->resolvedStatus()->allowedTransitions()))
                <button
                    type="button"
                    wire:click="openStatusModal"
                    class="px-3 py-1.5 rounded-xl text-xs font-semibold text-indigo-700 bg-indigo-50 hover:bg-indigo-100 dark:text-indigo-300 dark:bg-indigo-950/80 border border-indigo-200 dark:border-indigo-800 transition-colors inline-flex items-center gap-1.5"
                >
                    <span>{{ __('Change Status') }}</span>
                </button>
            @endif

            @if ($canEdit)
                                <div class="flex items-center gap-2">
                                    <button
                                        type="button"
                                        wire:click="openEmergencyContactModal({{ $contact->id }})"
                                        class="text-xs text-slate-500 hover:text-slate-900 dark:hover:text-white"
                                    >
                                        {{ __('Edit') }}
                                    </button>
                                    <button
                                        type="button"
                                        wire:click="deleteEmergencyContact({{ $contact->id }})"
                                        wire:confirm="{{ __('Remove this emergency contact?') }}"
                                        class="text-xs text-rose-500 hover:text-rose-700"
                                    >
                                        {{ __('Delete') }}
                                    </button>
                                </div>
                            @endif
                        </div>
                    @empty
                        <div class="py-8 text-center text-slate-400 italic text-xs">
                            {{ __('No emergency contacts on file.') }}
                        </div>
                    @endforelse
                </div>
            </div>
        </div>
    @endif

    <!-- TAB 6: RECORDS & UPCOMING LEDGER (§7.2) -->
    @if ($tab === 'history')
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <!-- Attendance History (§7.4 / Phase 8) -->
            <div class="bg-white dark:bg-slate-900 rounded-3xl border border-slate-200 dark:border-slate-800 p-6 shadow-xs">
                <div class="flex items-center justify-between pb-3 border-b border-slate-100 dark:border-slate-800 mb-4">
                    <h3 class="text-sm font-bold uppercase tracking-wider text-slate-400">{{ __('Attendance History (§7.4)') }}</h3>
                    <span class="text-[10px] font-bold px-2 py-0.5 rounded bg-brand-100 text-brand-800 dark:bg-brand-950 dark:text-brand-300">
                        {{ $student->attendanceRecords->count() }} {{ __('Recorded') }}
                    </span>
                </div>

                @if ($student->attendanceRecords->isNotEmpty())
                    <div class="space-y-2.5 max-h-72 overflow-y-auto pr-1">
                        @foreach ($student->attendanceRecords as $rec)
                            <div class="p-3 rounded-2xl border border-slate-100 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-800/40 text-xs flex items-start justify-between gap-2">
                                <div class="space-y-0.5">
                                    <p class="font-bold text-slate-900 dark:text-white">
                                        {{ $rec->session?->schoolClass?->title ?? $rec->session?->title ?? __('Class Session') }}
                                    </p>
                                    <p class="text-[11px] text-slate-500 font-mono">
                                        {{ $rec->session?->date?->format('Y-m-d') ?? $rec->scanned_at?->format('Y-m-d') }} &bull; {{ $rec->method->label() }}
                                    </p>
                                    @if ($rec->manual_reason)
                                        <p class="text-[10px] text-indigo-600 dark:text-indigo-400 italic">"{{ $rec->manual_reason }}"</p>
                                    @endif
                                </div>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold border shrink-0 {{ $rec->status->badgeClasses() }}">
                                    {{ $rec->status->label() }}
                                </span>
                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="p-4 rounded-2xl bg-slate-50 dark:bg-slate-800 text-slate-400 italic text-center text-xs">
                        {{ __('No attendance check-ins recorded yet. Student attendance pass is active and scan-ready.') }}
                    </div>
                @endif

                @hasanyrole('super_admin|admin')
                    <div class="pt-3 mt-3 border-t border-slate-100 dark:border-slate-800 flex justify-end">
                        <a href="{{ route('admin.attendance.manual') }}?student={{ $student->id }}" class="text-xs font-bold text-indigo-600 hover:text-indigo-700 dark:text-indigo-400 hover:underline">
                            {{ __('Mark / Override Attendance') }} &rarr;
                        </a>
                    </div>
                @endhasanyrole
            </div>

            <!-- Payment & Fee Ledger & Free Cards (§5.4, §10) -->
            <div class="bg-white dark:bg-slate-900 rounded-3xl border border-slate-200 dark:border-slate-800 p-6 shadow-xs">
                <div class="flex items-center justify-between pb-3 border-b border-slate-100 dark:border-slate-800 mb-4">
                    <div>
                        <h3 class="text-sm font-bold uppercase tracking-wider text-slate-400">{{ __('Fee & Concessions Ledger (§5.4, §10)') }}</h3>
                    </div>
                    @if ($student->hasActiveFreeCard())
                        <span class="text-[10px] font-bold px-2 py-0.5 rounded bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300">
                            {{ __('Fee Concession Active') }}
                        </span>
                    @else
                        <span class="text-[10px] font-bold px-2 py-0.5 rounded bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300">
                            {{ __('Standard Fee Gating') }}
                        </span>
                    @endif
                </div>

                @if ($student->freeCards->isNotEmpty())
                    <div class="space-y-3 mb-4">
                        <p class="text-[11px] font-bold uppercase text-slate-400 tracking-wider">{{ __('Institutional Free Cards (§5.4)') }}</p>
                        @foreach ($student->freeCards as $fc)
                            <div class="p-3.5 rounded-2xl border border-slate-100 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-800/40 text-xs space-y-1.5">
                                <div class="flex items-center justify-between">
                                    <span class="px-2 py-0.5 rounded text-[10px] font-bold border {{ $fc->type->badgeClass() }}">
                                        {{ $fc->type->label() }}
                                    </span>
                                    <span class="px-2 py-0.5 rounded text-[10px] font-bold border {{ $fc->status->badgeClass() }}">
                                        {{ $fc->status->label() }}
                                    </span>
                                </div>
                                <p class="font-semibold text-slate-900 dark:text-white">{{ $fc->reason }}</p>
                                <div class="flex flex-wrap items-center justify-between text-[11px] text-slate-500 dark:text-slate-400 pt-1 border-t border-slate-200/60 dark:border-slate-700/60">
                                    <span>{{ $fc->schoolClass?->title ?? __('All Enrolled Classes') }}</span>
                                    <span>{{ __('Review') }}: {{ $fc->review_on ? $fc->review_on->format('Y-m-d') : __('None') }}</span>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="text-xs text-slate-500 leading-relaxed space-y-3">
                        <div class="p-4 rounded-2xl bg-slate-50 dark:bg-slate-800 text-slate-400 italic text-center">
                            {{ __('No free cards or fee waivers currently active for this student.') }}
                        </div>
                    </div>
                @endif

                <!-- Monthly Payment History & Receipts (§7.5, T-9.5) -->
                <div class="mt-5 pt-4 border-t border-slate-100 dark:border-slate-800 space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <p class="text-[11px] font-bold uppercase text-slate-400 tracking-wider">
                            {{ __('Payment History & Receipts (:month Net Due: :total)', [
                                'month' => $currentMonthFeeSummary['month_label'],
                                'total' => number_format((float) $currentMonthFeeSummary['net_total'], 2),
                            ]) }}
                        </p>
                        @hasanyrole('super_admin|admin|cashier|student|parent')
                            <a href="{{ route('student.fees', ['student' => $student->id]) }}" class="text-xs font-bold text-emerald-600 hover:text-emerald-500 inline-flex items-center gap-1">
                                <span>{{ __('Upload Fee Slip') }}</span> &rarr;
                            </a>
                        @endhasanyrole
                    </div>

                    @if ($student->payments->isNotEmpty())
                        <div class="overflow-x-auto">
                            <table class="w-full text-left text-xs">
                                <thead class="bg-slate-50 dark:bg-slate-800/60 text-[10px] font-bold uppercase tracking-wider text-slate-400 border-b border-slate-200 dark:border-slate-800">
                                    <tr>
                                        <th class="py-2 px-3">{{ __('Month') }}</th>
                                        <th class="py-2 px-3">{{ __('Class') }}</th>
                                        <th class="py-2 px-3">{{ __('Amount') }}</th>
                                        <th class="py-2 px-3">{{ __('Status') }}</th>
                                        <th class="py-2 px-3 text-right">{{ __('Receipt / Ref') }}</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 dark:divide-slate-800/60">
                                    @foreach ($student->payments->sortByDesc('month')->sortByDesc('submitted_at') as $paymentItem)
                                        <tr>
                                            <td class="py-2.5 px-3 font-semibold text-slate-800 dark:text-slate-200">{{ $paymentItem->month->format('M Y') }}</td>
                                            <td class="py-2.5 px-3 text-slate-600 dark:text-slate-300">{{ $paymentItem->schoolClass?->title ?? '—' }}</td>
                                            <td class="py-2.5 px-3 font-mono font-bold text-slate-900 dark:text-white">{{ number_format((float) $paymentItem->amount, 2) }}</td>
                                            <td class="py-2.5 px-3">
                                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold {{ $paymentItem->status->badgeClass() }}">
                                                    {{ $paymentItem->status->label() }}
                                                </span>
                                                @if ($paymentItem->isRejected() && ! empty($paymentItem->reject_reason))
                                                    <p class="text-[10px] text-rose-500 mt-0.5 truncate max-w-[160px]" title="{{ $paymentItem->reject_reason }}">{{ $paymentItem->reject_reason }}</p>
                                                @endif
                                            </td>
                                            <td class="py-2.5 px-3 text-right whitespace-nowrap">
                                                @if ($paymentItem->isApproved() && $paymentItem->receipt && auth()->user()?->can('download', $paymentItem->receipt))
                                                    <a href="{{ route('finance.receipts.download', $paymentItem->receipt) }}" target="_blank" class="text-[11px] font-bold text-emerald-600 hover:underline">
                                                        {{ $paymentItem->receipt->number }}
                                                    </a>
                                                @elseif (! empty($paymentItem->reference_no))
                                                    <span class="font-mono text-[10px] text-slate-400">{{ $paymentItem->reference_no }}</span>
                                                @else
                                                    <span class="text-slate-400">—</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @else
                        <div class="p-3 rounded-2xl bg-slate-50 dark:bg-slate-800 text-slate-400 italic text-center text-xs">
                            {{ __('No fee payment slips recorded for this student yet.') }}
                        </div>
                    @endif
                </div>

                @if ($student->discounts->isNotEmpty())
                    <div class="mt-4 pt-4 border-t border-slate-100 dark:border-slate-800 space-y-2">
                        <p class="text-[11px] font-bold uppercase text-slate-400 tracking-wider">{{ __('Fee Discounts & Concessions (§7.5)') }}</p>
                        <div class="space-y-2">
                            @foreach ($student->discounts as $disc)
                                <div class="p-3 rounded-2xl border border-slate-100 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-800/40 text-xs flex flex-wrap items-center justify-between gap-2">
                                    <div>
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold {{ $disc->category->badgeClass() }}">
                                            {{ $disc->category->label() }}
                                        </span>
                                        <span class="font-bold text-slate-900 dark:text-white ml-1.5">
                                            {{ $disc->type === \App\Enums\DiscountType::Percent ? number_format((float) $disc->value, 1).'%' : number_format((float) $disc->value, 2) }}
                                        </span>
                                        <span class="text-slate-500 dark:text-slate-400 ml-1">({{ $disc->schoolClass?->title ?? __('All Classes') }})</span>
                                        <p class="text-[11px] text-slate-600 dark:text-slate-300 mt-0.5">{{ $disc->reason }}</p>
                                    </div>
                                    <span class="text-[10px] font-bold px-2 py-0.5 rounded-full {{ $disc->is_active ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300' : 'bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-400' }}">
                                        {{ $disc->is_active ? __('Active') : __('Inactive') }}
                                    </span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif

                @hasanyrole('super_admin|admin|cashier')
                    <div class="pt-3 border-t border-slate-100 dark:border-slate-800 flex flex-wrap justify-end gap-4">
                        <a href="{{ route('finance.discounts') }}?student={{ $student->id }}" class="text-xs font-bold text-indigo-600 hover:text-indigo-700 dark:text-indigo-400 hover:underline inline-flex items-center gap-1">
                            <span>{{ __('Grant / Manage Discounts') }}</span> &rarr;
                        </a>
                        @hasanyrole('super_admin|admin')
                            <a href="{{ route('admin.free-cards.index') }}?student={{ $student->id }}" class="text-xs font-bold text-brand-600 hover:text-brand-700 dark:text-brand-400 hover:underline inline-flex items-center gap-1">
                                <span>{{ __('Manage / Grant Free Card') }}</span> &rarr;
                            </a>
                        @endhasanyrole
                    </div>
                @endhasanyrole
            </div>

            <!-- Print History (§9 / Phase 9) -->
            <div class="bg-white dark:bg-slate-900 rounded-3xl border border-slate-200 dark:border-slate-800 p-6 shadow-xs">
                <div class="flex items-center justify-between pb-3 border-b border-slate-100 dark:border-slate-800 mb-4">
                    <h3 class="text-sm font-bold uppercase tracking-wider text-slate-400">{{ __('Print & Material Quota (§9)') }}</h3>
                    <span class="text-[10px] font-bold px-2 py-0.5 rounded bg-purple-100 text-purple-800 dark:bg-purple-950 dark:text-purple-300">
                        {{ __('Phase 9 Ready') }}
                    </span>
                </div>
                <p class="text-xs text-slate-500">{{ __('Monthly print quotas and classroom material reprint logs.') }}</p>
            </div>

            <!-- Real-time Chat Threads (§12 / Phase 12) -->
            <div class="bg-white dark:bg-slate-900 rounded-3xl border border-slate-200 dark:border-slate-800 p-6 shadow-xs">
                <div class="flex items-center justify-between pb-3 border-b border-slate-100 dark:border-slate-800 mb-4">
                    <h3 class="text-sm font-bold uppercase tracking-wider text-slate-400">{{ __('Lecturer & Parent Messages (§12)') }}</h3>
                    <span class="text-[10px] font-bold px-2 py-0.5 rounded bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300">
                        {{ __('Phase 12 Ready') }}
                    </span>
                </div>
                <p class="text-xs text-slate-500">{{ __('Direct channels between lecturers, parents, and administrators regarding student progress.') }}</p>
            </div>

            <!-- Status Transition & Audit History (§5.3, T-7.10) -->
            <div class="md:col-span-2 bg-white dark:bg-slate-900 rounded-3xl border border-slate-200 dark:border-slate-800 p-6 shadow-xs">
                <div class="flex items-center justify-between pb-3 border-b border-slate-100 dark:border-slate-800 mb-4">
                    <h3 class="text-sm font-bold uppercase tracking-wider text-slate-400">{{ __('Student Lifecycle Status Audit (§5.3)') }}</h3>
                    @if ($canChangeStatus && ! empty($student->resolvedStatus()->allowedTransitions()))
                        <button
                            type="button"
                            wire:click="openStatusModal"
                            class="text-xs font-bold text-indigo-600 hover:text-indigo-700 dark:text-indigo-400 hover:underline"
                        >
                            + {{ __('Record Transition') }}
                        </button>
                    @endif
                </div>

                @if ($student->statusLogs->isNotEmpty())
                    <div class="space-y-3">
                        @foreach ($student->statusLogs as $log)
                            <div class="p-3.5 rounded-2xl border border-slate-100 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-800/40 text-xs flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                                <div class="space-y-1">
                                    <div class="flex items-center gap-2 flex-wrap">
                                        @if ($log->from_status)
                                            <span class="px-2 py-0.5 rounded text-[10px] font-bold border {{ $log->from_status->badgeClasses() }}">
                                                {{ $log->from_status->label() }}
                                            </span>
                                            <span class="text-slate-400">&rarr;</span>
                                        @endif
                                        <span class="px-2 py-0.5 rounded text-[10px] font-bold border {{ $log->to_status->badgeClasses() }}">
                                            {{ $log->to_status->label() }}
                                        </span>
                                    </div>
                                    <p class="text-slate-700 dark:text-slate-200 font-medium">{{ $log->reason }}</p>
                                </div>
                                <div class="text-left sm:text-right text-[11px] text-slate-400 shrink-0">
                                    <p class="font-mono">{{ $log->changed_at->format('M d, Y H:i') }}</p>
                                    <p>{{ __('By :name', ['name' => $log->changedBy?->name ?? 'System']) }}</p>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="p-4 rounded-2xl bg-slate-50 dark:bg-slate-800 text-slate-400 italic text-center text-xs">
                        {{ __('No manual status transitions recorded yet.') }}
                    </div>
                @endif
            </div>
        </div>
    @endif

    <!-- MODAL 1: EDIT PERSONAL DETAILS -->
    @if ($showEditModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs">
            <div class="bg-white dark:bg-slate-900 rounded-3xl max-w-xl w-full p-6 shadow-2xl border border-slate-200 dark:border-slate-800">
                <div class="flex items-center justify-between pb-4 border-b border-slate-100 dark:border-slate-800 mb-4">
                    <h3 class="text-base font-bold text-slate-900 dark:text-white">{{ __('Edit Student Profile (§7.2)') }}</h3>
                    <button type="button" wire:click="closeEditModal" class="text-slate-400 hover:text-slate-600 text-lg">&times;</button>
                </div>

                <form wire:submit.prevent="savePersonalInfo" class="space-y-4">
                    @if (auth()->user()->hasAnyRole([\App\Enums\RoleName::SuperAdmin->value, \App\Enums\RoleName::Admin->value]))
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs font-bold uppercase text-slate-400 mb-1">{{ __('First Name') }}</label>
                                <input type="text" wire:model.defer="first_name" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2" />
                                @error('first_name') <span class="text-rose-500 text-[10px]">{{ $message }}</span> @enderror
                            </div>
                            <div>
                                <label class="block text-xs font-bold uppercase text-slate-400 mb-1">{{ __('Last Name') }}</label>
                                <input type="text" wire:model.defer="last_name" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2" />
                                @error('last_name') <span class="text-rose-500 text-[10px]">{{ $message }}</span> @enderror
                            </div>
                        </div>

                        <div>
                            <label class="block text-xs font-bold uppercase text-slate-400 mb-1">{{ __('Date of Birth') }}</label>
                            <input type="date" wire:model.defer="dob" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2" />
                            @error('dob') <span class="text-rose-500 text-[10px]">{{ $message }}</span> @enderror
                        </div>
                    @endif

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-bold uppercase text-slate-400 mb-1">{{ __('Gender') }}</label>
                            <select wire:model.defer="gender" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2">
                                <option value="male">{{ __('Male') }}</option>
                                <option value="female">{{ __('Female') }}</option>
                                <option value="other">{{ __('Other') }}</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-bold uppercase text-slate-400 mb-1">{{ __('Blood Group') }}</label>
                            <input type="text" wire:model.defer="blood_group" placeholder="e.g. O+, A+, B-" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2" />
                        </div>
                    </div>

                    @if ($canViewMedical)
                        <div>
                            <label class="block text-xs font-bold uppercase text-slate-400 mb-1">{{ __('Allergies & Dietary Restrictions') }}</label>
                            <textarea wire:model.defer="allergies" rows="2" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2"></textarea>
                        </div>

                        <div>
                            <label class="block text-xs font-bold uppercase text-slate-400 mb-1">{{ __('Medical & Accessibility Notes') }}</label>
                            <textarea wire:model.defer="medical_notes" rows="2" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2"></textarea>
                        </div>
                    @endif

                    <div>
                        <label class="block text-xs font-bold uppercase text-slate-400 mb-1">{{ __('Emergency Notes & Instructions') }}</label>
                        <textarea wire:model.defer="emergency_notes" rows="2" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2"></textarea>
                    </div>

                    @if ($student->user)
                        <div>
                            <label class="block text-xs font-bold uppercase text-slate-400 mb-1">{{ __('Student Contact Phone') }}</label>
                            <input type="text" wire:model.defer="student_phone" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2" />
                        </div>
                    @endif

                    <div class="flex items-center justify-end gap-3 pt-4 border-t border-slate-100 dark:border-slate-800">
                        <button type="button" wire:click="closeEditModal" class="px-4 py-2 rounded-xl text-xs font-semibold text-slate-600 hover:bg-slate-100">{{ __('Cancel') }}</button>
                        <button type="submit" class="px-5 py-2 rounded-xl text-xs font-bold text-white bg-slate-900 hover:bg-slate-800 dark:bg-white dark:text-slate-900 shadow-xs">{{ __('Save Changes') }}</button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    <!-- MODAL 2: PHOTO UPLOAD -->
    @if ($showPhotoModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs">
            <div class="bg-white dark:bg-slate-900 rounded-3xl max-w-sm w-full p-6 shadow-2xl border border-slate-200 dark:border-slate-800">
                <div class="flex items-center justify-between pb-3 border-b border-slate-100 dark:border-slate-800 mb-4">
                    <h3 class="text-sm font-bold text-slate-900 dark:text-white">{{ __('Update ID Portrait Photo') }}</h3>
                    <button type="button" wire:click="closePhotoModal" class="text-slate-400 hover:text-slate-600">&times;</button>
                </div>

                <form wire:submit.prevent="savePhoto" class="space-y-4">
                    <div>
                        <input type="file" wire:model="new_photo" accept="image/*" class="w-full text-xs text-slate-500 file:mr-4 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-semibold file:bg-brand-50 file:text-brand-700 hover:file:bg-brand-100" />
                        @error('new_photo') <span class="text-rose-500 text-[10px] block mt-1">{{ $message }}</span> @enderror
                    </div>

                    @if ($new_photo)
                        <div class="text-center">
                            <span class="text-[11px] text-slate-400 block mb-1">{{ __('Photo Preview:') }}</span>
                            <img src="{{ $new_photo->temporaryUrl() }}" class="w-24 h-24 mx-auto rounded-2xl object-cover border border-slate-200" alt="Preview" />
                        </div>
                    @endif

                    <div class="flex items-center justify-end gap-2 pt-3 border-t border-slate-100 dark:border-slate-800">
                        <button type="button" wire:click="closePhotoModal" class="px-3 py-1.5 rounded-xl text-xs font-semibold text-slate-600 hover:bg-slate-100">{{ __('Cancel') }}</button>
                        <button type="submit" wire:loading.attr="disabled" class="px-4 py-1.5 rounded-xl text-xs font-bold text-white bg-brand-600 hover:bg-brand-700">{{ __('Upload') }}</button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    <!-- MODAL 3: EMERGENCY CONTACT -->
    @if ($showEmergencyContactModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs">
            <div class="bg-white dark:bg-slate-900 rounded-3xl max-w-md w-full p-6 shadow-2xl border border-slate-200 dark:border-slate-800">
                <div class="flex items-center justify-between pb-3 border-b border-slate-100 dark:border-slate-800 mb-4">
                    <h3 class="text-sm font-bold text-slate-900 dark:text-white">
                        {{ $editingContactId ? __('Edit Emergency Contact') : __('Add Emergency Contact') }}
                    </h3>
                    <button type="button" wire:click="closeEmergencyContactModal" class="text-slate-400 hover:text-slate-600">&times;</button>
                </div>

                <form wire:submit.prevent="saveEmergencyContact" class="space-y-3 text-xs">
                    <div>
                        <label class="block font-bold text-slate-400 uppercase mb-1">{{ __('Full Name') }} *</label>
                        <input type="text" wire:model.defer="contact_name" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2" />
                        @error('contact_name') <span class="text-rose-500 text-[10px]">{{ $message }}</span> @enderror
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block font-bold text-slate-400 uppercase mb-1">{{ __('Relationship') }} *</label>
                            <input type="text" wire:model.defer="contact_relationship" placeholder="e.g. Father, Mother, Uncle" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2" />
                            @error('contact_relationship') <span class="text-rose-500 text-[10px]">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label class="block font-bold text-slate-400 uppercase mb-1">{{ __('Call Priority') }}</label>
                            <input type="number" wire:model.defer="contact_priority" min="1" max="10" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2" />
                        </div>
                    </div>

                    <div>
                        <label class="block font-bold text-slate-400 uppercase mb-1">{{ __('Primary Phone') }} *</label>
                        <input type="text" wire:model.defer="contact_phone_primary" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2" />
                        @error('contact_phone_primary') <span class="text-rose-500 text-[10px]">{{ $message }}</span> @enderror
                    </div>

                    <div>
                        <label class="block font-bold text-slate-400 uppercase mb-1">{{ __('Secondary Phone (Optional)') }}</label>
                        <input type="text" wire:model.defer="contact_phone_secondary" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2" />
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-3 border-t border-slate-100 dark:border-slate-800">
                        <button type="button" wire:click="closeEmergencyContactModal" class="px-3 py-1.5 rounded-xl text-xs font-semibold text-slate-600 hover:bg-slate-100">{{ __('Cancel') }}</button>
                        <button type="submit" class="px-4 py-1.5 rounded-xl text-xs font-bold text-white bg-slate-900 hover:bg-slate-800 dark:bg-white dark:text-slate-900">{{ __('Save Contact') }}</button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    <!-- MODAL 4: LOST CARD REISSUE / REVOKE -->
    @if ($showReissueModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs">
            <div class="bg-white dark:bg-slate-900 rounded-3xl max-w-md w-full p-6 shadow-2xl border border-slate-200 dark:border-slate-800">
                <div class="flex items-center justify-between pb-3 border-b border-slate-100 dark:border-slate-800 mb-4">
                    <h3 class="text-sm font-bold text-slate-900 dark:text-white">
                        {{ $reissueAction === 'revoke' ? __('Revoke Student Card (§7.3)') : __('Report Lost & Reissue Card (§7.3)') }}
                    </h3>
                    <button type="button" wire:click="closeReissueModal" class="text-slate-400 hover:text-slate-600">&times;</button>
                </div>

                <form wire:submit.prevent="confirmReissue">
                    <div class="space-y-4">
                        <div class="p-3.5 rounded-2xl {{ $reissueAction === 'revoke' ? 'bg-rose-50 text-rose-800 border border-rose-200 dark:bg-rose-950/60 dark:text-rose-200' : 'bg-amber-50 text-amber-900 border border-amber-200 dark:bg-amber-950/60 dark:text-amber-200' }} text-xs">
                            @if ($reissueAction === 'revoke')
                                <strong>{{ __('Warning:') }}</strong> {{ __('The current QR pass will immediately stop working at all attendance gates.') }}
                            @else
                                <strong>{{ __('Immediate Invalidation:') }}</strong> {{ __('The previous card will be permanently revoked. A new active token (next version sequence) will be issued.') }}
                            @endif
                        </div>

                        <div>
                            <label class="block text-xs font-bold uppercase text-slate-400 mb-1">{{ __('Reason') }} *</label>
                            <input type="text" wire:model.defer="reissueReason" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2" />
                            @error('reissueReason') <span class="text-rose-500 text-[10px]">{{ $message }}</span> @enderror
                        </div>
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-4 border-t border-slate-100 dark:border-slate-800 mt-4">
                        <button type="button" wire:click="closeReissueModal" class="px-3 py-1.5 rounded-xl text-xs font-semibold text-slate-600 hover:bg-slate-100">{{ __('Cancel') }}</button>
                        <button type="submit" class="px-4 py-1.5 rounded-xl text-xs font-bold text-white {{ $reissueAction === 'revoke' ? 'bg-rose-600 hover:bg-rose-700' : 'bg-amber-600 hover:bg-amber-700' }}">
                            {{ $reissueAction === 'revoke' ? __('Confirm Revocation') : __('Confirm & Reissue') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    <!-- MODAL 5: STUDENT STATUS TRANSITION (§5.3, T-7.10) -->
    @if ($showStatusModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs">
            <div class="bg-white dark:bg-slate-900 rounded-3xl max-w-md w-full p-6 shadow-2xl border border-slate-200 dark:border-slate-800">
                <div class="flex items-center justify-between pb-3 border-b border-slate-100 dark:border-slate-800 mb-4">
                    <div>
                        <h3 class="text-sm font-bold text-slate-900 dark:text-white">{{ __('Transition Student Status (§5.3)') }}</h3>
                        <p class="text-[11px] font-mono text-slate-400">{{ $student->student_code }}</p>
                    </div>
                    <button type="button" wire:click="closeStatusModal" class="text-slate-400 hover:text-slate-600">&times;</button>
                </div>

                <form wire:submit.prevent="confirmStatusChange" class="space-y-4">
                    <div class="p-3 rounded-xl bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700 text-xs flex items-center justify-between">
                        <span class="font-semibold text-slate-500">{{ __('Current Status') }}:</span>
                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold border {{ $student->resolvedStatus()->badgeClasses() }}">
                            {{ $student->resolvedStatus()->label() }}
                        </span>
                    </div>

                    <div>
                        <label class="block text-xs font-bold uppercase text-slate-400 mb-1">{{ __('New Status') }} *</label>
                        <select wire:model.live="targetStatus" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2">
                            @foreach ($student->resolvedStatus()->allowedTransitions() as $option)
                                <option value="{{ $option->value }}">{{ $option->label() }}</option>
                            @endforeach
                        </select>
                        @error('targetStatus') <span class="text-rose-500 text-[10px]">{{ $message }}</span> @enderror
                    </div>

                    @if ($targetStatus === 'left')
                        <div class="p-3.5 rounded-2xl bg-rose-50 text-rose-800 border border-rose-200 dark:bg-rose-950/60 dark:text-rose-200 text-xs">
                            <strong>{{ __('Permanent Action:') }}</strong> {{ __('Marking the student as Left drops active enrollments, revokes active Free Cards, and permanently deactivates QR passes.') }}
                        </div>
                    @elseif ($targetStatus === 'suspended')
                        <div class="p-3.5 rounded-2xl bg-amber-50 text-amber-900 border border-amber-200 dark:bg-amber-950/60 dark:text-amber-200 text-xs">
                            <strong>{{ __('Suspended Access:') }}</strong> {{ __('Portal login and QR attendance scans will be suspended until reactivated.') }}
                        </div>
                    @endif

                    <div>
                        <label class="block text-xs font-bold uppercase text-slate-400 mb-1">{{ __('Reason / Justification') }} *</label>
                        <textarea wire:model.defer="statusReason" rows="3" placeholder="{{ __('Provide reason for audit trail...') }}" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2"></textarea>
                        @error('statusReason') <span class="text-rose-500 text-[10px]">{{ $message }}</span> @enderror
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-4 border-t border-slate-100 dark:border-slate-800 mt-4">
                        <button type="button" wire:click="closeStatusModal" class="px-3 py-1.5 rounded-xl text-xs font-semibold text-slate-600 hover:bg-slate-100">{{ __('Cancel') }}</button>
                        <button type="submit" class="px-4 py-1.5 rounded-xl text-xs font-bold text-white {{ $targetStatus === 'left' ? 'bg-rose-600 hover:bg-rose-700' : ($targetStatus === 'suspended' ? 'bg-amber-600 hover:bg-amber-700' : 'bg-emerald-600 hover:bg-emerald-700') }}">
                            {{ __('Confirm Transition') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
