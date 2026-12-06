<div class="space-y-6">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-black text-slate-900 dark:text-white tracking-tight">{{ __('Free-Card Management (§5.4)') }}</h1>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
                {{ __('Manage institutional fee concessions, scholarship cards, review reminders, and class-specific fee exemptions.') }}
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <button
                type="button"
                wire:click="exportCsv"
                class="inline-flex items-center gap-1.5 px-3 py-2.5 rounded-xl text-xs font-semibold text-slate-700 dark:text-slate-200 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-700 transition-colors cursor-pointer"
            >
                <span>{{ __('CSV') }}</span>
            </button>
            <button
                type="button"
                wire:click="exportXlsx"
                class="inline-flex items-center gap-1.5 px-3 py-2.5 rounded-xl text-xs font-semibold text-slate-700 dark:text-slate-200 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-700 transition-colors cursor-pointer"
            >
                <span>{{ __('XLSX') }}</span>
            </button>
            <button
                type="button"
                wire:click="exportPdf"
                class="inline-flex items-center gap-1.5 px-3 py-2.5 rounded-xl text-xs font-semibold text-slate-700 dark:text-slate-200 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-700 transition-colors cursor-pointer"
            >
                <span>{{ __('PDF') }}</span>
            </button>
            <button 
                type="button" 
                wire:click="openGrantModal" 
                class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-xs font-bold text-white bg-brand-600 hover:bg-brand-500 active:scale-[0.98] shadow-sm shadow-brand-500/20 transition-all cursor-pointer"
            >
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                </svg>
                <span>{{ __('Grant Free Card') }}</span>
            </button>
        </div>
    </div>

    <!-- Flash Messages -->
    @if (session('success'))
        <div class="p-4 rounded-2xl bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800 text-xs font-semibold text-emerald-800 dark:text-emerald-300 flex items-center justify-between">
            <span>{{ session('success') }}</span>
            <button type="button" onclick="this.parentElement.remove()" class="text-emerald-500 hover:text-emerald-700">&times;</button>
        </div>
    @endif

    <!-- Metric Counters -->
    <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
        <x-card class="border-l-4 border-l-brand-600">
            <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">{{ __('Active Free Cards') }}</p>
            <p class="text-2xl font-black text-slate-900 dark:text-white mt-1">{{ $activeCardsCount }}</p>
            <p class="text-[10px] text-slate-400 mt-0.5">{{ __('Exempt from fee gating (§5.4)') }}</p>
        </x-card>

        <x-card class="border-l-4 border-l-emerald-500">
            <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">{{ __('Full Fee Waivers') }}</p>
            <p class="text-2xl font-black text-emerald-600 dark:text-emerald-400 mt-1">{{ $fullWaiversCount }}</p>
            <p class="text-[10px] text-slate-400 mt-0.5">{{ __('100% tuition concession') }}</p>
        </x-card>

        <x-card class="border-l-4 border-l-sky-500">
            <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">{{ __('Half Concessions') }}</p>
            <p class="text-2xl font-black text-sky-600 dark:text-sky-400 mt-1">{{ $halfConcessionsCount }}</p>
            <p class="text-[10px] text-slate-400 mt-0.5">{{ __('50% partial concession') }}</p>
        </x-card>

        <x-card 
            class="border-l-4 border-l-amber-500 cursor-pointer hover:bg-amber-50/20 dark:hover:bg-amber-950/20 transition-colors" 
            wire:click="toggleReviewDueFilter"
            title="{{ __('Click to filter cards due for review') }}"
        >
            <div class="flex items-center justify-between">
                <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">{{ __('Review Due Soon') }}</p>
                @if ($onlyReviewDue)
                    <span class="text-[10px] font-bold text-amber-600 bg-amber-100 dark:bg-amber-900/60 px-1.5 py-0.5 rounded">{{ __('Filtered') }}</span>
                @endif
            </div>
            <p class="text-2xl font-black text-amber-600 dark:text-amber-400 mt-1">{{ $reviewDueCount }}</p>
            <p class="text-[10px] text-slate-400 mt-0.5">{{ __('Review within 14 days or overdue') }}</p>
        </x-card>
    </div>

    <!-- Filters Bar -->
    <x-card>
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 text-xs">
            <!-- Search -->
            <div class="flex-1 max-w-md relative">
                <input 
                    type="text" 
                    wire:model.live.debounce.300ms="search" 
                    placeholder="{{ __('Search by student name, student ID, or concession reason...') }}" 
                    class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white pl-9 pr-3 py-2.5 focus:ring-brand-500 focus:border-brand-500"
                />
                <svg class="w-4 h-4 text-slate-400 absolute left-3 top-3 pointer-events-none" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" />
                </svg>
            </div>

            <!-- Dropdown Filters -->
            <div class="flex flex-wrap items-center gap-2">
                <!-- Status Filter -->
                <div>
                    <select wire:model.live="statusFilter" class="text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2 focus:ring-brand-500">
                        <option value="active">{{ __('Status: Active') }}</option>
                        <option value="under_review">{{ __('Status: Under Review') }}</option>
                        <option value="expired">{{ __('Status: Expired') }}</option>
                        <option value="revoked">{{ __('Status: Revoked') }}</option>
                        <option value="all">{{ __('All Statuses') }}</option>
                    </select>
                </div>

                <!-- Type Filter -->
                <div>
                    <select wire:model.live="typeFilter" class="text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2 focus:ring-brand-500">
                        <option value="all">{{ __('All Concession Types') }}</option>
                        <option value="full">{{ __('Full (100% Waiver)') }}</option>
                        <option value="half">{{ __('Half (50% Concession)') }}</option>
                    </select>
                </div>

                <!-- Class Filter -->
                <div>
                    <select wire:model.live="classFilter" class="text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2 focus:ring-brand-500 max-w-[200px]">
                        <option value="">{{ __('All Classes Scope') }}</option>
                        @foreach ($classes as $c)
                            <option value="{{ $c->id }}">{{ $c->title }}</option>
                        @endforeach
                    </select>
                </div>

                @if ($search || $statusFilter !== 'active' || $typeFilter !== 'all' || $classFilter || $onlyReviewDue)
                    <button 
                        type="button" 
                        wire:click="$set('search', ''); $set('statusFilter', 'active'); $set('typeFilter', 'all'); $set('classFilter', null); $set('onlyReviewDue', false);" 
                        class="px-2.5 py-2 rounded-xl text-xs font-semibold text-slate-500 hover:text-slate-700 hover:bg-slate-100 dark:text-slate-400 dark:hover:bg-slate-800 transition-colors"
                    >
                        {{ __('Reset') }}
                    </button>
                @endif
            </div>
        </div>
    </x-card>

    <!-- Free Cards Table -->
    <x-card>
        <div class="overflow-x-auto -mx-6">
            <table class="w-full text-left border-collapse min-w-[900px]">
                <thead>
                    <tr class="border-b border-slate-200 dark:border-slate-800 text-[11px] font-bold text-slate-400 uppercase tracking-wider bg-slate-50/50 dark:bg-slate-900/50">
                        <th class="py-3 px-6">{{ __('Student') }}</th>
                        <th class="py-3 px-4">{{ __('Type & Scope') }}</th>
                        <th class="py-3 px-4">{{ __('Concession Reason') }}</th>
                        <th class="py-3 px-4">{{ __('Granted Details') }}</th>
                        <th class="py-3 px-4">{{ __('Review Date') }}</th>
                        <th class="py-3 px-4">{{ __('Status') }}</th>
                        <th class="py-3 px-6 text-right">{{ __('Actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800 text-xs text-slate-700 dark:text-slate-300">
                    @forelse ($freeCards as $card)
                        <tr class="hover:bg-slate-50/80 dark:hover:bg-slate-800/40 transition-colors">
                            <!-- Student Column -->
                            <td class="py-4 px-6">
                                <div class="flex items-center gap-3">
                                    <div class="w-10 h-10 rounded-xl bg-brand-50 dark:bg-brand-950/60 border border-brand-200 dark:border-brand-800 flex items-center justify-center font-bold text-brand-700 dark:text-brand-300 shrink-0 overflow-hidden">
                                        @if ($card->student?->photo_file_id && $card->student->photo)
                                            <img src="{{ route('files.download', $card->student->photo->uuid) }}" alt="{{ $card->student->full_name }}" class="w-full h-full object-cover" />
                                        @else
                                            <span>{{ strtoupper(substr($card->student?->first_name ?? 'S', 0, 1)) }}{{ strtoupper(substr($card->student?->last_name ?? 'T', 0, 1)) }}</span>
                                        @endif
                                    </div>
                                    <div>
                                        <a href="{{ route('students.profile', $card->student_id) }}" class="font-bold text-slate-900 dark:text-white hover:text-brand-600 dark:hover:text-brand-400">
                                            {{ $card->student?->full_name ?? __('Deleted Student') }}
                                        </a>
                                        <p class="text-[11px] font-mono text-slate-400">{{ $card->student?->student_code }}</p>
                                    </div>
                                </div>
                            </td>

                            <!-- Type & Scope -->
                            <td class="py-4 px-4 space-y-1">
                                <div>
                                    <span class="px-2 py-0.5 rounded text-[10px] font-bold border {{ $card->type->badgeClass() }}">
                                        {{ $card->type->label() }}
                                    </span>
                                </div>
                                <p class="text-[11px] text-slate-500 dark:text-slate-400">
                                    @if ($card->class_id && $card->schoolClass)
                                        <span class="font-semibold text-slate-700 dark:text-slate-200">{{ $card->schoolClass->title }}</span>
                                    @else
                                        <span class="px-1.5 py-0.5 rounded bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 font-mono text-[10px]">
                                            {{ __('All Enrolled Classes') }}
                                        </span>
                                    @endif
                                </p>
                            </td>

                            <!-- Concession Reason -->
                            <td class="py-4 px-4">
                                <p class="font-semibold text-slate-900 dark:text-white">{{ $card->reason }}</p>
                                @if ($card->notes)
                                    <p class="text-[11px] text-slate-400 italic line-clamp-1 mt-0.5">"{{ $card->notes }}"</p>
                                @endif
                            </td>

                            <!-- Granted Details -->
                            <td class="py-4 px-4 space-y-0.5 text-[11px]">
                                <p class="text-slate-600 dark:text-slate-300">
                                    {{ __('By :name', ['name' => $card->grantedBy?->name ?? 'Admin']) }}
                                </p>
                                <p class="text-slate-400 font-mono">
                                    {{ __('From :date', ['date' => $card->starts_on->format('Y-m-d')]) }}
                                </p>
                            </td>

                            <!-- Review Date & Expiry -->
                            <td class="py-4 px-4 space-y-1 text-xs">
                                @if ($card->review_on)
                                    @php
                                        $days = $card->daysUntilReview();
                                    @endphp
                                    <div class="flex items-center gap-1.5">
                                        <span class="font-mono {{ $days !== null && $days <= 0 ? 'text-rose-600 dark:text-rose-400 font-bold' : ($days !== null && $days <= 14 ? 'text-amber-600 dark:text-amber-400 font-semibold' : 'text-slate-700 dark:text-slate-300') }}">
                                            {{ $card->review_on->format('Y-m-d') }}
                                        </span>
                                        @if ($days !== null && $days <= 0 && $card->status === \App\Enums\FreeCardStatus::Active)
                                            <span class="px-1.5 py-0.2 rounded text-[9px] font-bold bg-rose-100 text-rose-800 dark:bg-rose-950/60 dark:text-rose-300 uppercase">
                                                {{ __('Overdue') }}
                                            </span>
                                        @elseif ($days !== null && $days <= 14 && $card->status === \App\Enums\FreeCardStatus::Active)
                                            <span class="px-1.5 py-0.2 rounded text-[9px] font-bold bg-amber-100 text-amber-800 dark:bg-amber-950/60 dark:text-amber-300">
                                                {{ $days }}d
                                            </span>
                                        @endif
                                    </div>
                                @else
                                    <span class="text-slate-400 text-[11px]">{{ __('No review set') }}</span>
                                @endif

                                @if ($card->expires_on)
                                    <p class="text-[10px] text-slate-400 font-mono">
                                        {{ __('Exp: :date', ['date' => $card->expires_on->format('Y-m-d')]) }}
                                    </p>
                                @endif
                            </td>

                            <!-- Status -->
                            <td class="py-4 px-4">
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold border {{ $card->status->badgeClass() }}">
                                    {{ $card->status->label() }}
                                </span>
                                @if ($card->status === \App\Enums\FreeCardStatus::Revoked && $card->revocation_reason)
                                    <p class="text-[10px] text-rose-500 mt-1 line-clamp-1" title="{{ $card->revocation_reason }}">
                                        {{ $card->revocation_reason }}
                                    </p>
                                @endif
                            </td>

                            <!-- Actions -->
                            <td class="py-4 px-6 text-right">
                                <div class="flex items-center justify-end gap-1.5">
                                    @if ($card->status === \App\Enums\FreeCardStatus::Active || $card->status === \App\Enums\FreeCardStatus::UnderReview)
                                        <button 
                                            type="button" 
                                            wire:click="openRenewModal({{ $card->id }})" 
                                            class="px-2.5 py-1.5 rounded-lg text-xs font-semibold text-emerald-700 bg-emerald-50 hover:bg-emerald-100 dark:text-emerald-300 dark:bg-emerald-950/60 dark:hover:bg-emerald-900 border border-emerald-200 dark:border-emerald-800 transition-colors"
                                            title="{{ __('Review & Renew Free Card (§5.4)') }}"
                                        >
                                            {{ __('Review / Renew') }}
                                        </button>

                                        <button 
                                            type="button" 
                                            wire:click="openEditModal({{ $card->id }})" 
                                            class="px-2.5 py-1.5 rounded-lg text-xs font-semibold text-slate-600 hover:text-slate-900 dark:text-slate-300 dark:hover:text-white hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors"
                                            title="{{ __('Edit Details') }}"
                                        >
                                            {{ __('Edit') }}
                                        </button>

                                        <button 
                                            type="button" 
                                            wire:click="openRevokeModal({{ $card->id }})" 
                                            class="px-2.5 py-1.5 rounded-lg text-xs font-semibold text-rose-700 bg-rose-50 hover:bg-rose-100 dark:text-rose-300 dark:bg-rose-950/60 dark:hover:bg-rose-900 border border-rose-200 dark:border-rose-800 transition-colors"
                                            title="{{ __('Revoke Concession (§5.4)') }}"
                                        >
                                            {{ __('Revoke') }}
                                        </button>
                                    @else
                                        <button 
                                            type="button" 
                                            wire:click="openGrantModal({{ $card->student_id }})" 
                                            class="px-2.5 py-1.5 rounded-lg text-xs font-semibold text-brand-600 hover:bg-brand-50 dark:text-brand-400 dark:hover:bg-brand-950/60 transition-colors"
                                            title="{{ __('Re-grant Free Card') }}"
                                        >
                                            {{ __('Re-grant') }}
                                        </button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="py-12 text-center text-slate-400">
                                <div class="max-w-xs mx-auto space-y-2">
                                    <p class="font-semibold text-slate-600 dark:text-slate-300">{{ __('No free cards match your query.') }}</p>
                                    <p class="text-xs">{{ __('Click "Grant Free Card" to issue a tuition waiver to an enrolled student.') }}</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="pt-4 border-t border-slate-100 dark:border-slate-800">
            {{ $freeCards->links() }}
        </div>
    </x-card>

    <!-- Grant Free Card Modal -->
    @if ($showGrantModal)
        <div class="fixed inset-0 z-50 overflow-y-auto" aria-labelledby="grant-modal-title" role="dialog" aria-modal="true">
            <div class="flex items-center justify-center min-h-screen px-4 pt-4 pb-20 text-center sm:p-0">
                <div wire:click="closeGrantModal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-xs transition-opacity"></div>
                <form wire:submit.prevent="confirmGrant" class="relative inline-block w-full max-w-lg p-6 overflow-hidden text-left align-middle transition-all transform bg-white dark:bg-slate-900 rounded-3xl shadow-xl border border-slate-200 dark:border-slate-800 space-y-4">
                    <div class="flex items-center justify-between pb-3 border-b border-slate-100 dark:border-slate-800">
                        <h3 class="text-base font-bold text-slate-900 dark:text-white">
                            {{ __('Grant Fee Concession Card (§5.4)') }}
                        </h3>
                        <button type="button" wire:click="closeGrantModal" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200">
                            ✕
                        </button>
                    </div>

                    <!-- Student Selector -->
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                            {{ __('Student') }} <span class="text-rose-500">*</span>
                        </label>
                        @if ($selectedStudent)
                            <div class="p-3 rounded-xl bg-brand-50/60 dark:bg-brand-950/40 border border-brand-200 dark:border-brand-800 flex items-center justify-between">
                                <div>
                                    <p class="text-xs font-bold text-slate-900 dark:text-white">{{ $selectedStudent->full_name }}</p>
                                    <p class="text-[11px] font-mono text-brand-600 dark:text-brand-400">{{ $selectedStudent->student_code }}</p>
                                </div>
                                <button type="button" wire:click="$set('selectedStudentId', null)" class="text-xs font-semibold text-rose-600 hover:underline">
                                    {{ __('Change') }}
                                </button>
                            </div>
                        @else
                            <div class="space-y-2">
                                <input 
                                    type="text" 
                                    wire:model.live.debounce.300ms="studentSearch" 
                                    placeholder="{{ __('Type student name or ID code to search...') }}" 
                                    class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2 focus:ring-brand-500"
                                />
                                <div class="max-h-40 overflow-y-auto divide-y divide-slate-100 dark:divide-slate-800 rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-900/50 text-xs">
                                    @forelse ($candidateStudents as $cs)
                                        <button 
                                            type="button" 
                                            wire:click="selectStudent({{ $cs->id }})" 
                                            class="w-full px-3 py-2 text-left hover:bg-brand-50 dark:hover:bg-brand-950/60 flex items-center justify-between transition-colors"
                                        >
                                            <span class="font-semibold text-slate-800 dark:text-slate-200">{{ $cs->full_name }}</span>
                                            <span class="text-[10px] font-mono text-slate-400">{{ $cs->student_code }}</span>
                                        </button>
                                    @empty
                                        <div class="p-3 text-center text-slate-400 text-xs">
                                            {{ __('Search for an active student...') }}
                                        </div>
                                    @endforelse
                                </div>
                            </div>
                        @endif
                        @error('selectedStudentId')
                            <p class="text-[11px] text-rose-500 mt-1">{{ $message }}</p>
                        @enderror
                    </div>

                    <!-- Type & Scope -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                                {{ __('Concession Type (§5.4)') }} <span class="text-rose-500">*</span>
                            </label>
                            <select wire:model.defer="grantType" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2.5 focus:ring-brand-500">
                                <option value="full">{{ __('Full Waiver (100% Free)') }}</option>
                                <option value="half">{{ __('Half Concession (50% Fee)') }}</option>
                            </select>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                                {{ __('Class Scope (§5.4)') }}
                            </label>
                            <select wire:model.defer="grantClassId" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2.5 focus:ring-brand-500">
                                <option value="">{{ __('All Enrolled Classes') }}</option>
                                @foreach ($classes as $c)
                                    <option value="{{ $c->id }}">{{ $c->title }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <!-- Reason -->
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                            {{ __('Concession Reason (§5.4)') }} <span class="text-rose-500">*</span>
                        </label>
                        <select wire:model.live="grantReasonPreset" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2.5 mb-1.5 focus:ring-brand-500">
                            <option value="Merit scholarship">{{ __('Merit Scholarship') }}</option>
                            <option value="Financial hardship">{{ __('Financial Hardship / Need-based Aid') }}</option>
                            <option value="Sibling concession">{{ __('Sibling / Family Concession') }}</option>
                            <option value="Staff child concession">{{ __('Faculty & Staff Child Concession') }}</option>
                            <option value="Discretionary director grant">{{ __('Discretionary Director Grant') }}</option>
                            <option value="Other / Custom">{{ __('Other / Custom Reason...') }}</option>
                        </select>
                        @if ($grantReasonPreset === 'Other / Custom')
                            <input 
                                type="text" 
                                wire:model.defer="grantCustomReason" 
                                placeholder="{{ __('Enter custom concession justification...') }}" 
                                class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2 focus:ring-brand-500" 
                            />
                        @endif
                        @error('grantReasonPreset')
                            <p class="text-[11px] text-rose-500 mt-1">{{ $message }}</p>
                        @enderror
                    </div>

                    <!-- Dates: Starts, Review, Expires -->
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                                {{ __('Starts On') }} <span class="text-rose-500">*</span>
                            </label>
                            <input type="date" wire:model.defer="grantStartsOn" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2 focus:ring-brand-500" required />
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                                {{ __('Review Date (§5.4)') }}
                            </label>
                            <input type="date" wire:model.defer="grantReviewOn" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2 focus:ring-brand-500" />
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                                {{ __('Expiry Date') }}
                            </label>
                            <input type="date" wire:model.defer="grantExpiresOn" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2 focus:ring-brand-500" />
                        </div>
                    </div>

                    <!-- Notes -->
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                            {{ __('Internal Administrative Notes') }}
                        </label>
                        <textarea wire:model.defer="grantNotes" rows="2" placeholder="{{ __('Optional remarks or approval reference...') }}" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2 focus:ring-brand-500"></textarea>
                    </div>

                    <div class="flex items-center justify-end gap-3 pt-3 border-t border-slate-100 dark:border-slate-800">
                        <button type="button" wire:click="closeGrantModal" class="px-4 py-2 rounded-xl text-xs font-semibold text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800 transition-colors">
                            {{ __('Cancel') }}
                        </button>
                        <button type="submit" class="px-5 py-2 rounded-xl text-xs font-bold text-white bg-brand-600 hover:bg-brand-500 shadow-sm transition-all">
                            {{ __('Confirm & Grant Free Card') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    <!-- Review / Renew Modal -->
    @if ($showRenewModal)
        <div class="fixed inset-0 z-50 overflow-y-auto" aria-labelledby="renew-modal-title" role="dialog" aria-modal="true">
            <div class="flex items-center justify-center min-h-screen px-4 pt-4 pb-20 text-center sm:p-0">
                <div wire:click="closeRenewModal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-xs transition-opacity"></div>
                <form wire:submit.prevent="confirmRenew" class="relative inline-block w-full max-w-md p-6 overflow-hidden text-left align-middle transition-all transform bg-white dark:bg-slate-900 rounded-3xl shadow-xl border border-slate-200 dark:border-slate-800 space-y-4">
                    <div class="flex items-center justify-between pb-3 border-b border-slate-100 dark:border-slate-800">
                        <h3 class="text-base font-bold text-slate-900 dark:text-white">
                            {{ __('Review & Renew Free Card (§5.4)') }}
                        </h3>
                        <button type="button" wire:click="closeRenewModal" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200">
                            ✕
                        </button>
                    </div>

                    <p class="text-xs text-slate-500 dark:text-slate-400">
                        {{ __('Conduct an academic review and extend the review and expiry timeline to continue the student\'s fee concession.') }}
                    </p>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                            {{ __('New Review Date (§5.4)') }} <span class="text-rose-500">*</span>
                        </label>
                        <input type="date" wire:model.defer="renewReviewOn" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2.5 focus:ring-brand-500" required />
                        @error('renewReviewOn')
                            <p class="text-[11px] text-rose-500 mt-1">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                            {{ __('New Expiry Date (Optional)') }}
                        </label>
                        <input type="date" wire:model.defer="renewExpiresOn" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2.5 focus:ring-brand-500" />
                        @error('renewExpiresOn')
                            <p class="text-[11px] text-rose-500 mt-1">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                            {{ __('Review Assessment Notes') }}
                        </label>
                        <textarea wire:model.defer="renewNotes" rows="2" placeholder="{{ __('e.g. Reviewed academic performance, attendance > 85%, renewed for term 2.') }}" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2 focus:ring-brand-500"></textarea>
                    </div>

                    <div class="flex items-center justify-end gap-3 pt-3 border-t border-slate-100 dark:border-slate-800">
                        <button type="button" wire:click="closeRenewModal" class="px-4 py-2 rounded-xl text-xs font-semibold text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800 transition-colors">
                            {{ __('Cancel') }}
                        </button>
                        <button type="submit" class="px-5 py-2 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-500 shadow-sm transition-all">
                            {{ __('Confirm Review & Renew') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    <!-- Revoke Modal -->
    @if ($showRevokeModal)
        <div class="fixed inset-0 z-50 overflow-y-auto" aria-labelledby="revoke-modal-title" role="dialog" aria-modal="true">
            <div class="flex items-center justify-center min-h-screen px-4 pt-4 pb-20 text-center sm:p-0">
                <div wire:click="closeRevokeModal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-xs transition-opacity"></div>
                <form wire:submit.prevent="confirmRevoke" class="relative inline-block w-full max-w-md p-6 overflow-hidden text-left align-middle transition-all transform bg-white dark:bg-slate-900 rounded-3xl shadow-xl border border-slate-200 dark:border-slate-800 space-y-4">
                    <div class="flex items-center justify-between pb-3 border-b border-slate-100 dark:border-slate-800">
                        <h3 class="text-base font-bold text-rose-600 dark:text-rose-400">
                            {{ __('Revoke Fee Concession (§5.4)') }}
                        </h3>
                        <button type="button" wire:click="closeRevokeModal" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200">
                            ✕
                        </button>
                    </div>

                    <div class="p-3.5 rounded-xl bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800 text-xs text-rose-800 dark:text-rose-300 space-y-1">
                        <p class="font-bold">{{ __('Notice:') }}</p>
                        <p>{{ __('Upon revocation, this student will immediately be subject to standard fee gating and required monthly fee slip uploads to unlock lecture materials.') }}</p>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                            {{ __('Reason for Revocation (§5.4)') }} <span class="text-rose-500">*</span>
                        </label>
                        <textarea wire:model.defer="revokeReason" rows="3" placeholder="{{ __('e.g. Poor attendance records, change in financial circumstances, student request...') }}" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2 focus:ring-rose-500" required></textarea>
                        @error('revokeReason')
                            <p class="text-[11px] text-rose-500 mt-1">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="flex items-center justify-end gap-3 pt-3 border-t border-slate-100 dark:border-slate-800">
                        <button type="button" wire:click="closeRevokeModal" class="px-4 py-2 rounded-xl text-xs font-semibold text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800 transition-colors">
                            {{ __('Cancel') }}
                        </button>
                        <button type="submit" class="px-5 py-2 rounded-xl text-xs font-bold text-white bg-rose-600 hover:bg-rose-700 shadow-sm transition-all">
                            {{ __('Confirm Revocation') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    <!-- Edit Modal -->
    @if ($showEditModal)
        <div class="fixed inset-0 z-50 overflow-y-auto" aria-labelledby="edit-modal-title" role="dialog" aria-modal="true">
            <div class="flex items-center justify-center min-h-screen px-4 pt-4 pb-20 text-center sm:p-0">
                <div wire:click="closeEditModal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-xs transition-opacity"></div>
                <form wire:submit.prevent="confirmEdit" class="relative inline-block w-full max-w-lg p-6 overflow-hidden text-left align-middle transition-all transform bg-white dark:bg-slate-900 rounded-3xl shadow-xl border border-slate-200 dark:border-slate-800 space-y-4">
                    <div class="flex items-center justify-between pb-3 border-b border-slate-100 dark:border-slate-800">
                        <h3 class="text-base font-bold text-slate-900 dark:text-white">
                            {{ __('Edit Free Card Details') }}
                        </h3>
                        <button type="button" wire:click="closeEditModal" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200">
                            ✕
                        </button>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                                {{ __('Type') }} <span class="text-rose-500">*</span>
                            </label>
                            <select wire:model.defer="editType" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2 focus:ring-brand-500">
                                <option value="full">{{ __('Full Waiver (100%)') }}</option>
                                <option value="half">{{ __('Half Concession (50%)') }}</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                                {{ __('Class Scope') }}
                            </label>
                            <select wire:model.defer="editClassId" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2 focus:ring-brand-500">
                                <option value="">{{ __('All Enrolled Classes') }}</option>
                                @foreach ($classes as $c)
                                    <option value="{{ $c->id }}">{{ $c->title }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                            {{ __('Concession Reason') }} <span class="text-rose-500">*</span>
                        </label>
                        <input type="text" wire:model.defer="editReason" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2 focus:ring-brand-500" required />
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                                {{ __('Starts On') }} <span class="text-rose-500">*</span>
                            </label>
                            <input type="date" wire:model.defer="editStartsOn" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2 focus:ring-brand-500" required />
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                                {{ __('Review Date') }}
                            </label>
                            <input type="date" wire:model.defer="editReviewOn" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2 focus:ring-brand-500" />
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                                {{ __('Expiry Date') }}
                            </label>
                            <input type="date" wire:model.defer="editExpiresOn" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2 focus:ring-brand-500" />
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                            {{ __('Notes') }}
                        </label>
                        <textarea wire:model.defer="editNotes" rows="2" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2 focus:ring-brand-500"></textarea>
                    </div>

                    <div class="flex items-center justify-end gap-3 pt-3 border-t border-slate-100 dark:border-slate-800">
                        <button type="button" wire:click="closeEditModal" class="px-4 py-2 rounded-xl text-xs font-semibold text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800 transition-colors">
                            {{ __('Cancel') }}
                        </button>
                        <button type="submit" class="px-5 py-2 rounded-xl text-xs font-bold text-white bg-brand-600 hover:bg-brand-500 shadow-sm transition-all">
                            {{ __('Save Changes') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
