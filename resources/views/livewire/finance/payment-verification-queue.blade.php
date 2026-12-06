<div class="space-y-6">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-black text-slate-900 dark:text-white tracking-tight">{{ __('Cashier & Finance Desk') }}</h1>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
                {{ __('Verify student bank payment slips, approve or reject with mandatory reason, and trigger payer notifications (§7.5)') }}
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('finance.reports') }}" class="px-3.5 py-2 rounded-xl text-xs font-bold text-emerald-700 bg-emerald-50 hover:bg-emerald-100 dark:text-emerald-300 dark:bg-emerald-950/60 dark:hover:bg-emerald-900 border border-emerald-200 dark:border-emerald-800 transition-colors">
                {{ __('Collection Report (§13)') }}
            </a>
            <a href="{{ route('finance.discounts') }}" class="px-3.5 py-2 rounded-xl text-xs font-bold text-indigo-700 bg-indigo-50 hover:bg-indigo-100 dark:text-indigo-300 dark:bg-indigo-950/60 dark:hover:bg-indigo-900 border border-indigo-200 dark:border-indigo-800 transition-colors">
                {{ __('Discounts (§7.5)') }}
            </a>
            <a href="{{ route('finance.unpaid') }}" class="px-3.5 py-2 rounded-xl text-xs font-bold text-rose-700 bg-rose-50 hover:bg-rose-100 dark:text-rose-300 dark:bg-rose-950/60 dark:hover:bg-rose-900 border border-rose-200 dark:border-rose-800 transition-colors">
                {{ __('Unpaid List & Reminders') }}
            </a>
            <a href="{{ route('student.fees') }}" class="px-3.5 py-2 rounded-xl text-xs font-bold text-slate-700 bg-white hover:bg-slate-50 dark:text-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 border border-slate-200 dark:border-slate-700 transition-colors">
                {{ __('Submit Walk-in Slip') }}
            </a>
        </div>
    </div>

    <!-- Flash Banners -->
    @if (session('success'))
        <div class="p-4 rounded-2xl bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800 text-xs font-semibold text-emerald-800 dark:text-emerald-300 flex items-center justify-between">
            <span>{{ session('success') }}</span>
            <button type="button" onclick="this.parentElement.remove()" class="text-emerald-500 hover:text-emerald-700">&times;</button>
        </div>
    @endif

    @if (session('info'))
        <div class="p-4 rounded-2xl bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800 text-xs font-semibold text-amber-800 dark:text-amber-300 flex items-center justify-between">
            <span>{{ session('info') }}</span>
            <button type="button" onclick="this.parentElement.remove()" class="text-amber-500 hover:text-amber-700">&times;</button>
        </div>
    @endif

    <!-- Finance KPI Cards -->
    <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
        <x-card class="border-l-4 border-l-amber-500">
            <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">{{ __('Slips Pending Review') }}</p>
            <p class="text-2xl font-black text-amber-600 dark:text-amber-400 mt-1">{{ $metrics['pending_count'] }}</p>
            <p class="text-[10px] text-slate-400 mt-0.5">{{ __('Awaiting cashier confirmation') }}</p>
        </x-card>

        <x-card class="border-l-4 border-l-emerald-500">
            <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">{{ __('Today\'s Collections') }}</p>
            <p class="text-2xl font-black text-emerald-600 dark:text-emerald-400 mt-1">{{ number_format((float) $metrics['approved_today_amount'], 2) }}</p>
            <p class="text-[10px] text-slate-400 mt-0.5">{{ __(':count receipts verified today', ['count' => $metrics['approved_today_count']]) }}</p>
        </x-card>

        <x-card class="border-l-4 border-l-brand-600">
            <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">{{ __('Selected Month Verified') }}</p>
            <p class="text-2xl font-black text-slate-900 dark:text-white mt-1">{{ number_format((float) $metrics['month_collected_amount'], 2) }}</p>
            <p class="text-[10px] text-slate-400 mt-0.5">{{ __('Approved monthly collections') }}</p>
        </x-card>

        <x-card class="border-l-4 border-l-rose-500">
            <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">{{ __('Rejected Slips') }}</p>
            <p class="text-2xl font-black text-rose-600 dark:text-rose-400 mt-1">{{ $metrics['rejected_count'] }}</p>
            <p class="text-[10px] text-slate-400 mt-0.5">{{ __('Returned with reason') }}</p>
        </x-card>
    </div>

    <!-- Cashier Analytics Charts (Chart.js) -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <x-chart
            id="cashier-daily-collections"
            type="bar"
            :title="__('7-Day Verified Collections')"
            :subtitle="__('Approved bank slip and cash receipts per day')"
            :labels="$charts['daily_collections']['labels']"
            :datasets="$charts['daily_collections']['datasets']"
        />

        <x-chart
            id="cashier-slip-statuses"
            type="doughnut"
            :title="__('Slip Verification Breakdown')"
            :subtitle="__('Pending, approved, and rejected slips for selected scope')"
            :labels="$charts['slip_statuses']['labels']"
            :datasets="$charts['slip_statuses']['datasets']"
        />
    </div>

    <!-- Tabs & Filters -->
    <x-card>
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 border-b border-slate-200 dark:border-slate-800 pb-4 mb-4">
            <div class="inline-flex flex-wrap gap-1.5 bg-slate-100 dark:bg-slate-800/80 p-1 rounded-xl">
                <button
                    type="button"
                    wire:click="setStatusTab('pending')"
                    class="px-3.5 py-2 rounded-lg text-xs font-bold transition-all cursor-pointer inline-flex items-center gap-1.5 {{ $statusTab === 'pending' ? 'bg-white dark:bg-slate-900 text-slate-900 dark:text-white shadow-sm' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white' }}"
                >
                    <span>{{ __('Pending Verification') }}</span>
                    @if ($metrics['pending_count'] > 0)
                        <span class="px-1.5 py-0.5 rounded-full text-[10px] font-black bg-amber-100 text-amber-700 dark:bg-amber-900 dark:text-amber-300">
                            {{ $metrics['pending_count'] }}
                        </span>
                    @endif
                </button>
                <button
                    type="button"
                    wire:click="setStatusTab('approved')"
                    class="px-3.5 py-2 rounded-lg text-xs font-bold transition-all cursor-pointer {{ $statusTab === 'approved' ? 'bg-white dark:bg-slate-900 text-slate-900 dark:text-white shadow-sm' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white' }}"
                >
                    {{ __('Approved') }}
                </button>
                <button
                    type="button"
                    wire:click="setStatusTab('rejected')"
                    class="px-3.5 py-2 rounded-lg text-xs font-bold transition-all cursor-pointer {{ $statusTab === 'rejected' ? 'bg-white dark:bg-slate-900 text-slate-900 dark:text-white shadow-sm' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white' }}"
                >
                    {{ __('Rejected') }}
                </button>
                <button
                    type="button"
                    wire:click="setStatusTab('all')"
                    class="px-3.5 py-2 rounded-lg text-xs font-bold transition-all cursor-pointer {{ $statusTab === 'all' ? 'bg-white dark:bg-slate-900 text-slate-900 dark:text-white shadow-sm' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white' }}"
                >
                    {{ __('All Slips') }}
                </button>
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 text-xs items-end">
            <div>
                <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">{{ __('Search') }}</label>
                <input
                    type="text"
                    wire:model.live.debounce.300ms="search"
                    placeholder="{{ __('Student name, ID code, or Ref #...') }}"
                    class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2"
                />
            </div>

            <div>
                <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">{{ __('Class') }}</label>
                <select wire:model.live="classId" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2">
                    <option value="">{{ __('All Classes') }}</option>
                    @foreach ($classes as $cls)
                        <option value="{{ $cls->id }}">{{ $cls->title }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">{{ __('Billing Month') }}</label>
                <input
                    type="month"
                    wire:model.live="monthFilter"
                    class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2"
                />
            </div>

            <div>
                <button type="button" wire:click="resetFilters" class="w-full px-3 py-2 rounded-xl text-xs font-bold text-slate-600 dark:text-slate-300 bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 transition-colors cursor-pointer">
                    {{ __('Reset Filters') }}
                </button>
            </div>
        </div>
    </x-card>

    <!-- Verification Queue Table -->
    <x-card :title="__('Submitted Payment Slips Ledger')">
        <div class="overflow-x-auto -mx-6">
            <table class="w-full text-left border-collapse min-w-[920px] text-xs">
                <thead>
                    <tr class="border-b border-slate-200 dark:border-slate-800 text-[11px] font-bold text-slate-400 uppercase tracking-wider bg-slate-50/50 dark:bg-slate-900/50">
                        <th class="py-3 px-6">{{ __('Student / Code') }}</th>
                        <th class="py-3 px-4">{{ __('Class & Month') }}</th>
                        <th class="py-3 px-4">{{ __('Payable Amount') }}</th>
                        <th class="py-3 px-4">{{ __('Deposit Slip & Ref #') }}</th>
                        <th class="py-3 px-4">{{ __('Status') }}</th>
                        <th class="py-3 px-4">{{ __('Submitted') }}</th>
                        <th class="py-3 px-6 text-right">{{ __('Actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800/60">
                    @forelse ($payments as $payment)
                        <tr class="hover:bg-slate-50/60 dark:hover:bg-slate-800/30 transition-colors">
                            <td class="py-3.5 px-6">
                                <p class="font-bold text-slate-900 dark:text-white">{{ $payment->student?->full_name ?? '—' }}</p>
                                <p class="font-mono text-[10px] text-slate-400">{{ $payment->student?->student_code ?? '' }}</p>
                            </td>
                            <td class="py-3.5 px-4">
                                <p class="font-semibold text-slate-800 dark:text-slate-200">{{ $payment->schoolClass?->title ?? '—' }}</p>
                                <p class="text-[11px] text-slate-400">{{ $payment->month->format('F Y') }}</p>
                            </td>
                            <td class="py-3.5 px-4">
                                <p class="font-mono font-bold text-slate-900 dark:text-white">{{ number_format((float) $payment->amount, 2) }}</p>
                                @if ((float) $payment->discount_amount > 0)
                                    <p class="text-[10px] text-emerald-600 dark:text-emerald-400">{{ __('Disc: -:disc', ['disc' => number_format((float) $payment->discount_amount, 2)]) }}</p>
                                @endif
                            </td>
                            <td class="py-3.5 px-4">
                                @if ($payment->slipFile)
                                    <a href="{{ route('files.download', $payment->slipFile->uuid) }}" target="_blank" class="text-brand-600 hover:underline font-bold inline-flex items-center gap-1">
                                        {{ __('View Slip') }}
                                    </a>
                                @else
                                    <span class="text-slate-400">—</span>
                                @endif
                                @if (! empty($payment->reference_no))
                                    <p class="font-mono text-[10px] text-slate-500 dark:text-slate-400 mt-0.5">{{ __('Ref:') }} {{ $payment->reference_no }}</p>
                                @endif
                            </td>
                            <td class="py-3.5 px-4">
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold {{ $payment->status->badgeClass() }}">
                                    {{ $payment->status->label() }}
                                </span>
                                @if ($payment->isRejected() && ! empty($payment->reject_reason))
                                    <p class="text-[10px] text-rose-600 dark:text-rose-400 mt-1 max-w-[200px] truncate" title="{{ $payment->reject_reason }}">
                                        {{ $payment->reject_reason }}
                                    </p>
                                @elseif ($payment->reviewedBy)
                                    <p class="text-[10px] text-slate-400 mt-0.5">{{ $payment->reviewedBy->name }}</p>
                                @endif
                            </td>
                            <td class="py-3.5 px-4 text-slate-500 dark:text-slate-400">
                                <p>{{ $payment->submitted_at?->format('Y-m-d H:i') ?? '—' }}</p>
                                @if ($payment->submittedBy)
                                    <p class="text-[10px] text-slate-400">{{ $payment->submittedBy->name }}</p>
                                @endif
                            </td>
                            <td class="py-3.5 px-6 text-right space-x-2 whitespace-nowrap">
                                @if ($payment->isPending())
                                    <button
                                        type="button"
                                        wire:click="approvePayment({{ $payment->id }})"
                                        class="px-2.5 py-1.5 rounded-lg text-[11px] font-bold text-white bg-emerald-600 hover:bg-emerald-500 shadow-xs transition-colors cursor-pointer"
                                    >
                                        {{ __('Approve') }}
                                    </button>
                                    <button
                                        type="button"
                                        wire:click="openReviewModal({{ $payment->id }})"
                                        class="px-2.5 py-1.5 rounded-lg text-[11px] font-bold text-rose-700 bg-rose-50 hover:bg-rose-100 dark:text-rose-300 dark:bg-rose-950/60 dark:hover:bg-rose-900 border border-rose-200 dark:border-rose-800 transition-colors cursor-pointer"
                                    >
                                        {{ __('Inspect / Reject') }}
                                    </button>
                                @else
                                    @if ($payment->isApproved() && $payment->receipt)
                                        <a
                                            href="{{ route('finance.receipts.download', $payment->receipt) }}"
                                            target="_blank"
                                            class="px-2.5 py-1.5 rounded-lg text-[11px] font-bold text-emerald-700 bg-emerald-50 hover:bg-emerald-100 dark:text-emerald-300 dark:bg-emerald-950/60 dark:hover:bg-emerald-900 border border-emerald-200 dark:border-emerald-800 transition-colors"
                                        >
                                            {{ __('Receipt :num', ['num' => $payment->receipt->number]) }}
                                        </a>
                                    @endif
                                    <button
                                        type="button"
                                        wire:click="openReviewModal({{ $payment->id }})"
                                        class="text-xs font-bold text-brand-600 hover:text-brand-500 cursor-pointer"
                                    >
                                        {{ __('Details') }}
                                    </button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="py-10 text-center text-slate-400">
                                {{ __('No payment slips match the current filter.') }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="mt-4">
            {{ $payments->links() }}
        </div>
    </x-card>

    <!-- Inspect / Verify / Reject Modal -->
    @if ($showReviewModal && $reviewingPayment)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/60 backdrop-blur-xs">
            <div class="w-full max-w-2xl rounded-3xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 shadow-2xl overflow-hidden">
                <div class="px-6 py-4 border-b border-slate-200 dark:border-slate-800 flex items-center justify-between">
                    <div>
                        <h3 class="text-base font-black text-slate-900 dark:text-white">
                            {{ __('Review Payment Slip #:id', ['id' => $reviewingPayment->id]) }}
                        </h3>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400">
                            {{ $reviewingPayment->student?->full_name }} ({{ $reviewingPayment->student?->student_code }}) &bull; {{ $reviewingPayment->schoolClass?->title }} ({{ $reviewingPayment->month->format('F Y') }})
                        </p>
                    </div>
                    <button type="button" wire:click="closeReviewModal" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 text-xl font-bold cursor-pointer">&times;</button>
                </div>

                <div class="p-6 space-y-5 max-h-[80vh] overflow-y-auto text-xs">
                    @error('reviewModal')
                        <div class="p-3 rounded-xl bg-rose-50 dark:bg-rose-950/50 border border-rose-200 dark:border-rose-800 text-rose-700 dark:text-rose-300 font-semibold">
                            {{ $message }}
                        </div>
                    @enderror

                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 p-3.5 rounded-2xl bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700">
                        <div>
                            <p class="text-[10px] font-bold uppercase text-slate-400">{{ __('Base Fee') }}</p>
                            <p class="font-bold text-slate-800 dark:text-slate-200 mt-0.5">{{ number_format((float) $reviewingPayment->base_amount, 2) }}</p>
                        </div>
                        <div>
                            <p class="text-[10px] font-bold uppercase text-slate-400">{{ __('Discounts') }}</p>
                            <p class="font-bold text-emerald-600 dark:text-emerald-400 mt-0.5">-{{ number_format((float) $reviewingPayment->discount_amount, 2) }}</p>
                        </div>
                        <div>
                            <p class="text-[10px] font-bold uppercase text-slate-400">{{ __('Net Amount') }}</p>
                            <p class="text-sm font-black text-brand-600 dark:text-brand-400 mt-0.5">{{ number_format((float) $reviewingPayment->amount, 2) }}</p>
                        </div>
                        <div>
                            <p class="text-[10px] font-bold uppercase text-slate-400">{{ __('Reference No') }}</p>
                            <p class="font-mono font-bold text-slate-800 dark:text-slate-200 mt-0.5">{{ $reviewingPayment->reference_no ?? '—' }}</p>
                        </div>
                    </div>

                    @if (! empty($reviewingPayment->notes))
                        <div class="p-3 rounded-xl bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-700">
                            <p class="text-[10px] font-bold uppercase text-slate-400 mb-1">{{ __('Notes') }}</p>
                            <p class="text-slate-700 dark:text-slate-300 whitespace-pre-line">{{ $reviewingPayment->notes }}</p>
                        </div>
                    @endif

                    <!-- Slip Document Preview -->
                    <div class="rounded-2xl border border-slate-200 dark:border-slate-700 p-4 space-y-3">
                        <div class="flex items-center justify-between">
                            <span class="text-[11px] font-bold uppercase text-slate-500 dark:text-slate-400">{{ __('Uploaded Deposit Slip') }}</span>
                            @if ($reviewingPayment->slipFile)
                                <a href="{{ route('files.download', $reviewingPayment->slipFile->uuid) }}" target="_blank" class="text-xs font-bold text-brand-600 hover:underline">
                                    {{ __('Open Original File') }} &rarr;
                                </a>
                            @endif
                        </div>
                        @if ($reviewingPayment->slipFile && $reviewingPayment->slipFile->isImage())
                            <div class="rounded-xl overflow-hidden bg-slate-100 dark:bg-slate-950 border border-slate-200 dark:border-slate-800 max-h-64 flex items-center justify-center">
                                <img src="{{ route('files.download', $reviewingPayment->slipFile->uuid) }}" alt="{{ __('Payment Slip') }}" class="max-h-64 object-contain" />
                            </div>
                        @elseif ($reviewingPayment->slipFile)
                            <div class="p-4 rounded-xl bg-slate-50 dark:bg-slate-800 text-center text-slate-600 dark:text-slate-300">
                                {{ $reviewingPayment->slipFile->original_name }} ({{ strtoupper($reviewingPayment->slipFile->extension) }})
                            </div>
                        @endif
                    </div>

                    @if ($reviewingPayment->isPending())
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 pt-2">
                            <!-- Approve Box -->
                            <div class="p-4 rounded-2xl border border-emerald-200 dark:border-emerald-800 bg-emerald-50/40 dark:bg-emerald-950/20 space-y-3">
                                <p class="font-bold text-emerald-800 dark:text-emerald-300">{{ __('Approve & Verify Payment') }}</p>
                                <input
                                    type="text"
                                    wire:model="reviewNote"
                                    placeholder="{{ __('Optional cashier verification note...') }}"
                                    class="w-full text-xs rounded-xl border border-emerald-200 dark:border-emerald-800 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2"
                                />
                                <button
                                    type="button"
                                    wire:click="approvePayment"
                                    wire:loading.attr="disabled"
                                    class="w-full px-4 py-2.5 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-500 shadow-sm transition-colors cursor-pointer"
                                >
                                    {{ __('Confirm Approval & Notify Payer') }}
                                </button>
                            </div>

                            <!-- Reject Box -->
                            <div class="p-4 rounded-2xl border border-rose-200 dark:border-rose-800 bg-rose-50/40 dark:bg-rose-950/20 space-y-3">
                                <p class="font-bold text-rose-800 dark:text-rose-300">{{ __('Reject Slip (Reason Required)') }}</p>
                                <textarea
                                    wire:model="rejectReason"
                                    rows="2"
                                    placeholder="{{ __('Explain clearly why the slip is rejected (e.g. blurry amount, wrong month)...') }}"
                                    class="w-full text-xs rounded-xl border border-rose-200 dark:border-rose-800 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2"
                                ></textarea>
                                @error('rejectReason')
                                    <p class="text-[11px] text-rose-600 font-semibold">{{ $message }}</p>
                                @enderror
                                <button
                                    type="button"
                                    wire:click="rejectPayment"
                                    wire:loading.attr="disabled"
                                    class="w-full px-4 py-2.5 rounded-xl text-xs font-bold text-white bg-rose-600 hover:bg-rose-500 shadow-sm transition-colors cursor-pointer"
                                >
                                    {{ __('Reject with Reason & Notify Payer') }}
                                </button>
                            </div>
                        </div>
                    @elseif ($reviewingPayment->isRejected())
                        <div class="p-3.5 rounded-xl bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800 text-rose-800 dark:text-rose-200">
                            <p class="font-bold">{{ __('Rejected by :user on :date', ['user' => $reviewingPayment->reviewedBy?->name ?? __('Cashier'), 'date' => $reviewingPayment->reviewed_at?->format('Y-m-d H:i') ?? '—']) }}</p>
                            <p class="mt-1">{{ $reviewingPayment->reject_reason }}</p>
                        </div>
                    @elseif ($reviewingPayment->isApproved())
                        <div class="p-3.5 rounded-xl bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800 text-emerald-800 dark:text-emerald-200">
                            <p class="font-bold">{{ __('Approved by :user on :date', ['user' => $reviewingPayment->reviewedBy?->name ?? __('Cashier'), 'date' => $reviewingPayment->reviewed_at?->format('Y-m-d H:i') ?? '—']) }}</p>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    @endif
</div>
