<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">
    {{-- Header --}}
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-slate-900">{{ __('Reprint Approval Queue') }}</h1>
            <p class="mt-1 text-sm text-slate-600">
                {{ __('Review printing counter reprint requests and authorize single-use extra copies (§7.7).') }}
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <a
                href="{{ route('admin.printing.reports') }}"
                class="inline-flex items-center justify-center gap-2 rounded-xl border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50 transition"
            >
                <span>{{ __('Daily Report & Audit') }}</span>
            </a>
            <a
                href="{{ route('station.printing') }}"
                class="inline-flex items-center justify-center gap-2 rounded-xl border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50 transition"
            >
                <span>{{ __('Open Print Counter') }}</span>
            </a>
        </div>
    </div>

    {{-- Flash Notifications --}}
    @if (session('status'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800">
            {{ session('status') }}
        </div>
    @endif

    @if (session('error'))
        <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-medium text-rose-800">
            {{ session('error') }}
        </div>
    @endif

    {{-- KPI Strip --}}
    @php($stats = $this->kpiStats)
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
            <p class="text-xs font-semibold uppercase tracking-wider text-amber-600">{{ __('Pending Review') }}</p>
            <p class="mt-1 text-2xl font-bold text-slate-900">{{ $stats['pending'] }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
            <p class="text-xs font-semibold uppercase tracking-wider text-indigo-600">{{ __('Approved (Ready)') }}</p>
            <p class="mt-1 text-2xl font-bold text-slate-900">{{ $stats['approved_ready'] }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
            <p class="text-xs font-semibold uppercase tracking-wider text-emerald-600">{{ __('Approved & Used') }}</p>
            <p class="mt-1 text-2xl font-bold text-slate-900">{{ $stats['approved_used'] }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
            <p class="text-xs font-semibold uppercase tracking-wider text-rose-600">{{ __('Rejected') }}</p>
            <p class="mt-1 text-2xl font-bold text-slate-900">{{ $stats['rejected'] }}</p>
        </div>
    </div>

    {{-- Tabs & Search --}}
    <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div class="flex flex-wrap gap-2">
            @foreach (['pending' => __('Pending'), 'approved' => __('Approved'), 'rejected' => __('Rejected'), 'all' => __('All Requests')] as $tabKey => $tabLabel)
                <button
                    type="button"
                    wire:click="$set('statusFilter', '{{ $tabKey }}')"
                    class="rounded-xl px-3.5 py-2 text-xs font-semibold transition {{ $statusFilter === $tabKey ? 'bg-brand-600 text-white shadow-sm' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' }}"
                >
                    {{ $tabLabel }}
                </button>
            @endforeach
        </div>

        <div class="flex items-center gap-3 w-full md:w-80">
            <input
                type="text"
                wire:model.live.debounce.300ms="search"
                placeholder="{{ __('Student, code, material, or reason...') }}"
                class="w-full rounded-xl border-slate-300 text-sm focus:border-brand-500 focus:ring-brand-500"
            />
        </div>
    </div>

    {{-- Reprint Requests Ledger --}}
    <div class="rounded-2xl border border-slate-200 bg-white shadow-sm overflow-hidden">
        @if ($requests->isEmpty())
            <div class="px-6 py-12 text-center space-y-1">
                <p class="text-base font-semibold text-slate-800">{{ __('No reprint requests found') }}</p>
                <p class="text-sm text-slate-500">{{ __('Reprint requests submitted from the Printing Counter will appear here.') }}</p>
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-4 py-3 text-left">{{ __('Student & Material') }}</th>
                            <th class="px-4 py-3 text-left">{{ __('Original Print') }}</th>
                            <th class="px-4 py-3 text-left">{{ __('Requested Reason') }}</th>
                            <th class="px-4 py-3 text-left">{{ __('Status') }}</th>
                            <th class="px-4 py-3 text-right">{{ __('Actions') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @foreach ($requests as $req)
                            @php($record = $req->printRecord)
                            <tr wire:key="reprint-req-{{ $req->id }}" class="hover:bg-slate-50/70 transition">
                                <td class="px-4 py-4 align-top">
                                    <p class="font-semibold text-slate-900">
                                        {{ $record?->student?->full_name ?? __('Student') }}
                                        <span class="font-mono text-xs text-slate-500">({{ $record?->student?->student_code ?? '' }})</span>
                                    </p>
                                    <p class="mt-0.5 text-xs font-medium text-brand-700">{{ $record?->material?->title ?? __('Material') }}</p>
                                    <p class="text-xs text-slate-500">
                                        {{ $record?->schoolClass?->title ?? '' }}
                                        @if ($record?->month)
                                            &middot; {{ $record->month->format('F Y') }}
                                        @endif
                                    </p>
                                </td>

                                <td class="px-4 py-4 align-top text-xs text-slate-600">
                                    @if ($record)
                                        <p>{{ $record->printed_at->copy()->setTimezone($institutionTimezone)->format('M j, Y H:i') }}</p>
                                        <p class="text-slate-400">{{ __('By :name', ['name' => $record->printedBy?->name ?? __('Staff')]) }}</p>
                                    @endif
                                </td>

                                <td class="px-4 py-4 align-top">
                                    <p class="text-xs text-slate-800 font-medium">{{ $req->reason }}</p>
                                    <p class="mt-1 text-[11px] text-slate-500">
                                        {{ __('Requested by :name', ['name' => $req->requestedBy?->name ?? __('Staff')]) }}
                                        &middot; {{ $req->created_at?->copy()->setTimezone($institutionTimezone)->format('M j, H:i') }}
                                    </p>
                                </td>

                                <td class="px-4 py-4 align-top space-y-1">
                                    <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $req->status->badgeClass() }}">
                                        {{ $req->status->label() }}
                                    </span>

                                    @if ($req->isApproved())
                                        @if ($req->used_at !== null)
                                            <p class="text-[11px] font-semibold text-emerald-700">
                                                {{ __('Used on :date', ['date' => $req->used_at->copy()->setTimezone($institutionTimezone)->format('M j, Y H:i')]) }}
                                            </p>
                                        @else
                                            <p class="text-[11px] font-semibold text-indigo-700">
                                                {{ __('1 extra print ready at counter') }}
                                            </p>
                                        @endif
                                    @elseif ($req->isRejected() && $req->decision_notes)
                                        <p class="text-[11px] text-rose-600">{{ $req->decision_notes }}</p>
                                    @endif
                                </td>

                                <td class="px-4 py-4 align-top text-right whitespace-nowrap">
                                    @if ($req->isPending())
                                        <button
                                            type="button"
                                            wire:click="approveRequest({{ $req->id }})"
                                            class="inline-flex items-center rounded-xl bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-emerald-700 mr-2 transition"
                                        >
                                            {{ __('Approve (+1)') }}
                                        </button>
                                        <button
                                            type="button"
                                            wire:click="openDecisionModal({{ $req->id }}, 'reject')"
                                            class="inline-flex items-center rounded-xl border border-rose-200 bg-rose-50 px-3 py-1.5 text-xs font-semibold text-rose-700 hover:bg-rose-100 transition"
                                        >
                                            {{ __('Reject') }}
                                        </button>
                                    @else
                                        <span class="text-xs text-slate-400">
                                            {{ $req->approvedBy?->name ?? __('Decided') }}
                                        </span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="border-t border-slate-200 px-4 py-3">
                {{ $requests->links() }}
            </div>
        @endif
    </div>

    {{-- Decision Modal --}}
    @if ($showDecisionModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
            <div class="w-full max-w-md rounded-2xl bg-white shadow-xl border border-slate-200 overflow-hidden">
                <div class="flex items-center justify-between border-b border-slate-200 px-6 py-4">
                    <div>
                        <h3 class="text-base font-bold text-slate-900">
                            {{ $decisionMode === 'approve' ? __('Approve Reprint Allowance') : __('Reject Reprint Request') }}
                        </h3>
                        <p class="text-xs text-slate-500">{{ $decisionStudentSummary }} &middot; {{ $decisionMaterialTitle }}</p>
                    </div>
                    <button type="button" wire:click="closeDecisionModal" class="rounded-lg p-1 text-slate-400 hover:bg-slate-100">
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <form wire:submit.prevent="submitDecision" class="p-6 space-y-4">
                    <div class="rounded-xl bg-slate-50 border border-slate-200 p-3 text-xs text-slate-700">
                        <span class="font-semibold block text-slate-500 mb-0.5">{{ __('Counter Reason:') }}</span>
                        {{ $decisionRequestReason }}
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">
                            {{ $decisionMode === 'reject' ? __('Rejection Reason *') : __('Approval Note (Optional)') }}
                        </label>
                        <textarea
                            wire:model="decisionNotes"
                            rows="3"
                            placeholder="{{ $decisionMode === 'reject' ? __('State why this reprint cannot be granted...') : __('Optional verification note...') }}"
                            class="w-full rounded-xl border-slate-300 text-sm focus:border-brand-500 focus:ring-brand-500"
                        ></textarea>
                        @error('decisionNotes')
                            <p class="mt-1 text-xs text-rose-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="flex justify-end gap-3 pt-2 border-t border-slate-200">
                        <button
                            type="button"
                            wire:click="closeDecisionModal"
                            class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                        >
                            {{ __('Cancel') }}
                        </button>
                        <button
                            type="submit"
                            class="rounded-xl px-4 py-2 text-xs font-semibold text-white {{ $decisionMode === 'approve' ? 'bg-emerald-600 hover:bg-emerald-700' : 'bg-rose-600 hover:bg-rose-700' }}"
                        >
                            {{ $decisionMode === 'approve' ? __('Approve (+1 Copy)') : __('Confirm Reject') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
