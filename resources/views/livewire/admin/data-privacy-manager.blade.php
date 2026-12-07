<div class="max-w-7xl mx-auto space-y-6">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-black text-slate-900 tracking-tight">{{ __('Data Privacy, Exports & Erasure (§14)') }}</h1>
            <p class="mt-1 text-sm text-slate-600">
                {{ __('Export portable student/guardian archives (JSON + CSV) or safely anonymize/delete personal data while preserving financial and audit integrity.') }}
            </p>
        </div>
    </div>

    @if ($statusMessage)
        <div role="status" class="rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-900 flex items-center justify-between gap-3">
            <span>{{ $statusMessage }}</span>
            <button type="button" wire:click="$set('statusMessage', null)" aria-label="{{ __('Dismiss notice') }}" class="text-emerald-700 hover:text-emerald-900 px-2 py-1 text-xs font-bold">
                &times;
            </button>
        </div>
    @endif

    <!-- Tabs & Search Bar -->
    <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-2">
            <button
                type="button"
                wire:click="setTab('students')"
                class="px-4 py-2 min-h-[44px] rounded-xl text-xs font-bold transition-colors {{ $tab === 'students' ? 'bg-brand-600 text-white shadow-xs' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' }}"
            >
                {{ __('Students') }}
            </button>
            <button
                type="button"
                wire:click="setTab('guardians')"
                class="px-4 py-2 min-h-[44px] rounded-xl text-xs font-bold transition-colors {{ $tab === 'guardians' ? 'bg-brand-600 text-white shadow-xs' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' }}"
            >
                {{ __('Guardians & Parents') }}
            </button>
        </div>

        <div class="w-full sm:w-80">
            <label for="privacy-search" class="sr-only">{{ __('Search students or guardians') }}</label>
            <input
                id="privacy-search"
                type="text"
                wire:model.live.debounce.300ms="search"
                placeholder="{{ $tab === 'students' ? __('Search by student name or code...') : __('Search by guardian name, email, or phone...') }}"
                class="w-full min-h-[44px] rounded-xl border border-slate-300 px-3.5 py-2 text-sm focus:border-brand-500 focus:ring-brand-500"
            />
        </div>
    </div>

    <!-- Directory Table -->
    @if ($tab === 'students' && $students !== null)
        <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                    <thead class="bg-slate-50 text-xs font-bold uppercase tracking-wider text-slate-600">
                        <tr>
                            <th scope="col" class="px-5 py-3.5">{{ __('Student') }}</th>
                            <th scope="col" class="px-5 py-3.5">{{ __('Code & Type') }}</th>
                            <th scope="col" class="px-5 py-3.5">{{ __('Status') }}</th>
                            <th scope="col" class="px-5 py-3.5">{{ __('Linked Guardians') }}</th>
                            <th scope="col" class="px-5 py-3.5 text-right">{{ __('Privacy Actions') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-slate-700">
                        @forelse ($students as $student)
                            <tr class="hover:bg-slate-50/60">
                                <td class="px-5 py-3.5 font-semibold text-slate-900">
                                    {{ $student->full_name }}
                                    @if ($student->user)
                                        <p class="text-xs font-normal text-slate-500">{{ $student->user->email }}</p>
                                    @endif
                                </td>
                                <td class="px-5 py-3.5">
                                    <span class="font-mono text-xs font-bold text-brand-700">{{ $student->student_code }}</span>
                                    <span class="block text-xs text-slate-500 capitalize">{{ $student->kind instanceof \BackedEnum ? $student->kind->value : $student->kind }}</span>
                                </td>
                                <td class="px-5 py-3.5">
                                    <span class="inline-flex px-2.5 py-0.5 rounded-full text-xs font-bold border {{ $student->resolvedStatus()->badgeClasses() }}">
                                        {{ $student->resolvedStatus()->label() }}
                                    </span>
                                </td>
                                <td class="px-5 py-3.5 text-xs text-slate-600">
                                    {{ $student->guardians->map(fn ($g) => $g->user?->name ?? $g->name)->implode(', ') ?: __('None linked') }}
                                </td>
                                <td class="px-5 py-3.5 text-right">
                                    <div class="flex flex-wrap justify-end gap-2">
                                        <button
                                            type="button"
                                            wire:click="exportStudent({{ $student->id }})"
                                            class="px-3 py-2 min-h-[38px] rounded-xl text-xs font-bold bg-indigo-50 text-indigo-800 hover:bg-indigo-100 border border-indigo-200 transition-colors cursor-pointer"
                                        >
                                            {{ __('Export ZIP') }}
                                        </button>
                                        <button
                                            type="button"
                                            wire:click="openErasureModal('student', {{ $student->id }}, 'anonymize')"
                                            class="px-3 py-2 min-h-[38px] rounded-xl text-xs font-bold bg-amber-50 text-amber-800 hover:bg-amber-100 border border-amber-200 transition-colors cursor-pointer"
                                        >
                                            {{ __('Anonymize') }}
                                        </button>
                                        <button
                                            type="button"
                                            wire:click="openErasureModal('student', {{ $student->id }}, 'delete')"
                                            class="px-3 py-2 min-h-[38px] rounded-xl text-xs font-bold bg-rose-50 text-rose-800 hover:bg-rose-100 border border-rose-200 transition-colors cursor-pointer"
                                        >
                                            {{ __('Delete PII') }}
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-5 py-10 text-center text-sm text-slate-500">
                                    {{ __('No student records match your filter.') }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="px-5 py-3 border-t border-slate-100">
                {{ $students->links() }}
            </div>
        </div>
    @elseif ($guardians !== null)
        <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                    <thead class="bg-slate-50 text-xs font-bold uppercase tracking-wider text-slate-600">
                        <tr>
                            <th scope="col" class="px-5 py-3.5">{{ __('Guardian Account') }}</th>
                            <th scope="col" class="px-5 py-3.5">{{ __('Contact') }}</th>
                            <th scope="col" class="px-5 py-3.5">{{ __('Status') }}</th>
                            <th scope="col" class="px-5 py-3.5">{{ __('Linked Students') }}</th>
                            <th scope="col" class="px-5 py-3.5 text-right">{{ __('Privacy Actions') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-slate-700">
                        @forelse ($guardians as $guardianUser)
                            <tr class="hover:bg-slate-50/60">
                                <td class="px-5 py-3.5 font-semibold text-slate-900">
                                    {{ $guardianUser->name }}
                                </td>
                                <td class="px-5 py-3.5 text-xs text-slate-600">
                                    <span class="block">{{ $guardianUser->email }}</span>
                                    <span class="block text-slate-500">{{ $guardianUser->phone ?: __('No phone') }}</span>
                                </td>
                                <td class="px-5 py-3.5 text-xs font-bold capitalize">
                                    <span class="px-2.5 py-0.5 rounded-full border {{ $guardianUser->status === 'active' ? 'bg-emerald-50 text-emerald-800 border-emerald-200' : 'bg-slate-100 text-slate-700 border-slate-200' }}">
                                        {{ ucfirst((string) $guardianUser->status) }}
                                    </span>
                                </td>
                                <td class="px-5 py-3.5 text-xs text-slate-600">
                                    {{ $guardianUser->guardian?->students?->pluck('student_code')->implode(', ') ?: __('None linked') }}
                                </td>
                                <td class="px-5 py-3.5 text-right">
                                    <div class="flex flex-wrap justify-end gap-2">
                                        <button
                                            type="button"
                                            wire:click="exportGuardian({{ $guardianUser->id }})"
                                            class="px-3 py-2 min-h-[38px] rounded-xl text-xs font-bold bg-indigo-50 text-indigo-800 hover:bg-indigo-100 border border-indigo-200 transition-colors cursor-pointer"
                                        >
                                            {{ __('Export ZIP') }}
                                        </button>
                                        <button
                                            type="button"
                                            wire:click="openErasureModal('guardian', {{ $guardianUser->id }}, 'anonymize')"
                                            class="px-3 py-2 min-h-[38px] rounded-xl text-xs font-bold bg-amber-50 text-amber-800 hover:bg-amber-100 border border-amber-200 transition-colors cursor-pointer"
                                        >
                                            {{ __('Anonymize') }}
                                        </button>
                                        <button
                                            type="button"
                                            wire:click="openErasureModal('guardian', {{ $guardianUser->id }}, 'delete')"
                                            class="px-3 py-2 min-h-[38px] rounded-xl text-xs font-bold bg-rose-50 text-rose-800 hover:bg-rose-100 border border-rose-200 transition-colors cursor-pointer"
                                        >
                                            {{ __('Delete PII') }}
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-5 py-10 text-center text-sm text-slate-500">
                                    {{ __('No guardian records match your filter.') }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="px-5 py-3 border-t border-slate-100">
                {{ $guardians->links() }}
            </div>
        </div>
    @endif

    <!-- Recent Privacy Audits -->
    <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-xs space-y-3">
        <h2 class="text-sm font-bold text-slate-900">{{ __('Recent Privacy Audit Trail') }}</h2>
        <div class="divide-y divide-slate-100 text-xs">
            @forelse ($recentPrivacyLogs as $log)
                <div class="py-2.5 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <div>
                        <span class="font-mono font-bold text-brand-700">{{ $log->event }}</span>
                        <span class="text-slate-700 ml-2">{{ $log->description }}</span>
                    </div>
                    <span class="text-slate-500 shrink-0">{{ $log->created_at?->diffForHumans() }}</span>
                </div>
            @empty
                <p class="text-slate-500 py-2">{{ __('No privacy exports or erasures logged yet.') }}</p>
            @endforelse
        </div>
    </div>

    <!-- Confirmation Modal -->
    @if ($showErasureModal)
        <div role="dialog" aria-modal="true" aria-labelledby="erasure-modal-title" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs">
            <div class="bg-white rounded-2xl border border-slate-200 shadow-2xl max-w-md w-full overflow-hidden">
                <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
                    <h3 id="erasure-modal-title" class="text-base font-bold text-slate-900">
                        {{ $erasureMode === 'delete' ? __('Confirm Data Deletion & Purge') : __('Confirm Data Anonymization') }}
                    </h3>
                    <button type="button" wire:click="closeErasureModal" aria-label="{{ __('Close dialog') }}" class="text-slate-500 hover:text-slate-700 p-1 min-h-[36px] min-w-[36px]">
                        &times;
                    </button>
                </div>
                <form wire:submit.prevent="executeErasure" class="p-6 space-y-4">
                    <div class="p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-xs text-rose-900 space-y-1">
                        <p class="font-bold">{{ $subjectLabel }}</p>
                        <p>
                            {{ $erasureMode === 'delete'
                                ? __('This permanently scrubs personal details, revokes QR cards/sessions, detaches family links, and soft-deletes/purges the profile while preserving ledger & flagged moderation integrity.')
                                : __('This permanently scrubs personal names, medical notes, photos, contacts, QR tokens, and login credentials while keeping anonymized statistical/ledger rows.') }}
                        </p>
                    </div>

                    <div>
                        <label for="erasure-reason" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1">
                            {{ __('Reason / Request Reference') }}
                        </label>
                        <input id="erasure-reason" type="text" wire:model="erasureReason" placeholder="{{ __('e.g. Guardian GDPR erasure request #104') }}" class="w-full min-h-[44px] rounded-xl border border-slate-300 px-3 py-2 text-sm" />
                    </div>

                    <div>
                        <label for="erasure-confirm" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1">
                            {{ __('Type :word to confirm', ['word' => $erasureMode === 'delete' ? 'DELETE' : 'ANONYMIZE']) }}
                        </label>
                        <input id="erasure-confirm" type="text" wire:model="confirmationText" required class="w-full min-h-[44px] rounded-xl border border-slate-300 px-3 py-2 text-sm font-mono uppercase" />
                        @error('confirmationText')
                            <p class="mt-1 text-xs text-rose-700 font-medium">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-2">
                        <button type="button" wire:click="closeErasureModal" class="px-4 py-2 min-h-[44px] rounded-xl text-xs font-bold text-slate-700 bg-slate-100 hover:bg-slate-200">
                            {{ __('Cancel') }}
                        </button>
                        <button type="submit" class="px-4 py-2 min-h-[44px] rounded-xl text-xs font-bold text-white {{ $erasureMode === 'delete' ? 'bg-rose-600 hover:bg-rose-700' : 'bg-amber-600 hover:bg-amber-700' }}">
                            {{ $erasureMode === 'delete' ? __('Delete & Purge PII') : __('Anonymize Record') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
