<div>
    <x-slot name="header">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <h1 class="text-2xl font-black text-slate-900 dark:text-white tracking-tight">
                    {{ __('Class Applications Queue') }}
                </h1>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
                    {{ __('Review admission applications, inspect student details, and approve or reject admissions with formal feedback (§5.3)') }}
                </p>
            </div>
            <div class="flex items-center gap-2">
                <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold bg-amber-50 dark:bg-amber-950/60 text-amber-700 dark:text-amber-300 border border-amber-200 dark:border-amber-800">
                    <span class="w-2 h-2 rounded-full bg-amber-500 animate-pulse"></span>
                    {{ __(':count Pending Review', ['count' => $pendingCount]) }}
                </span>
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

        <!-- Metrics Overview Cards -->
        <div class="grid grid-cols-2 sm:grid-cols-5 gap-3">
            <button type="button" wire:click="$set('statusFilter', 'applied')" class="text-left p-4 rounded-2xl border transition-all {{ $statusFilter === 'applied' ? 'border-amber-500 bg-amber-50/40 dark:bg-amber-950/20 shadow-xs' : 'border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 hover:border-slate-300' }}">
                <p class="text-[11px] font-bold text-amber-600 dark:text-amber-400 uppercase tracking-wider">{{ __('Pending Review') }}</p>
                <p class="text-2xl font-black text-slate-900 dark:text-white mt-1">{{ $pendingCount }}</p>
                <p class="text-[10px] text-slate-400 mt-0.5">{{ __('Awaiting decision') }}</p>
            </button>

            <button type="button" wire:click="$set('statusFilter', 'lecturer_approved')" class="text-left p-4 rounded-2xl border transition-all {{ $statusFilter === 'lecturer_approved' ? 'border-blue-500 bg-blue-50/40 dark:bg-blue-950/20 shadow-xs' : 'border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 hover:border-slate-300' }}">
                <p class="text-[11px] font-bold text-blue-600 dark:text-blue-400 uppercase tracking-wider">{{ __('Approved') }}</p>
                <p class="text-2xl font-black text-slate-900 dark:text-white mt-1">{{ $approvedCount }}</p>
                <p class="text-[10px] text-slate-400 mt-0.5">{{ __('Queued for ID issuing') }}</p>
            </button>

            <button type="button" wire:click="$set('statusFilter', 'rejected')" class="text-left p-4 rounded-2xl border transition-all {{ $statusFilter === 'rejected' ? 'border-rose-500 bg-rose-50/40 dark:bg-rose-950/20 shadow-xs' : 'border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 hover:border-slate-300' }}">
                <p class="text-[11px] font-bold text-rose-600 dark:text-rose-400 uppercase tracking-wider">{{ __('Rejected') }}</p>
                <p class="text-2xl font-black text-slate-900 dark:text-white mt-1">{{ $rejectedCount }}</p>
                <p class="text-[10px] text-slate-400 mt-0.5">{{ __('With logged reason') }}</p>
            </button>

            <button type="button" wire:click="$set('statusFilter', 'registered')" class="text-left p-4 rounded-2xl border transition-all {{ $statusFilter === 'registered' ? 'border-emerald-500 bg-emerald-50/40 dark:bg-emerald-950/20 shadow-xs' : 'border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 hover:border-slate-300' }}">
                <p class="text-[11px] font-bold text-emerald-600 dark:text-emerald-400 uppercase tracking-wider">{{ __('Registered') }}</p>
                <p class="text-2xl font-black text-slate-900 dark:text-white mt-1">{{ $registeredCount }}</p>
                <p class="text-[10px] text-slate-400 mt-0.5">{{ __('ID card issued (§7.3)') }}</p>
            </button>

            <button type="button" wire:click="$set('statusFilter', 'all')" class="text-left p-4 rounded-2xl border transition-all col-span-2 sm:col-span-1 {{ $statusFilter === 'all' ? 'border-brand-500 bg-brand-50/40 dark:bg-brand-950/20 shadow-xs' : 'border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 hover:border-slate-300' }}">
                <p class="text-[11px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">{{ __('Total Intake') }}</p>
                <p class="text-2xl font-black text-slate-900 dark:text-white mt-1">{{ $totalCount }}</p>
                <p class="text-[10px] text-slate-400 mt-0.5">{{ __('All applications') }}</p>
            </button>
        </div>

        <!-- Filters & Search Bar -->
        <div class="bg-white dark:bg-slate-900 p-4 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-xs flex flex-col md:flex-row items-stretch md:items-center justify-between gap-3">
            <div class="flex-1 relative">
                <svg class="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z" />
                </svg>
                <input
                    type="text"
                    wire:model.live.debounce.300ms="search"
                    placeholder="{{ __('Search by student name, application reference, guardian, email or phone...') }}"
                    class="w-full pl-10 pr-4 py-2 text-xs rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-slate-900 dark:text-slate-100 placeholder-slate-400 focus:bg-white dark:focus:bg-slate-900 focus:ring-2 focus:ring-brand-500/20 focus:border-brand-500 transition-colors"
                />
            </div>

            <div class="flex items-center gap-2 flex-wrap sm:flex-nowrap">
                <!-- Class Filter -->
                <select
                    wire:model.live="classFilter"
                    class="text-xs rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-slate-800 dark:text-slate-200 py-2 px-3 focus:ring-2 focus:ring-brand-500/20 focus:border-brand-500 transition-colors"
                >
                    <option value="">{{ __('All Classes') }}</option>
                    @foreach ($accessibleClasses as $class)
                        <option value="{{ $class->id }}">{{ $class->title }}</option>
                    @endforeach
                </select>

                <!-- Status Filter -->
                <select
                    wire:model.live="statusFilter"
                    class="text-xs rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-slate-800 dark:text-slate-200 py-2 px-3 focus:ring-2 focus:ring-brand-500/20 focus:border-brand-500 transition-colors"
                >
                    <option value="applied">{{ __('Status: Applied (Pending)') }}</option>
                    <option value="lecturer_approved">{{ __('Status: Approved') }}</option>
                    <option value="rejected">{{ __('Status: Rejected') }}</option>
                    <option value="registered">{{ __('Status: Registered') }}</option>
                    <option value="all">{{ __('Status: All Applications') }}</option>
                </select>

                @if ($search !== '' || $classFilter !== null || $statusFilter !== 'applied')
                    <button
                        type="button"
                        wire:click="$set('search', ''); $set('classFilter', null); $set('statusFilter', 'applied');"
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

        <!-- Applications Table -->
        <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 overflow-hidden shadow-xs">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs text-slate-600 dark:text-slate-300">
                    <thead class="bg-slate-50 dark:bg-slate-800/60 text-[11px] font-bold uppercase tracking-wider text-slate-400 border-b border-slate-200 dark:border-slate-800">
                        <tr>
                            <th class="py-3 px-4">{{ __('Application Ref') }}</th>
                            <th class="py-3 px-4">{{ __('Prospective Student') }}</th>
                            <th class="py-3 px-4">{{ __('Target Class') }}</th>
                            <th class="py-3 px-4">{{ __('Guardian Details') }}</th>
                            <th class="py-3 px-4">{{ __('Status') }}</th>
                            <th class="py-3 px-4">{{ __('Applied Date') }}</th>
                            <th class="py-3 px-4 text-right">{{ __('Actions') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800/80">
                        @forelse ($applications as $app)
                            <tr class="hover:bg-slate-50/70 dark:hover:bg-slate-800/40 transition-colors">
                                <td class="py-3 px-4 font-mono font-bold text-slate-900 dark:text-white">
                                    <div class="flex items-center gap-1.5">
                                        <span>{{ $app->application_number }}</span>
                                    </div>
                                </td>
                                <td class="py-3 px-4">
                                    <div class="font-bold text-slate-900 dark:text-white">{{ $app->student_full_name }}</div>
                                    <div class="text-[11px] text-slate-400">
                                        {{ $app->student_dob ? $app->student_dob->format('M d, Y') : __('DoB N/A') }}
                                        @if ($app->student_gender)
                                            &bull; {{ ucfirst($app->student_gender) }}
                                        @endif
                                    </div>
                                    @if ($app->student_phone)
                                        <div class="text-[11px] text-slate-400">{{ $app->student_phone }}</div>
                                    @endif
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
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-bold border {{ $app->status->badgeClasses() }}">
                                        {{ $app->status->label() }}
                                    </span>
                                    @if ($app->isRejected() && $app->decision_reason)
                                        <div class="text-[10px] text-rose-500 mt-0.5 truncate max-w-[140px]" title="{{ $app->decision_reason }}">
                                            {{ __('Reason: :r', ['r' => $app->decision_reason]) }}
                                        </div>
                                    @endif
                                </td>
                                <td class="py-3 px-4 text-slate-400">
                                    {{ $app->created_at?->format('M d, Y') }}
                                    <div class="text-[10px]">{{ $app->created_at?->diffForHumans() }}</div>
                                </td>
                                <td class="py-3 px-4 text-right whitespace-nowrap">
                                    <div class="flex items-center justify-end gap-1.5">
                                        <!-- View Dossier -->
                                        <button
                                            type="button"
                                            wire:click="viewApplication({{ $app->id }})"
                                            class="px-2.5 py-1.5 rounded-lg text-xs font-semibold text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors"
                                            title="{{ __('View complete student dossier') }}"
                                        >
                                            {{ __('Review') }}
                                        </button>

                                        @if ($app->isApplied())
                                            <!-- Quick Approve Button -->
                                            <button
                                                type="button"
                                                wire:click="openApproveModal({{ $app->id }})"
                                                class="px-2.5 py-1.5 rounded-lg text-xs font-bold text-emerald-700 dark:text-emerald-300 bg-emerald-50 dark:bg-emerald-950/60 hover:bg-emerald-100 dark:hover:bg-emerald-900/60 border border-emerald-200 dark:border-emerald-800 transition-colors"
                                                title="{{ __('Approve application') }}"
                                            >
                                                {{ __('Approve') }}
                                            </button>

                                            <!-- Quick Reject Button -->
                                            <button
                                                type="button"
                                                wire:click="openRejectModal({{ $app->id }})"
                                                class="px-2.5 py-1.5 rounded-lg text-xs font-bold text-rose-700 dark:text-rose-300 bg-rose-50 dark:bg-rose-950/60 hover:bg-rose-100 dark:hover:bg-rose-900/60 border border-rose-200 dark:border-rose-800 transition-colors"
                                                title="{{ __('Reject application with reason') }}"
                                            >
                                                {{ __('Reject') }}
                                            </button>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="py-12 text-center text-slate-400">
                                    <div class="flex flex-col items-center justify-center">
                                        <svg class="w-10 h-10 text-slate-300 dark:text-slate-600 mb-2" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z" />
                                        </svg>
                                        <p class="font-semibold text-slate-600 dark:text-slate-300">{{ __('No applications found') }}</p>
                                        <p class="text-xs text-slate-400 mt-0.5">{{ __('No records matching your search query or selected status filter.') }}</p>
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($applications->hasPages())
                <div class="p-4 border-t border-slate-200 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-900/50">
                    {{ $applications->links() }}
                </div>
            @endif
        </div>
    </div>

    <!-- Review Dossier Modal -->
    @if ($showDetailModal && $selectedApplication)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs overflow-y-auto animate-fadeIn">
            <div class="bg-white dark:bg-slate-900 rounded-3xl border border-slate-200 dark:border-slate-800 shadow-2xl max-w-2xl w-full max-h-[90vh] flex flex-col overflow-hidden">
                <!-- Modal Header -->
                <div class="p-5 border-b border-slate-200 dark:border-slate-800 flex items-center justify-between bg-slate-50/50 dark:bg-slate-800/40">
                    <div>
                        <div class="flex items-center gap-2">
                            <h3 class="text-lg font-black text-slate-900 dark:text-white tracking-tight">
                                {{ __('Application Dossier') }}
                            </h3>
                            <span class="font-mono text-xs font-bold text-brand-600 dark:text-brand-400 bg-brand-50 dark:bg-brand-950/60 px-2.5 py-0.5 rounded-lg border border-brand-200 dark:border-brand-800">
                                {{ $selectedApplication->application_number }}
                            </span>
                        </div>
                        <p class="text-xs text-slate-400 mt-0.5">
                            {{ __('Submitted on :date (:rel)', [
                                'date' => $selectedApplication->created_at?->format('F d, Y - h:i A'),
                                'rel' => $selectedApplication->created_at?->diffForHumans(),
                            ]) }}
                        </p>
                    </div>
                    <button
                        type="button"
                        wire:click="closeDetailModal"
                        class="p-2 text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 rounded-xl hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors"
                    >
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <!-- Modal Body -->
                <div class="p-6 overflow-y-auto space-y-6 text-xs">
                    <!-- Status Header Banner -->
                    <div class="p-4 rounded-2xl border flex items-center justify-between {{ $selectedApplication->status->badgeClasses() }}">
                        <div>
                            <span class="text-[10px] font-bold uppercase tracking-wider block opacity-75">{{ __('Current Admission Status') }}</span>
                            <span class="text-sm font-black">{{ $selectedApplication->status->label() }}</span>
                        </div>
                        @if ($selectedApplication->decidedBy)
                            <div class="text-right text-[11px]">
                                <span class="opacity-75 block">{{ __('Decided by :name', ['name' => $selectedApplication->decidedBy->name]) }}</span>
                                <span>{{ $selectedApplication->decided_at?->format('M d, Y h:i A') }}</span>
                            </div>
                        @endif
                    </div>

                    @if ($selectedApplication->decision_reason)
                        <div class="p-4 rounded-2xl bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700">
                            <p class="text-[10px] font-bold uppercase text-slate-400 mb-1">{{ __('Decision Reason / Review Remarks') }}</p>
                            <p class="text-xs text-slate-800 dark:text-slate-200 italic">"{{ $selectedApplication->decision_reason }}"</p>
                        </div>
                    @endif

                    <!-- Student Personal Details -->
                    <div>
                        <h4 class="text-xs font-bold uppercase tracking-wider text-slate-400 mb-3 flex items-center gap-1.5">
                            <svg class="w-4 h-4 text-brand-600" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0zM4.501 20.118a7.5 7.5 0 0114.998 0A17.933 17.933 0 0112 21.75c-2.676 0-5.216-.584-7.499-1.632z"/></svg>
                            {{ __('Prospective Student Information') }}
                        </h4>
                        <div class="grid grid-cols-2 gap-3 bg-slate-50 dark:bg-slate-800/40 p-4 rounded-2xl border border-slate-100 dark:border-slate-800">
                            <div>
                                <span class="text-slate-400 block text-[10px] uppercase font-bold">{{ __('Full Name') }}</span>
                                <span class="font-bold text-slate-900 dark:text-white text-sm">{{ $selectedApplication->student_full_name }}</span>
                            </div>
                            <div>
                                <span class="text-slate-400 block text-[10px] uppercase font-bold">{{ __('Applied Class') }}</span>
                                <span class="font-semibold text-slate-800 dark:text-slate-200">{{ $selectedApplication->schoolClass?->title ?? __('Class #:id', ['id' => $selectedApplication->class_id]) }}</span>
                            </div>
                            <div>
                                <span class="text-slate-400 block text-[10px] uppercase font-bold">{{ __('Date of Birth') }}</span>
                                <span class="font-medium text-slate-700 dark:text-slate-300">{{ $selectedApplication->student_dob ? $selectedApplication->student_dob->format('F d, Y') : __('Not provided') }}</span>
                            </div>
                            <div>
                                <span class="text-slate-400 block text-[10px] uppercase font-bold">{{ __('Gender') }}</span>
                                <span class="font-medium text-slate-700 dark:text-slate-300">{{ $selectedApplication->student_gender ? ucfirst($selectedApplication->student_gender) : __('Not specified') }}</span>
                            </div>
                            <div>
                                <span class="text-slate-400 block text-[10px] uppercase font-bold">{{ __('Student Phone') }}</span>
                                <span class="font-medium text-slate-700 dark:text-slate-300">{{ $selectedApplication->student_phone ?: __('Not provided') }}</span>
                            </div>
                            <div>
                                <span class="text-slate-400 block text-[10px] uppercase font-bold">{{ __('Student Email') }}</span>
                                <span class="font-medium text-slate-700 dark:text-slate-300">{{ $selectedApplication->student_email ?: __('Not provided') }}</span>
                            </div>
                            @if ($selectedApplication->previous_school)
                                <div class="col-span-2">
                                    <span class="text-slate-400 block text-[10px] uppercase font-bold">{{ __('Previous School / Institution') }}</span>
                                    <span class="font-medium text-slate-700 dark:text-slate-300">{{ $selectedApplication->previous_school }}</span>
                                </div>
                            @endif
                            @if ($selectedApplication->student_address)
                                <div class="col-span-2">
                                    <span class="text-slate-400 block text-[10px] uppercase font-bold">{{ __('Residential Address') }}</span>
                                    <span class="font-medium text-slate-700 dark:text-slate-300">{{ $selectedApplication->student_address }}</span>
                                </div>
                            @endif
                        </div>
                    </div>

                    <!-- Guardian / Parent Details -->
                    <div>
                        <h4 class="text-xs font-bold uppercase tracking-wider text-slate-400 mb-3 flex items-center gap-1.5">
                            <svg class="w-4 h-4 text-blue-600" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M18 18.72a9.094 9.094 0 003.741-.479 3 3 0 00-4.682-2.72m.94 3.198l.001.031c0 .225-.012.447-.037.666A11.944 11.944 0 0112 21c-2.17 0-4.207-.576-5.963-1.584A6.062 6.062 0 016 18.719m12 0a5.971 5.971 0 00-.941-3.197m0 0A5.995 5.995 0 0012 12.75a5.995 5.995 0 00-5.058 2.772m0 0a3 3 0 00-4.681 2.72 8.986 8.986 0 003.74.477m.94-3.197a5.971 5.971 0 00-.94 3.197M15 6.75a3 3 0 11-6 0 3 3 0 016 0zm6 3a2.25 2.25 0 11-4.5 0 2.25 2.25 0 014.5 0zm-13.5 0a2.25 2.25 0 11-4.5 0 2.25 2.25 0 014.5 0z"/></svg>
                            {{ __('Guardian / Parent Contact Details') }}
                        </h4>
                        <div class="grid grid-cols-2 gap-3 bg-slate-50 dark:bg-slate-800/40 p-4 rounded-2xl border border-slate-100 dark:border-slate-800">
                            <div>
                                <span class="text-slate-400 block text-[10px] uppercase font-bold">{{ __('Guardian Name') }}</span>
                                <span class="font-bold text-slate-900 dark:text-white">{{ $selectedApplication->guardian_name }}</span>
                            </div>
                            <div>
                                <span class="text-slate-400 block text-[10px] uppercase font-bold">{{ __('Relationship') }}</span>
                                <span class="font-medium text-slate-700 dark:text-slate-300">{{ ucfirst($selectedApplication->guardian_relationship) }}</span>
                            </div>
                            <div>
                                <span class="text-slate-400 block text-[10px] uppercase font-bold">{{ __('Guardian Phone') }}</span>
                                <span class="font-medium text-slate-700 dark:text-slate-300">{{ $selectedApplication->guardian_phone }}</span>
                            </div>
                            <div>
                                <span class="text-slate-400 block text-[10px] uppercase font-bold">{{ __('Guardian Email') }}</span>
                                <span class="font-medium text-slate-700 dark:text-slate-300">{{ $selectedApplication->guardian_email ?: __('Not provided') }}</span>
                            </div>
                            @if ($selectedApplication->guardian_address)
                                <div class="col-span-2">
                                    <span class="text-slate-400 block text-[10px] uppercase font-bold">{{ __('Guardian Address') }}</span>
                                    <span class="font-medium text-slate-700 dark:text-slate-300">{{ $selectedApplication->guardian_address }}</span>
                                </div>
                            @endif
                        </div>
                    </div>

                    <!-- Emergency & Medical Notes -->
                    @if ($selectedApplication->emergency_contact_name || $selectedApplication->medical_notes)
                        <div>
                            <h4 class="text-xs font-bold uppercase tracking-wider text-slate-400 mb-3 flex items-center gap-1.5">
                                <svg class="w-4 h-4 text-rose-500" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z"/></svg>
                                {{ __('Emergency Contacts & Medical Information') }}
                            </h4>
                            <div class="space-y-2 bg-slate-50 dark:bg-slate-800/40 p-4 rounded-2xl border border-slate-100 dark:border-slate-800">
                                @if ($selectedApplication->emergency_contact_name)
                                    <div>
                                        <span class="text-slate-400 block text-[10px] uppercase font-bold">{{ __('Emergency Contact') }}</span>
                                        <span class="font-medium text-slate-800 dark:text-slate-200">
                                            {{ $selectedApplication->emergency_contact_name }}
                                            @if ($selectedApplication->emergency_contact_phone)
                                                ({{ $selectedApplication->emergency_contact_phone }})
                                            @endif
                                        </span>
                                    </div>
                                @endif
                                @if ($selectedApplication->medical_notes)
                                    <div>
                                        <span class="text-slate-400 block text-[10px] uppercase font-bold">{{ __('Medical / Accessibility Notes') }}</span>
                                        <span class="font-medium text-rose-600 dark:text-rose-400">{{ $selectedApplication->medical_notes }}</span>
                                    </div>
                                @endif
                            </div>
                        </div>
                    @endif

                    <!-- Applicant Statements / Notes -->
                    @if ($selectedApplication->notes)
                        <div>
                            <h4 class="text-xs font-bold uppercase tracking-wider text-slate-400 mb-2">{{ __('Applicant Statement / Remarks') }}</h4>
                            <div class="p-3 bg-amber-50/50 dark:bg-amber-950/20 border border-amber-200/60 dark:border-amber-800/60 rounded-xl text-slate-700 dark:text-slate-300">
                                "{{ $selectedApplication->notes }}"
                            </div>
                        </div>
                    @endif
                </div>

                <!-- Modal Footer -->
                <div class="p-5 border-t border-slate-200 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-800/40 flex items-center justify-between">
                    <button
                        type="button"
                        wire:click="closeDetailModal"
                        class="px-4 py-2 rounded-xl text-xs font-semibold text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white hover:bg-slate-200/50 dark:hover:bg-slate-800 transition-colors"
                    >
                        {{ __('Close Dossier') }}
                    </button>

                    @if ($selectedApplication->isApplied())
                        <div class="flex items-center gap-2">
                            <button
                                type="button"
                                wire:click="openRejectModal({{ $selectedApplication->id }})"
                                class="px-4 py-2 rounded-xl text-xs font-bold text-rose-700 dark:text-rose-300 bg-rose-50 dark:bg-rose-950/60 hover:bg-rose-100 dark:hover:bg-rose-900/60 border border-rose-200 dark:border-rose-800 transition-colors inline-flex items-center gap-1.5"
                            >
                                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                                {{ __('Reject Application') }}
                            </button>
                            <button
                                type="button"
                                wire:click="openApproveModal({{ $selectedApplication->id }})"
                                class="px-4 py-2 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-500 shadow-xs transition-colors inline-flex items-center gap-1.5"
                            >
                                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5"/></svg>
                                {{ __('Approve Application') }}
                            </button>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    @endif

    <!-- Approve Confirmation Modal -->
    @if ($showApproveModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs animate-fadeIn">
            <div class="bg-white dark:bg-slate-900 rounded-3xl border border-slate-200 dark:border-slate-800 shadow-2xl max-w-md w-full p-6 space-y-4">
                <div class="w-12 h-12 rounded-2xl bg-emerald-100 dark:bg-emerald-950/60 text-emerald-600 dark:text-emerald-400 flex items-center justify-center font-bold">
                    <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                </div>
                <div>
                    <h3 class="text-base font-black text-slate-900 dark:text-white tracking-tight">
                        {{ __('Approve Student Application') }}
                    </h3>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
                        {{ __('Approving this application transitions its status to Lecturer Approved and immediately queues it for administration to allocate a student ID and generate the card QR code (§5.3).') }}
                    </p>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">
                        {{ __('Approval Remarks / Welcome Notes (Optional)') }}
                    </label>
                    <textarea
                        wire:model="approvalNotes"
                        rows="3"
                        placeholder="{{ __('Add optional notes or advice for the student or academic office...') }}"
                        class="w-full text-xs rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-slate-900 dark:text-slate-100 p-3 focus:bg-white dark:focus:bg-slate-900 focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500"
                    ></textarea>
                </div>

                <div class="flex items-center justify-end gap-2 pt-2">
                    <button
                        type="button"
                        wire:click="closeApproveModal"
                        class="px-4 py-2 rounded-xl text-xs font-semibold text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors"
                    >
                        {{ __('Cancel') }}
                    </button>
                    <button
                        type="button"
                        wire:click="approve"
                        class="px-4 py-2 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-500 shadow-xs transition-colors inline-flex items-center gap-1.5"
                    >
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5" />
                        </svg>
                        {{ __('Confirm Approval') }}
                    </button>
                </div>
            </div>
        </div>
    @endif

    <!-- Reject Confirmation Modal -->
    @if ($showRejectModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs animate-fadeIn">
            <div class="bg-white dark:bg-slate-900 rounded-3xl border border-slate-200 dark:border-slate-800 shadow-2xl max-w-md w-full p-6 space-y-4">
                <div class="w-12 h-12 rounded-2xl bg-rose-100 dark:bg-rose-950/60 text-rose-600 dark:text-rose-400 flex items-center justify-center font-bold">
                    <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" />
                    </svg>
                </div>
                <div>
                    <h3 class="text-base font-black text-slate-900 dark:text-white tracking-tight">
                        {{ __('Reject Application') }}
                    </h3>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
                        {{ __('As per §5.3 of the specification, rejecting an admission application requires a mandatory clear reason that will be communicated to the applicant.') }}
                    </p>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">
                        {{ __('Mandatory Rejection Reason *') }}
                    </label>
                    <textarea
                        wire:model="rejectionReason"
                        rows="3"
                        placeholder="{{ __('Explain why this application cannot be accepted (e.g. batch capacity reached, missing prerequisite knowledge, scheduling conflict)...') }}"
                        class="w-full text-xs rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-slate-900 dark:text-slate-100 p-3 focus:bg-white dark:focus:bg-slate-900 focus:ring-2 focus:ring-rose-500/20 focus:border-rose-500 @error('rejectionReason') border-rose-500 @enderror"
                    ></textarea>
                    @error('rejectionReason')
                        <p class="text-rose-600 dark:text-rose-400 text-[11px] mt-1 font-medium">{{ $message }}</p>
                    @enderror
                </div>

                <div class="flex items-center justify-end gap-2 pt-2">
                    <button
                        type="button"
                        wire:click="closeRejectModal"
                        class="px-4 py-2 rounded-xl text-xs font-semibold text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors"
                    >
                        {{ __('Cancel') }}
                    </button>
                    <button
                        type="button"
                        wire:click="reject"
                        class="px-4 py-2 rounded-xl text-xs font-bold text-white bg-rose-600 hover:bg-rose-500 shadow-xs transition-colors inline-flex items-center gap-1.5"
                    >
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                        {{ __('Confirm Rejection') }}
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
