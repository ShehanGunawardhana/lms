<div>
    <x-slot name="header">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <h1 class="text-2xl font-black text-slate-900 dark:text-white tracking-tight">
                    {{ __('Student Registration & ID Issuance') }}
                </h1>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
                    {{ __('Super Admin intake workspace for registering institute students, allocating unique Student IDs, attaching photos, and linking classes (§5.3, §7.3)') }}
                </p>
            </div>
            <div class="flex items-center gap-2">
                <button
                    type="button"
                    wire:click="openRegistrationModal"
                    class="px-4 py-2 rounded-xl text-xs font-bold text-white bg-brand-600 hover:bg-brand-500 shadow-xs transition-colors inline-flex items-center gap-1.5"
                >
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                    </svg>
                    {{ __('Direct Register Student') }}
                </button>
            </div>
        </div>
    </x-slot>

    <div class="space-y-6">
        <!-- Flash Messages -->
        @if (session()->has('success'))
            <div class="p-4 rounded-xl bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800 text-emerald-800 dark:text-emerald-300 text-sm flex items-center gap-2 shadow-xs">
                <svg class="w-5 h-5 shrink-0 text-emerald-600 dark:text-emerald-400" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
                <span>{{ session('success') }}</span>
            </div>
        @endif

        @if (session()->has('error'))
            <div class="p-4 rounded-xl bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800 text-rose-800 dark:text-rose-300 text-sm flex items-center gap-2 shadow-xs">
                <svg class="w-5 h-5 shrink-0 text-rose-600 dark:text-rose-400" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 11-18 0 9 9 0 0118 0zm-9 8.25h.008v.008H12v-.008z" />
                </svg>
                <span>{{ session('error') }}</span>
            </div>
        @endif

        <!-- Tab Switcher Navigation -->
        <div class="flex items-center gap-2 border-b border-slate-200 dark:border-slate-800">
            <button
                type="button"
                wire:click="$set('tab', 'queue')"
                class="pb-3 px-3 text-xs font-bold transition-all border-b-2 flex items-center gap-2 {{ $tab === 'queue' ? 'border-brand-600 text-brand-600 dark:text-brand-400' : 'border-transparent text-slate-400 hover:text-slate-600 dark:hover:text-slate-200' }}"
            >
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
                <span>{{ __('Awaiting Registration Queue') }}</span>
                @if ($pendingApplicationsCount > 0)
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-black bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300">
                        {{ $pendingApplicationsCount }}
                    </span>
                @endif
            </button>

            <button
                type="button"
                wire:click="$set('tab', 'students')"
                class="pb-3 px-3 text-xs font-bold transition-all border-b-2 flex items-center gap-2 {{ $tab === 'students' ? 'border-brand-600 text-brand-600 dark:text-brand-400' : 'border-transparent text-slate-400 hover:text-slate-600 dark:hover:text-slate-200' }}"
            >
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zm8.25 2.25a2.625 2.625 0 11-5.25 0 2.625 2.625 0 015.25 0z" />
                </svg>
                <span>{{ __('Registered Students Directory') }}</span>
                <span class="px-2 py-0.5 rounded-full text-[10px] font-black bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300">
                    {{ $totalRegisteredStudents }}
                </span>
            </button>
        </div>

        @if ($tab === 'queue')
            <!-- Awaiting Registration Applications Table -->
            <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 overflow-hidden shadow-xs">
                <div class="p-4 border-b border-slate-200 dark:border-slate-800 flex items-center justify-between">
                    <div>
                        <h3 class="text-sm font-black text-slate-900 dark:text-white">{{ __('Lecturer-Approved Admissions Awaiting Registration') }}</h3>
                        <p class="text-xs text-slate-400 mt-0.5">{{ __('These prospective students have been approved by their class lecturer and are waiting for Super Admin student ID issuance and enrollment.') }}</p>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs text-slate-600 dark:text-slate-300">
                        <thead class="bg-slate-50 dark:bg-slate-800/60 text-[11px] font-bold uppercase tracking-wider text-slate-400 border-b border-slate-200 dark:border-slate-800">
                            <tr>
                                <th class="py-3 px-4">{{ __('Application Ref') }}</th>
                                <th class="py-3 px-4">{{ __('Student Details') }}</th>
                                <th class="py-3 px-4">{{ __('Approved Class') }}</th>
                                <th class="py-3 px-4">{{ __('Guardian Contact') }}</th>
                                <th class="py-3 px-4">{{ __('Approved By & Date') }}</th>
                                <th class="py-3 px-4 text-right">{{ __('Action') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800/80">
                            @forelse ($pendingApplications as $app)
                                <tr class="hover:bg-slate-50/70 dark:hover:bg-slate-800/40 transition-colors">
                                    <td class="py-3 px-4 font-mono font-bold text-slate-900 dark:text-white">
                                        {{ $app->application_number }}
                                    </td>
                                    <td class="py-3 px-4">
                                        <div class="font-bold text-slate-900 dark:text-white">{{ $app->student_full_name }}</div>
                                        <div class="text-[11px] text-slate-400">
                                            {{ $app->student_dob ? $app->student_dob->format('M d, Y') : __('DoB N/A') }}
                                            @if ($app->student_gender)
                                                &bull; {{ ucfirst($app->student_gender) }}
                                            @endif
                                        </div>
                                    </td>
                                    <td class="py-3 px-4">
                                        <span class="font-semibold text-slate-800 dark:text-slate-200">
                                            {{ $app->schoolClass?->title ?? __('Class #:id', ['id' => $app->class_id]) }}
                                        </span>
                                    </td>
                                    <td class="py-3 px-4">
                                        <div class="font-medium text-slate-900 dark:text-white">{{ $app->guardian_name }}</div>
                                        <div class="text-[11px] text-slate-400">
                                            {{ ucfirst($app->guardian_relationship) }} &bull; {{ $app->guardian_phone }}
                                        </div>
                                    </td>
                                    <td class="py-3 px-4">
                                        <div class="font-medium text-slate-800 dark:text-slate-200">
                                            {{ $app->decidedBy?->name ?? __('Lecturer') }}
                                        </div>
                                        <div class="text-[10px] text-slate-400">
                                            {{ $app->decided_at?->format('M d, Y h:i A') }}
                                        </div>
                                        @if ($app->decision_reason)
                                            <div class="text-[10px] text-slate-500 italic truncate max-w-[150px]" title="{{ $app->decision_reason }}">
                                                "{{ $app->decision_reason }}"
                                            </div>
                                        @endif
                                    </td>
                                    <td class="py-3 px-4 text-right">
                                        <button
                                            type="button"
                                            wire:click="openRegistrationModal({{ $app->id }})"
                                            class="px-3 py-1.5 rounded-xl text-xs font-bold text-white bg-brand-600 hover:bg-brand-500 shadow-xs transition-colors inline-flex items-center gap-1.5"
                                        >
                                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M19 7.5v3m0 0v3m0-3h3m-3 0h-3m-2.25-4.125a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zM4 19.235v-.11a6.375 6.375 0 0112.75 0v.109A12.318 12.318 0 0110.374 21c-2.331 0-4.512-.645-6.374-1.765z" />
                                            </svg>
                                            {{ __('Register & Issue ID') }}
                                        </button>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="py-12 text-center text-slate-400">
                                        <div class="flex flex-col items-center justify-center">
                                            <svg class="w-10 h-10 text-slate-300 dark:text-slate-600 mb-2" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                            </svg>
                                            <p class="font-semibold text-slate-600 dark:text-slate-300">{{ __('No applications awaiting registration') }}</p>
                                            <p class="text-xs text-slate-400 mt-0.5">{{ __('All lecturer-approved applications have been processed.') }}</p>
                                        </div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if ($pendingApplications->hasPages())
                    <div class="p-4 border-t border-slate-200 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-900/50">
                        {{ $pendingApplications->links() }}
                    </div>
                @endif
            </div>
        @else
            <!-- Registered Students Directory -->
            <!-- Search & Filters -->
            <div class="bg-white dark:bg-slate-900 p-4 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-xs flex flex-col md:flex-row items-stretch md:items-center justify-between gap-3">
                <div class="flex-1 relative">
                    <svg class="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z" />
                    </svg>
                    <input
                        type="text"
                        wire:model.live.debounce.300ms="search"
                        placeholder="{{ __('Search by student ID or student name...') }}"
                        class="w-full pl-10 pr-4 py-2 text-xs rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-slate-900 dark:text-slate-100 placeholder-slate-400 focus:bg-white dark:focus:bg-slate-900 focus:ring-2 focus:ring-brand-500/20 focus:border-brand-500 transition-colors"
                    />
                </div>

                <div class="flex items-center gap-2 flex-wrap sm:flex-nowrap">
                    <select
                        wire:model.live="classFilter"
                        class="text-xs rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-slate-800 dark:text-slate-200 py-2 px-3"
                    >
                        <option value="">{{ __('All Classes') }}</option>
                        @foreach ($classes as $c)
                            <option value="{{ $c->id }}">{{ $c->title }}</option>
                        @endforeach
                    </select>

                    <select
                        wire:model.live="statusFilter"
                        class="text-xs rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-slate-800 dark:text-slate-200 py-2 px-3"
                    >
                        <option value="all">{{ __('Status: All') }}</option>
                        <option value="registered">{{ __('Status: Registered') }}</option>
                        <option value="active">{{ __('Status: Active') }}</option>
                        <option value="suspended">{{ __('Status: Suspended') }}</option>
                        <option value="left">{{ __('Status: Left') }}</option>
                    </select>

                    @if ($search !== '' || $classFilter !== null || $statusFilter !== 'all')
                        <button
                            type="button"
                            wire:click="$set('search', ''); $set('classFilter', null); $set('statusFilter', 'all');"
                            class="p-2 text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 rounded-xl hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors"
                            title="{{ __('Reset filters') }}"
                        >
                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                    @endif
                </div>
            </div>

            <!-- Students Table -->
            <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 overflow-hidden shadow-xs">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs text-slate-600 dark:text-slate-300">
                        <thead class="bg-slate-50 dark:bg-slate-800/60 text-[11px] font-bold uppercase tracking-wider text-slate-400 border-b border-slate-200 dark:border-slate-800">
                            <tr>
                                <th class="py-3 px-4">{{ __('Student ID') }}</th>
                                <th class="py-3 px-4">{{ __('Student') }}</th>
                                <th class="py-3 px-4">{{ __('Enrolled Classes') }}</th>
                                <th class="py-3 px-4">{{ __('Status') }}</th>
                                <th class="py-3 px-4">{{ __('Registration Date') }}</th>
                                <th class="py-3 px-4 text-right">{{ __('Actions') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800/80">
                            @forelse ($students as $s)
                                <tr class="hover:bg-slate-50/70 dark:hover:bg-slate-800/40 transition-colors">
                                    <td class="py-3 px-4 font-mono font-bold text-brand-600 dark:text-brand-400">
                                        {{ $s->student_code }}
                                    </td>
                                    <td class="py-3 px-4">
                                        <div class="flex items-center gap-3">
                                            @if ($s->photo)
                                                <img src="{{ Storage::url($s->photo->file_path) }}" alt="{{ $s->full_name }}" class="w-8 h-8 rounded-full object-cover border border-slate-200 dark:border-slate-700" />
                                            @else
                                                <div class="w-8 h-8 rounded-full bg-slate-200 dark:bg-slate-700 text-slate-600 dark:text-slate-300 font-bold flex items-center justify-center text-xs">
                                                    {{ strtoupper(substr($s->first_name, 0, 1).substr($s->last_name, 0, 1)) }}
                                                </div>
                                            @endif
                                            <div>
                                                <a href="{{ route('students.profile', $s) }}" class="font-bold text-slate-900 dark:text-white hover:text-brand-600 transition-colors">{{ $s->full_name }}</a>
                                                <div class="text-[11px] text-slate-400">
                                                    {{ $s->age_years }} {{ __('years') }} &bull; {{ ucfirst($s->gender ?: 'N/A') }}
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="py-3 px-4">
                                        <div class="flex flex-wrap gap-1 max-w-xs">
                                            @forelse ($s->classes as $cls)
                                                <span class="inline-block px-2 py-0.5 rounded text-[10px] font-semibold bg-slate-100 dark:bg-slate-800 text-slate-800 dark:text-slate-200 border border-slate-200 dark:border-slate-700">
                                                    {{ $cls->title }}
                                                </span>
                                            @empty
                                                <span class="text-slate-400 italic text-[11px]">{{ __('No classes linked') }}</span>
                                            @endforelse
                                        </div>
                                    </td>
                                    <td class="py-3 px-4">
                                        @php
                                            $resolvedStatus = $s->resolvedStatus();
                                        @endphp
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold border {{ $resolvedStatus->badgeClasses() }}">
                                            {{ $resolvedStatus->label() }}
                                        </span>
                                        @if ($s->status_reason)
                                            <div class="text-[10px] text-slate-400 truncate max-w-[140px] mt-0.5" title="{{ $s->status_reason }}">
                                                {{ $s->status_reason }}
                                            </div>
                                        @endif
                                    </td>
                                    <td class="py-3 px-4 text-slate-400">
                                        <div>{{ $s->registered_at?->format('M d, Y') ?? $s->created_at?->format('M d, Y') }}</div>
                                        <div class="text-[10px]">{{ __('By :name', ['name' => $s->registeredBy?->name ?? 'Admin']) }}</div>
                                    </td>
                                    <td class="py-3 px-4 text-right">
                                        <div class="flex items-center justify-end gap-1.5">
                                            <a
                                                href="{{ route('admin.students.id-card', $s) }}"
                                                target="_blank"
                                                class="px-2 py-1 rounded-lg text-xs font-semibold text-brand-600 hover:text-brand-700 hover:bg-brand-50 dark:text-brand-400 dark:hover:bg-brand-950/50 transition-colors inline-flex items-center gap-1 border border-brand-200 dark:border-brand-800/60"
                                                title="{{ __('Download ID Card (PDF)') }}"
                                            >
                                                <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3" />
                                                </svg>
                                                <span>{{ __('ID Card') }}</span>
                                            </a>
                                            <button
                                                type="button"
                                                wire:click="openReissueModal({{ $s->id }}, 'reissue')"
                                                class="px-2 py-1 rounded-lg text-xs font-semibold text-amber-600 hover:text-amber-700 hover:bg-amber-50 dark:text-amber-400 dark:hover:bg-amber-950/50 transition-colors inline-flex items-center gap-1 border border-amber-200 dark:border-amber-800/60"
                                                title="{{ __('Report Lost & Reissue Card (§7.3, T-7.6)') }}"
                                            >
                                                <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0 3.181 3.183a8.25 8.25 0 0 0 13.803-3.7M4.031 9.865a8.25 8.25 0 0 1 13.803-3.7l3.181 3.182m0-4.991v4.99" />
                                                </svg>
                                                <span>{{ __('Reissue') }}</span>
                                            </button>
                                            @if (! $s->user_id)
                                                <button
                                                    type="button"
                                                    wire:click="openProvisionModal({{ $s->id }})"
                                                    class="px-2 py-1 rounded-lg text-xs font-semibold text-purple-600 hover:text-purple-700 hover:bg-purple-50 dark:text-purple-400 dark:hover:bg-purple-950/50 transition-colors inline-flex items-center gap-1 border border-purple-200 dark:border-purple-800/60"
                                                    title="{{ __('Provision Student Portal Login (§7.2, T-7.8)') }}"
                                                >
                                                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.501 20.118a7.5 7.5 0 0 1 14.998 0A17.933 17.933 0 0 1 12 21.75c-2.676 0-5.216-.584-7.499-1.632Z" />
                                                    </svg>
                                                    <span>{{ __('Login') }}</span>
                                                </button>
                                            @else
                                                <span class="px-2 py-1 rounded-lg text-[10px] font-semibold text-emerald-700 bg-emerald-50 dark:text-emerald-300 dark:bg-emerald-950/60 border border-emerald-200 dark:border-emerald-800/60" title="{{ __('Portal Active: :email', ['email' => $s->user?->email]) }}">
                                                    ✓ {{ __('Active') }}
                                                </span>
                                            @endif
                                            <a
                                                href="{{ route('admin.free-cards.index') }}?student={{ $s->id }}"
                                                class="px-2 py-1 rounded-lg text-xs font-semibold text-emerald-600 hover:text-emerald-700 hover:bg-emerald-50 dark:text-emerald-400 dark:hover:bg-emerald-950/50 transition-colors inline-flex items-center gap-1 border border-emerald-200 dark:border-emerald-800/60"
                                                title="{{ __('Manage Student Free Card (§5.4, T-7.9)') }}"
                                            >
                                                <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z"/>
                                                </svg>
                                                <span>{{ __('Free Card') }}</span>
                                            </a>
                                            @if (! empty($s->resolvedStatus()->allowedTransitions()))
                                                <button
                                                    type="button"
                                                    wire:click="openStatusModal({{ $s->id }})"
                                                    class="px-2 py-1 rounded-lg text-xs font-semibold text-indigo-600 hover:text-indigo-700 hover:bg-indigo-50 dark:text-indigo-400 dark:hover:bg-indigo-950/50 transition-colors inline-flex items-center gap-1 border border-indigo-200 dark:border-indigo-800/60"
                                                    title="{{ __('Change Student Status (§5.3, T-7.10)') }}"
                                                >
                                                    <span>{{ __('Status') }}</span>
                                                </button>
                                            @endif
                                            <button
                                                type="button"
                                                wire:click="viewStudent({{ $s->id }})"
                                                class="px-2.5 py-1.5 rounded-lg text-xs font-semibold text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors"
                                            >
                                                {{ __('View Details') }}
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="py-12 text-center text-slate-400">
                                        <div class="flex flex-col items-center justify-center">
                                            <p class="font-semibold text-slate-600 dark:text-slate-300">{{ __('No students found') }}</p>
                                            <p class="text-xs text-slate-400 mt-0.5">{{ __('No registered students matching the current filter criteria.') }}</p>
                                        </div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if ($students->hasPages())
                    <div class="p-4 border-t border-slate-200 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-900/50">
                        {{ $students->links() }}
                    </div>
                @endif
            </div>
        @endif
    </div>

    <!-- Registration Modal -->
    @if ($showRegistrationModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs overflow-y-auto animate-fadeIn">
            <div class="bg-white dark:bg-slate-900 rounded-3xl border border-slate-200 dark:border-slate-800 shadow-2xl max-w-3xl w-full max-h-[92vh] flex flex-col overflow-hidden">
                <!-- Modal Header -->
                <div class="p-5 border-b border-slate-200 dark:border-slate-800 flex items-center justify-between bg-slate-50/50 dark:bg-slate-800/40">
                    <div>
                        <h3 class="text-lg font-black text-slate-900 dark:text-white tracking-tight">
                            {{ $selectedApplicationId ? __('Complete Registration & Issue Student ID') : __('Direct Student Registration') }}
                        </h3>
                        <p class="text-xs text-slate-400 mt-0.5">
                            {{ __('Allocate institutional student ID, attach student photo, link classes, and set status to Registered (§5.3, §7.3).') }}
                        </p>
                    </div>
                    <button
                        type="button"
                        wire:click="closeRegistrationModal"
                        class="p-2 text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 rounded-xl hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors"
                    >
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <!-- Modal Body -->
                <div class="p-6 overflow-y-auto space-y-6 text-xs">
                    <!-- Student ID Assignment -->
                    <div class="p-4 rounded-2xl bg-brand-50/60 dark:bg-brand-950/30 border border-brand-200 dark:border-brand-800/60">
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                            <div>
                                <label class="block text-[11px] font-bold uppercase tracking-wider text-brand-900 dark:text-brand-300">
                                    {{ __('Allocated Student ID (Configurable & Unique §7.3) *') }}
                                </label>
                                <p class="text-[11px] text-slate-500 mt-0.5">{{ __('Automatically generated according to institution ID sequence rules.') }}</p>
                            </div>
                            <div class="flex items-center gap-2">
                                <input
                                    type="text"
                                    wire:model="student_code"
                                    class="font-mono text-sm font-black text-brand-700 dark:text-brand-300 bg-white dark:bg-slate-900 px-3 py-1.5 rounded-xl border border-brand-300 dark:border-brand-700 focus:ring-2 focus:ring-brand-500/20"
                                />
                                <button
                                    type="button"
                                    wire:click="regenerateStudentId"
                                    class="px-2.5 py-1.5 rounded-xl text-xs font-semibold text-brand-700 dark:text-brand-300 hover:bg-brand-100 dark:hover:bg-brand-900/40 border border-brand-300 dark:border-brand-700 transition-colors"
                                    title="{{ __('Generate fresh ID sequence') }}"
                                >
                                    {{ __('Regenerate') }}
                                </button>
                            </div>
                        </div>
                        @error('student_code')
                            <p class="text-rose-600 dark:text-rose-400 text-[11px] mt-2 font-medium">{{ $message }}</p>
                        @enderror
                    </div>

                    <!-- Personal Details -->
                    <div>
                        <h4 class="text-xs font-bold uppercase tracking-wider text-slate-400 mb-3">{{ __('Personal Information') }}</h4>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label class="block text-slate-600 dark:text-slate-300 font-bold mb-1">{{ __('First Name *') }}</label>
                                <input
                                    type="text"
                                    wire:model="first_name"
                                    class="w-full text-xs rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-slate-900 dark:text-slate-100 p-2.5"
                                />
                                @error('first_name') <p class="text-rose-500 text-[10px] mt-1">{{ $message }}</p> @enderror
                            </div>

                            <div>
                                <label class="block text-slate-600 dark:text-slate-300 font-bold mb-1">{{ __('Last Name *') }}</label>
                                <input
                                    type="text"
                                    wire:model="last_name"
                                    class="w-full text-xs rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-slate-900 dark:text-slate-100 p-2.5"
                                />
                                @error('last_name') <p class="text-rose-500 text-[10px] mt-1">{{ $message }}</p> @enderror
                            </div>

                            <div>
                                <label class="block text-slate-600 dark:text-slate-300 font-bold mb-1">{{ __('Date of Birth *') }}</label>
                                <input
                                    type="date"
                                    wire:model="dob"
                                    class="w-full text-xs rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-slate-900 dark:text-slate-100 p-2.5"
                                />
                                @error('dob') <p class="text-rose-500 text-[10px] mt-1">{{ $message }}</p> @enderror
                            </div>

                            <div>
                                <label class="block text-slate-600 dark:text-slate-300 font-bold mb-1">{{ __('Gender') }}</label>
                                <select
                                    wire:model="gender"
                                    class="w-full text-xs rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-slate-900 dark:text-slate-100 p-2.5"
                                >
                                    <option value="male">{{ __('Male') }}</option>
                                    <option value="female">{{ __('Female') }}</option>
                                    <option value="other">{{ __('Other') }}</option>
                                </select>
                            </div>

                            <div>
                                <label class="block text-slate-600 dark:text-slate-300 font-bold mb-1">{{ __('Student Email') }}</label>
                                <input
                                    type="email"
                                    wire:model="student_email"
                                    class="w-full text-xs rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-slate-900 dark:text-slate-100 p-2.5"
                                />
                            </div>

                            <div>
                                <label class="block text-slate-600 dark:text-slate-300 font-bold mb-1">{{ __('Student Phone') }}</label>
                                <input
                                    type="text"
                                    wire:model="student_phone"
                                    class="w-full text-xs rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-slate-900 dark:text-slate-100 p-2.5"
                                />
                            </div>
                        </div>
                    </div>

                    <!-- Student Photo Upload (§7.3) -->
                    <div>
                        <h4 class="text-xs font-bold uppercase tracking-wider text-slate-400 mb-2">{{ __('Student ID Photo (§7.3)') }}</h4>
                        <p class="text-[11px] text-slate-500 mb-2">{{ __('Upload passport/portrait photo for student identification, kiosk recognition, and printable ID card generation.') }}</p>
                        <div class="flex items-center gap-4">
                            @if ($photo)
                                <img src="{{ $photo->temporaryUrl() }}" alt="Preview" class="w-16 h-16 rounded-2xl object-cover border-2 border-brand-500 shadow-xs" />
                            @else
                                <div class="w-16 h-16 rounded-2xl bg-slate-100 dark:bg-slate-800 border-2 border-dashed border-slate-300 dark:border-slate-700 flex items-center justify-center text-slate-400">
                                    <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M6.827 6.175A2.31 2.31 0 015.186 7.23c-.38.054-.757.112-1.134.175C2.999 7.58 2.25 8.507 2.25 9.574V18a2.25 2.25 0 002.25 2.25h15A2.25 2.25 0 0021.75 18V9.574c0-1.067-.75-1.994-1.802-2.169a47.865 47.865 0 00-1.134-.175 2.31 2.31 0 01-1.64-1.055l-.822-1.316a2.192 2.192 0 00-1.736-1.039 48.774 48.774 0 00-5.232 0 2.192 2.192 0 00-1.736 1.039l-.821 1.316z" />
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 12.75a4.5 4.5 0 11-9 0 4.5 4.5 0 019 0zM18.75 10.5h.008v.008h-.008V10.5z" />
                                    </svg>
                                </div>
                            @endif
                            <div class="flex-1">
                                <input
                                    type="file"
                                    wire:model="photo"
                                    accept="image/*"
                                    class="text-xs text-slate-500 file:mr-3 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-bold file:bg-brand-50 file:text-brand-700 hover:file:bg-brand-100"
                                />
                                <div wire:loading wire:target="photo" class="text-xs text-brand-600 mt-1 font-semibold">
                                    {{ __('Uploading photo...') }}
                                </div>
                                @error('photo') <p class="text-rose-500 text-[10px] mt-1">{{ $message }}</p> @enderror
                            </div>
                        </div>
                    </div>

                    <!-- Linked Classes (§5.3) -->
                    <div>
                        <h4 class="text-xs font-bold uppercase tracking-wider text-slate-400 mb-2">{{ __('Class Enrollment Linkages (§5.3) *') }}</h4>
                        <p class="text-[11px] text-slate-500 mb-2">{{ __('Select the approved classes to link to this student registration.') }}</p>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 max-h-48 overflow-y-auto p-3 rounded-2xl bg-slate-50 dark:bg-slate-800/40 border border-slate-200 dark:border-slate-700">
                            @foreach ($classes as $cls)
                                <label class="flex items-center gap-2 p-2 rounded-xl hover:bg-white dark:hover:bg-slate-800 cursor-pointer transition-colors">
                                    <input
                                        type="checkbox"
                                        value="{{ $cls->id }}"
                                        wire:model="selectedClasses"
                                        class="rounded text-brand-600 focus:ring-brand-500"
                                    />
                                    <span class="font-medium text-slate-800 dark:text-slate-200">{{ $cls->title }}</span>
                                </label>
                            @endforeach
                        </div>
                        @error('selectedClasses') <p class="text-rose-500 text-[10px] mt-1">{{ $message }}</p> @enderror
                    </div>

                    <!-- Free Card Concession Option (§5.4, T-7.9) -->
                    <div class="p-4 rounded-2xl border border-slate-200 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-800/40 space-y-3">
                        <label class="flex items-center gap-2.5 cursor-pointer">
                            <input 
                                type="checkbox" 
                                wire:model.live="grant_free_card" 
                                class="rounded text-brand-600 focus:ring-brand-500" 
                            />
                            <span class="text-xs font-bold text-slate-800 dark:text-slate-200">
                                {{ __('Grant Institutional Free Card (§5.4)') }}
                            </span>
                        </label>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400">
                            {{ __('Register this student with an institutional fee waiver (full 100% or half 50%), bypassing monthly fee gating.') }}
                        </p>

                        @if ($grant_free_card)
                            <div class="pt-2 border-t border-slate-200 dark:border-slate-700 grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                                <div>
                                    <label class="block text-[11px] font-semibold text-slate-600 dark:text-slate-400 mb-1">
                                        {{ __('Concession Type') }}
                                    </label>
                                    <select wire:model.defer="free_card_type" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 text-slate-900 dark:text-white px-3 py-2">
                                        <option value="full">{{ __('Full Waiver (100% Free)') }}</option>
                                        <option value="half">{{ __('Half Concession (50% Fee)') }}</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-[11px] font-semibold text-slate-600 dark:text-slate-400 mb-1">
                                        {{ __('Reason / Category') }}
                                    </label>
                                    <select wire:model.defer="free_card_reason" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 text-slate-900 dark:text-white px-3 py-2">
                                        <option value="Merit scholarship">{{ __('Merit Scholarship') }}</option>
                                        <option value="Financial hardship">{{ __('Financial Hardship Aid') }}</option>
                                        <option value="Sibling concession">{{ __('Sibling Concession') }}</option>
                                        <option value="Staff child concession">{{ __('Staff Child Concession') }}</option>
                                        <option value="Director discretionary grant">{{ __('Director Discretionary Grant') }}</option>
                                    </select>
                                </div>
                                <div class="sm:col-span-2">
                                    <label class="block text-[11px] font-semibold text-slate-600 dark:text-slate-400 mb-1">
                                        {{ __('Scheduled Review Date (§5.4)') }}
                                    </label>
                                    <input type="date" wire:model.defer="free_card_review_on" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 text-slate-900 dark:text-white px-3 py-2" />
                                </div>
                            </div>
                        @endif
                    </div>

                    <!-- Guardian Information -->
                    <div>
                        <h4 class="text-xs font-bold uppercase tracking-wider text-slate-400 mb-3">{{ __('Guardian / Parent Details') }}</h4>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label class="block text-slate-600 dark:text-slate-300 font-bold mb-1">{{ __('Guardian Name *') }}</label>
                                <input
                                    type="text"
                                    wire:model="guardian_name"
                                    class="w-full text-xs rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-slate-900 dark:text-slate-100 p-2.5"
                                />
                                @error('guardian_name') <p class="text-rose-500 text-[10px] mt-1">{{ $message }}</p> @enderror
                            </div>

                            <div>
                                <label class="block text-slate-600 dark:text-slate-300 font-bold mb-1">{{ __('Relationship *') }}</label>
                                <input
                                    type="text"
                                    wire:model="guardian_relationship"
                                    placeholder="father, mother, parent, guardian"
                                    class="w-full text-xs rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-slate-900 dark:text-slate-100 p-2.5"
                                />
                                @error('guardian_relationship') <p class="text-rose-500 text-[10px] mt-1">{{ $message }}</p> @enderror
                            </div>

                            <div>
                                <label class="block text-slate-600 dark:text-slate-300 font-bold mb-1">{{ __('Guardian Phone *') }}</label>
                                <input
                                    type="text"
                                    wire:model="guardian_phone"
                                    class="w-full text-xs rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-slate-900 dark:text-slate-100 p-2.5"
                                />
                                @error('guardian_phone') <p class="text-rose-500 text-[10px] mt-1">{{ $message }}</p> @enderror
                            </div>

                            <div>
                                <label class="block text-slate-600 dark:text-slate-300 font-bold mb-1">{{ __('Guardian Email') }}</label>
                                <input
                                    type="email"
                                    wire:model="guardian_email"
                                    class="w-full text-xs rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-slate-900 dark:text-slate-100 p-2.5"
                                />
                            </div>

                            <div class="sm:col-span-2">
                                <label class="block text-slate-600 dark:text-slate-300 font-bold mb-1">{{ __('Residential Address') }}</label>
                                <textarea
                                    wire:model="guardian_address"
                                    rows="2"
                                    class="w-full text-xs rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-slate-900 dark:text-slate-100 p-2.5"
                                ></textarea>
                            </div>
                        </div>
                    </div>

                    <!-- Emergency & Medical Notes -->
                    <div>
                        <h4 class="text-xs font-bold uppercase tracking-wider text-slate-400 mb-3">{{ __('Emergency Contact & Medical Details') }}</h4>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label class="block text-slate-600 dark:text-slate-300 font-bold mb-1">{{ __('Emergency Contact Name') }}</label>
                                <input
                                    type="text"
                                    wire:model="emergency_contact_name"
                                    class="w-full text-xs rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-slate-900 dark:text-slate-100 p-2.5"
                                />
                            </div>

                            <div>
                                <label class="block text-slate-600 dark:text-slate-300 font-bold mb-1">{{ __('Emergency Contact Phone') }}</label>
                                <input
                                    type="text"
                                    wire:model="emergency_contact_phone"
                                    class="w-full text-xs rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-slate-900 dark:text-slate-100 p-2.5"
                                />
                            </div>

                            <div class="sm:col-span-2">
                                <label class="block text-slate-600 dark:text-slate-300 font-bold mb-1">{{ __('Medical / Accessibility Notes') }}</label>
                                <textarea
                                    wire:model="medical_notes"
                                    rows="2"
                                    class="w-full text-xs rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-slate-900 dark:text-slate-100 p-2.5"
                                ></textarea>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Modal Footer -->
                <div class="p-5 border-t border-slate-200 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-800/40 flex items-center justify-end gap-2">
                    <button
                        type="button"
                        wire:click="closeRegistrationModal"
                        class="px-4 py-2 rounded-xl text-xs font-semibold text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors"
                    >
                        {{ __('Cancel') }}
                    </button>
                    <button
                        type="button"
                        wire:click="registerStudent"
                        class="px-5 py-2 rounded-xl text-xs font-bold text-white bg-brand-600 hover:bg-brand-500 shadow-xs transition-colors inline-flex items-center gap-1.5"
                    >
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5" />
                        </svg>
                        {{ __('Complete Registration & Issue ID') }}
                    </button>
                </div>
            </div>
        </div>
    @endif

    <!-- Student Detail Inspection Modal -->
    @if ($showDetailModal && $viewingStudent)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs overflow-y-auto animate-fadeIn">
            <div class="bg-white dark:bg-slate-900 rounded-3xl border border-slate-200 dark:border-slate-800 shadow-2xl max-w-2xl w-full p-6 space-y-5">
                <div class="flex items-center justify-between border-b border-slate-200 dark:border-slate-800 pb-4">
                    <div class="flex items-center gap-3">
                        @if ($viewingStudent->photo)
                            <img src="{{ Storage::url($viewingStudent->photo->file_path) }}" alt="{{ $viewingStudent->full_name }}" class="w-12 h-12 rounded-2xl object-cover border border-slate-200" />
                        @else
                            <div class="w-12 h-12 rounded-2xl bg-brand-50 text-brand-600 font-bold flex items-center justify-center text-sm">
                                {{ strtoupper(substr($viewingStudent->first_name, 0, 1).substr($viewingStudent->last_name, 0, 1)) }}
                            </div>
                        @endif
                        <div>
                            <h3 class="text-base font-black text-slate-900 dark:text-white">{{ $viewingStudent->full_name }}</h3>
                            <span class="font-mono text-xs font-bold text-brand-600 dark:text-brand-400 bg-brand-50 dark:bg-brand-950/60 px-2.5 py-0.5 rounded-lg border border-brand-200 dark:border-brand-800">
                                {{ $viewingStudent->student_code }}
                            </span>
                        </div>
                    </div>
                    <button
                        type="button"
                        wire:click="closeDetailModal"
                        class="p-2 text-slate-400 hover:text-slate-600 rounded-xl"
                    >
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <div class="grid grid-cols-2 gap-3 text-xs">
                    <div>
                        <span class="text-slate-400 block text-[10px] uppercase font-bold">{{ __('Date of Birth') }}</span>
                        <span class="font-semibold text-slate-800 dark:text-slate-200">{{ $viewingStudent->dob?->format('M d, Y') }} ({{ $viewingStudent->age_years }} {{ __('years') }})</span>
                    </div>
                    <div>
                        <span class="text-slate-400 block text-[10px] uppercase font-bold">{{ __('Gender') }}</span>
                        <span class="font-semibold text-slate-800 dark:text-slate-200">{{ ucfirst((string)$viewingStudent->gender) }}</span>
                    </div>
                    <div>
                        <span class="text-slate-400 block text-[10px] uppercase font-bold">{{ __('Registered By') }}</span>
                        <span class="font-semibold text-slate-800 dark:text-slate-200">{{ $viewingStudent->registeredBy?->name ?? 'Admin' }}</span>
                    </div>
                    <div>
                        <span class="text-slate-400 block text-[10px] uppercase font-bold">{{ __('Registration Date') }}</span>
                        <span class="font-semibold text-slate-800 dark:text-slate-200">{{ $viewingStudent->registered_at?->format('M d, Y h:i A') }}</span>
                    </div>
                    <div class="col-span-2">
                        <span class="text-slate-400 block text-[10px] uppercase font-bold mb-1">{{ __('Enrolled Classes') }}</span>
                        <div class="flex flex-wrap gap-1.5">
                            @foreach ($viewingStudent->classes as $c)
                                <span class="px-2.5 py-1 rounded-lg text-xs font-semibold bg-brand-50 text-brand-700 dark:bg-brand-950 dark:text-brand-300 border border-brand-200 dark:border-brand-800">
                                    {{ $c->title }}
                                </span>
                            @endforeach
                        </div>
                    </div>
                    @if ($viewingStudent->medical_notes)
                        <div class="col-span-2">
                            <span class="text-slate-400 block text-[10px] uppercase font-bold">{{ __('Medical Notes') }}</span>
                            <span class="text-rose-600 dark:text-rose-400 font-medium">{{ $viewingStudent->medical_notes }}</span>
                        </div>
                    @endif

                    <!-- Student QR Code & Token Details (§7.3) -->
                    <div class="col-span-2 p-3.5 rounded-2xl bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-700/80">
                        <div class="flex items-center justify-between gap-4">
                            <div>
                                <span class="text-slate-400 block text-[10px] uppercase font-bold mb-1">{{ __('Attendance QR Pass (§7.3)') }}</span>
                                @if ($viewingStudent->activeToken)
                                    <div class="flex items-center gap-2">
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300">
                                            {{ __('Active Card v:v', ['v' => $viewingStudent->activeToken->version]) }}
                                        </span>
                                        <span class="text-[11px] text-slate-400">
                                            {{ __('Issued: :date', ['date' => $viewingStudent->activeToken->issued_at->format('M d, Y')]) }}
                                        </span>
                                    </div>
                                    <p class="text-[10px] text-slate-400 mt-1">{{ __('Opaque token stored hashed with SHA-256. Encoded with format :prefix', ['prefix' => $viewingStudent->activeToken->prefix]) }}</p>
                                @else
                                    <span class="text-amber-600 text-xs font-semibold">{{ __('No active QR card issued') }}</span>
                                @endif

                                <div class="flex items-center gap-2 mt-3 flex-wrap">
                                    <a
                                        href="{{ route('admin.students.id-card', $viewingStudent) }}"
                                        target="_blank"
                                        class="px-2.5 py-1.5 rounded-lg text-xs font-semibold text-brand-600 bg-brand-50 hover:bg-brand-100 dark:text-brand-300 dark:bg-brand-950/80 border border-brand-200 dark:border-brand-800 transition-colors inline-flex items-center gap-1.5"
                                    >
                                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3" />
                                        </svg>
                                        <span>{{ __('Download Card PDF') }}</span>
                                    </a>
                                    <a
                                        href="{{ route('admin.students.id-card', ['student' => $viewingStudent, 'format' => 'sheet', 'stream' => 1]) }}"
                                        target="_blank"
                                        class="px-2.5 py-1.5 rounded-lg text-xs font-semibold text-slate-700 bg-white hover:bg-slate-50 dark:text-slate-200 dark:bg-slate-700 dark:hover:bg-slate-600 border border-slate-200 dark:border-slate-600 transition-colors inline-flex items-center gap-1.5"
                                    >
                                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M6.72 13.829c-.24-1.076-.641-2.115-1.18-3.088a9.96 9.96 0 0 1 12.92 0 10.02 10.02 0 0 1-1.18 3.088m-6.42 2.671H9a3 3 0 0 1-3-3v-1.5m6.42 4.5h2.16m-2.16 0V18m0 0a3 3 0 0 0 3-3v-1.5m-6 4.5a3 3 0 0 1-3-3m9 3a3 3 0 0 0 3-3m-6-13.5v2.25m-3.75 3.75-1.591-1.591m12.682 0-1.591 1.591" />
                                        </svg>
                                        <span>{{ __('Print Badge Sheet (A4)') }}</span>
                                    </a>
                                    <button
                                        type="button"
                                        wire:click="openReissueModal({{ $viewingStudent->id }}, 'reissue')"
                                        class="px-2.5 py-1.5 rounded-lg text-xs font-semibold text-amber-700 bg-amber-50 hover:bg-amber-100 dark:text-amber-300 dark:bg-amber-950/80 border border-amber-200 dark:border-amber-800 transition-colors inline-flex items-center gap-1.5"
                                    >
                                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0 3.181 3.183a8.25 8.25 0 0 0 13.803-3.7M4.031 9.865a8.25 8.25 0 0 1 13.803-3.7l3.181 3.182m0-4.991v4.99" />
                                        </svg>
                                        <span>{{ __('Report Lost & Reissue (§7.3)') }}</span>
                                    </button>
                                    @if ($viewingStudent->activeToken)
                                        <button
                                            type="button"
                                            wire:click="openReissueModal({{ $viewingStudent->id }}, 'revoke')"
                                            class="px-2.5 py-1.5 rounded-lg text-xs font-semibold text-rose-600 bg-rose-50 hover:bg-rose-100 dark:text-rose-300 dark:bg-rose-950/80 border border-rose-200 dark:border-rose-800 transition-colors inline-flex items-center gap-1.5"
                                        >
                                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M18.364 18.364A9 9 0 0 0 5.636 5.636m12.728 12.728A9 9 0 0 1 5.636 5.636m12.728 12.728L5.636 5.636" />
                                            </svg>
                                            <span>{{ __('Revoke Card') }}</span>
                                        </button>
                                    @endif
                                </div>
                            </div>

                            @if ($viewingStudent->activeToken && $viewingStudent->activeToken->qr_svg)
                                <div class="w-20 h-20 bg-white p-1 rounded-xl border border-slate-200 shadow-2xs shrink-0 flex items-center justify-center">
                                    {!! $viewingStudent->activeToken->qr_svg !!}
                                </div>
                            @endif
                        </div>
                    </div>

                    <!-- Card & Token History Trail (§7.3, T-7.6) -->
                    <div class="col-span-2 mt-2">
                        <div class="flex items-center justify-between mb-2">
                            <h4 class="text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                {{ __('ID Card & Token History (§7.3)') }}
                            </h4>
                            <span class="text-[11px] text-slate-400">
                                {{ __('Total cards issued: :count', ['count' => $viewingStudent->tokens->count()]) }}
                            </span>
                        </div>
                        <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl overflow-hidden shadow-2xs">
                            <table class="w-full text-left text-xs">
                                <thead class="bg-slate-50 dark:bg-slate-800 text-[10px] uppercase font-bold text-slate-400 border-b border-slate-200 dark:border-slate-800">
                                    <tr>
                                        <th class="py-2 px-3">{{ __('Version') }}</th>
                                        <th class="py-2 px-3">{{ __('Status') }}</th>
                                        <th class="py-2 px-3">{{ __('Issued') }}</th>
                                        <th class="py-2 px-3">{{ __('Revocation / History') }}</th>
                                        <th class="py-2 px-3 text-right">{{ __('Last Scan') }}</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 dark:divide-slate-800 text-[11px]">
                                    @forelse ($viewingStudent->tokens as $tok)
                                        <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/50">
                                            <td class="py-2 px-3 font-mono font-bold text-slate-900 dark:text-white">
                                                v{{ $tok->version }}
                                            </td>
                                            <td class="py-2 px-3">
                                                @if ($tok->is_active)
                                                    <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-bold bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300">
                                                        {{ __('Active') }}
                                                    </span>
                                                @else
                                                    <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-semibold bg-rose-100 text-rose-800 dark:bg-rose-950 dark:text-rose-300">
                                                        {{ __('Revoked') }}
                                                    </span>
                                                @endif
                                            </td>
                                            <td class="py-2 px-3 text-slate-600 dark:text-slate-300">
                                                <div>{{ $tok->issued_at->format('M d, Y H:i') }}</div>
                                                <div class="text-[10px] text-slate-400">{{ __('By :name', ['name' => $tok->issuedBy?->name ?? 'System']) }}</div>
                                            </td>
                                            <td class="py-2 px-3 text-slate-500">
                                                @if ($tok->revoked_at)
                                                    <div class="text-rose-600 dark:text-rose-400 font-medium">{{ $tok->revocation_reason ?: __('Revoked') }}</div>
                                                    <div class="text-[10px] text-slate-400">{{ $tok->revoked_at->format('M d, Y H:i') }} &bull; {{ __('By :name', ['name' => $tok->revokedBy?->name ?? 'Admin']) }}</div>
                                                @else
                                                    <span class="text-slate-400 italic">{{ __('Current Active Card') }}</span>
                                                @endif
                                            </td>
                                            <td class="py-2 px-3 text-right text-slate-400 font-mono text-[10px]">
                                                {{ $tok->last_scanned_at ? $tok->last_scanned_at->format('M d, H:i') : __('Never') }}
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="5" class="py-3 px-3 text-center text-slate-400 italic">
                                                {{ __('No cards on record.') }}
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="flex items-center justify-between pt-2">
                    <a
                        href="{{ route('students.profile', $viewingStudent) }}"
                        class="px-3.5 py-2 rounded-xl text-xs font-bold text-brand-600 hover:text-brand-700 bg-brand-50 hover:bg-brand-100 dark:text-brand-300 dark:bg-brand-950/80 transition-colors inline-flex items-center gap-1.5"
                    >
                        <span>{{ __('Open Full Profile & Records') }}</span>
                        <span>&rarr;</span>
                    </a>
                    <button
                        type="button"
                        wire:click="closeDetailModal"
                        class="px-4 py-2 rounded-xl text-xs font-semibold text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800"
                    >
                        {{ __('Close') }}
                    </button>
                </div>
            </div>
        </div>
    @endif

    <!-- Reissue / Revoke Lost Card Modal (§7.3, T-7.6) -->
    @if ($showReissueModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs">
            <div class="bg-white dark:bg-slate-900 rounded-3xl max-w-md w-full p-6 shadow-2xl border border-slate-200 dark:border-slate-800">
                <div class="flex items-center justify-between pb-4 border-b border-slate-100 dark:border-slate-800">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-2xl flex items-center justify-center {{ $reissueAction === 'revoke' ? 'bg-rose-100 text-rose-600 dark:bg-rose-950 dark:text-rose-400' : 'bg-amber-100 text-amber-600 dark:bg-amber-950 dark:text-amber-400' }}">
                            <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                @if ($reissueAction === 'revoke')
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M18.364 18.364A9 9 0 0 0 5.636 5.636m12.728 12.728A9 9 0 0 1 5.636 5.636m12.728 12.728L5.636 5.636" />
                                @else
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0 3.181 3.183a8.25 8.25 0 0 0 13.803-3.7M4.031 9.865a8.25 8.25 0 0 1 13.803-3.7l3.181 3.182m0-4.991v4.99" />
                                @endif
                            </svg>
                        </div>
                        <div>
                            <h3 class="text-base font-bold text-slate-900 dark:text-white">
                                {{ $reissueAction === 'revoke' ? __('Revoke Student Card (§7.3)') : __('Report Lost & Reissue Card (§7.3)') }}
                            </h3>
                            <p class="text-xs text-slate-400">
                                {{ __('Student ID and QR token security management') }}
                            </p>
                        </div>
                    </div>
                    <button type="button" wire:click="closeReissueModal" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <form wire:submit.prevent="confirmReissue">
                    <div class="py-4 space-y-4">
                        <div class="p-3.5 rounded-2xl {{ $reissueAction === 'revoke' ? 'bg-rose-50 text-rose-800 border border-rose-200 dark:bg-rose-950/60 dark:text-rose-200 dark:border-rose-900' : 'bg-amber-50 text-amber-900 border border-amber-200 dark:bg-amber-950/60 dark:text-amber-200 dark:border-amber-900' }} text-xs leading-relaxed">
                            @if ($reissueAction === 'revoke')
                                <strong>{{ __('Warning:') }}</strong> {{ __('The student’s currently active QR code will immediately stop working at all attendance gates and kiosks. No replacement card will be issued until reissued.') }}
                            @else
                                <strong>{{ __('Immediate Deactivation:') }}</strong> {{ __('The student’s current card will be immediately revoked. A brand-new unguessable token and QR code (next version sequence) will be issued.') }}
                            @endif
                        </div>

                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-slate-500 mb-1">
                                {{ __('Reason for Action') }} <span class="text-rose-500">*</span>
                            </label>
                            <select wire:model.defer="reissueReason" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2.5 mb-2 focus:ring-brand-500">
                                <option value="Reported lost by student / guardian">{{ __('Reported lost by student / guardian') }}</option>
                                <option value="Card stolen / security incident">{{ __('Card stolen / security incident') }}</option>
                                <option value="Card physically damaged / unreadable">{{ __('Card physically damaged / unreadable') }}</option>
                                <option value="Card returned upon program withdrawal">{{ __('Card returned upon program withdrawal') }}</option>
                                <option value="Administrative card replacement">{{ __('Administrative card replacement') }}</option>
                            </select>
                            <input
                                type="text"
                                wire:model.defer="reissueReason"
                                placeholder="{{ __('Or enter custom reason...') }}"
                                class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2 focus:ring-brand-500"
                            />
                            @error('reissueReason')
                                <p class="text-[11px] text-rose-500 mt-1">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                    <div class="flex items-center justify-end gap-3 pt-4 border-t border-slate-100 dark:border-slate-800">
                        <button
                            type="button"
                            wire:click="closeReissueModal"
                            class="px-4 py-2 rounded-xl text-xs font-semibold text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800 transition-colors"
                        >
                            {{ __('Cancel') }}
                        </button>
                        <button
                            type="submit"
                            class="px-5 py-2 rounded-xl text-xs font-bold text-white shadow-sm transition-all {{ $reissueAction === 'revoke' ? 'bg-rose-600 hover:bg-rose-700' : 'bg-amber-600 hover:bg-amber-700' }}"
                        >
                            {{ $reissueAction === 'revoke' ? __('Confirm Revocation') : __('Confirm & Reissue New Card') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    <!-- Provision Student Portal Login Modal (§7.2, T-7.8) -->
    @if ($showProvisionModal)
        <div class="fixed inset-0 z-50 overflow-y-auto" aria-labelledby="modal-title" role="dialog" aria-modal="true">
            <div class="flex items-center justify-center min-h-screen px-4 pt-4 pb-20 text-center sm:p-0">
                <div wire:click="closeProvisionModal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-xs transition-opacity"></div>
                <form wire:submit.prevent="confirmProvisionLogin" class="relative inline-block w-full max-w-md p-6 overflow-hidden text-left align-middle transition-all transform bg-white dark:bg-slate-900 rounded-2xl shadow-xl border border-slate-200 dark:border-slate-800 space-y-4">
                    <div class="flex items-center justify-between pb-3 border-b border-slate-100 dark:border-slate-800">
                        <h3 class="text-base font-bold text-slate-900 dark:text-white">
                            {{ __('Provision Student Portal Login') }}
                        </h3>
                        <button type="button" wire:click="closeProvisionModal" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200">
                            ✕
                        </button>
                    </div>

                    <p class="text-xs text-slate-500 dark:text-slate-400">
                        {{ __('Create student login credentials to grant access to the Student Dashboard, Digital QR Pass, Coursework, and Quizzes (§7.2).') }}
                    </p>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                            {{ __('Login Email Address') }} <span class="text-rose-500">*</span>
                        </label>
                        <input
                            type="email"
                            wire:model.defer="provisionEmail"
                            class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2.5 focus:ring-brand-500"
                            required
                        />
                        @error('provisionEmail')
                            <p class="text-[11px] text-rose-500 mt-1">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                            {{ __('Password') }} <span class="text-rose-500">*</span>
                        </label>
                        <input
                            type="text"
                            wire:model.defer="provisionPassword"
                            class="w-full text-xs font-mono rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2.5 focus:ring-brand-500"
                            required
                        />
                        <p class="text-[10px] text-slate-400 mt-0.5">{{ __('Share these credentials with the student.') }}</p>
                        @error('provisionPassword')
                            <p class="text-[11px] text-rose-500 mt-1">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="flex items-center justify-end gap-3 pt-4 border-t border-slate-100 dark:border-slate-800">
                        <button
                            type="button"
                            wire:click="closeProvisionModal"
                            class="px-4 py-2 rounded-xl text-xs font-semibold text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800 transition-colors"
                        >
                            {{ __('Cancel') }}
                        </button>
                        <button
                            type="submit"
                            class="px-5 py-2 rounded-xl text-xs font-bold text-white bg-purple-600 hover:bg-purple-700 shadow-sm transition-all"
                        >
                            {{ __('Provision & Activate Account') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    <!-- Student Status Machine Transition Modal (§5.3, T-7.10) -->
    @if ($showStatusModal && $statusTargetStudent)
        <div class="fixed inset-0 z-50 overflow-y-auto" aria-labelledby="status-modal-title" role="dialog" aria-modal="true">
            <div class="flex items-center justify-center min-h-screen px-4 pt-4 pb-20 text-center sm:p-0">
                <div wire:click="closeStatusModal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-xs transition-opacity"></div>
                <form wire:submit.prevent="confirmStatusChange" class="relative inline-block w-full max-w-md p-6 overflow-hidden text-left align-middle transition-all transform bg-white dark:bg-slate-900 rounded-2xl shadow-xl border border-slate-200 dark:border-slate-800 space-y-4">
                    <div class="flex items-center justify-between pb-3 border-b border-slate-100 dark:border-slate-800">
                        <div>
                            <h3 class="text-base font-bold text-slate-900 dark:text-white">
                                {{ __('Transition Student Status (§5.3)') }}
                            </h3>
                            <p class="text-[11px] font-mono text-slate-400">
                                {{ $statusTargetStudent->full_name }} ({{ $statusTargetStudent->student_code }})
                            </p>
                        </div>
                        <button type="button" wire:click="closeStatusModal" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200">
                            ✕
                        </button>
                    </div>

                    <div class="p-3 rounded-xl bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700 text-xs flex items-center justify-between">
                        <span class="font-semibold text-slate-500">{{ __('Current Status') }}:</span>
                        <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold border {{ $statusTargetStudent->resolvedStatus()->badgeClasses() }}">
                            {{ $statusTargetStudent->resolvedStatus()->label() }}
                        </span>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                            {{ __('Target Status (§5.3)') }} <span class="text-rose-500">*</span>
                        </label>
                        <select wire:model.live="statusTarget" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2.5 focus:ring-brand-500">
                            @foreach ($statusTargetStudent->resolvedStatus()->allowedTransitions() as $option)
                                <option value="{{ $option->value }}">{{ $option->label() }}</option>
                            @endforeach
                        </select>
                        @error('statusTarget')
                            <p class="text-[11px] text-rose-500 mt-1">{{ $message }}</p>
                        @enderror
                    </div>

                    @if ($statusTarget === 'left')
                        <div class="p-3.5 rounded-xl bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800 text-xs text-rose-800 dark:text-rose-300 space-y-1">
                            <p class="font-bold">{{ __('Permanent Terminal State Warning:') }}</p>
                            <p>{{ __('Marking a student as Left closes all active class enrollments, revokes active Free Cards, and permanently deactivates their attendance QR pass and portal login.') }}</p>
                        </div>
                    @elseif ($statusTarget === 'suspended')
                        <div class="p-3.5 rounded-xl bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800 text-xs text-amber-800 dark:text-amber-300 space-y-1">
                            <p class="font-bold">{{ __('Suspension Notice:') }}</p>
                            <p>{{ __('Portal logins and QR attendance scans will be temporarily blocked until an administrator reactivates the student.') }}</p>
                        </div>
                    @endif

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                            {{ __('Audit Reason / Justification') }} <span class="text-rose-500">*</span>
                        </label>
                        <textarea
                            wire:model.defer="statusReason"
                            rows="3"
                            placeholder="{{ __('Enter detailed reason for audit log and parent/student notification...') }}"
                            class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2 focus:ring-brand-500"
                            required
                        ></textarea>
                        @error('statusReason')
                            <p class="text-[11px] text-rose-500 mt-1">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="flex items-center justify-end gap-3 pt-4 border-t border-slate-100 dark:border-slate-800">
                        <button
                            type="button"
                            wire:click="closeStatusModal"
                            class="px-4 py-2 rounded-xl text-xs font-semibold text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800 transition-colors"
                        >
                            {{ __('Cancel') }}
                        </button>
                        <button
                            type="submit"
                            class="px-5 py-2 rounded-xl text-xs font-bold text-white shadow-sm transition-all {{ $statusTarget === 'left' ? 'bg-rose-600 hover:bg-rose-700' : ($statusTarget === 'suspended' ? 'bg-amber-600 hover:bg-amber-700' : 'bg-emerald-600 hover:bg-emerald-700') }}"
                        >
                            {{ __('Confirm Status Transition') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
