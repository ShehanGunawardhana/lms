<div class="space-y-6">
    <!-- Header -->
    <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-black text-slate-900 dark:text-white tracking-tight">{{ __('Monthly Fee Collection & Unpaid Report (§13)') }}</h1>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
                {{ __('Track monthly expected revenue, verified collections, concessions, recovery rates, and outstanding balances with CSV/XLSX/PDF exports.') }}
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('finance.payments') }}" class="px-3.5 py-2 rounded-xl text-xs font-bold text-slate-700 bg-white hover:bg-slate-50 dark:text-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 border border-slate-200 dark:border-slate-700 transition-colors">
                &larr; {{ __('Verification Queue') }}
            </a>
            <a href="{{ route('finance.unpaid') }}" class="px-3.5 py-2 rounded-xl text-xs font-bold text-rose-700 bg-rose-50 hover:bg-rose-100 dark:text-rose-300 dark:bg-rose-950/60 dark:hover:bg-rose-900 border border-rose-200 dark:border-rose-800 transition-colors">
                {{ __('Send Unpaid Reminders') }}
            </a>
        </div>
    </div>

    <!-- Financial KPI Strip -->
    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-4">
        <x-card class="border-l-4 border-l-slate-600">
            <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">{{ __('Expected Net') }}</p>
            <p class="text-2xl font-black text-slate-900 dark:text-white mt-1">{{ number_format((float) $summary['expected_net_total'], 2) }}</p>
            <p class="text-[10px] text-slate-400 mt-0.5">{{ $overview['month_label'] }}</p>
        </x-card>

        <x-card class="border-l-4 border-l-emerald-500">
            <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">{{ __('Collected') }}</p>
            <p class="text-2xl font-black text-emerald-600 dark:text-emerald-400 mt-1">{{ number_format((float) $summary['collected_total'], 2) }}</p>
            <p class="text-[10px] text-slate-400 mt-0.5">{{ __(':count paid', ['count' => $summary['paid_count']]) }}</p>
        </x-card>

        <x-card class="border-l-4 border-l-amber-500">
            <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">{{ __('Pending Review') }}</p>
            <p class="text-2xl font-black text-amber-600 dark:text-amber-400 mt-1">{{ number_format((float) $summary['pending_total'], 2) }}</p>
            <p class="text-[10px] text-slate-400 mt-0.5">{{ __(':count slips', ['count' => $summary['pending_count']]) }}</p>
        </x-card>

        <x-card class="border-l-4 border-l-rose-500">
            <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">{{ __('Outstanding Due') }}</p>
            <p class="text-2xl font-black text-rose-600 dark:text-rose-400 mt-1">{{ number_format((float) $summary['outstanding_total'], 2) }}</p>
            <p class="text-[10px] text-slate-400 mt-0.5">{{ __(':unpaid unpaid, :rej rej', ['unpaid' => $summary['unpaid_count'], 'rej' => $summary['rejected_count']]) }}</p>
        </x-card>

        <x-card class="border-l-4 border-l-indigo-500">
            <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">{{ __('Concessions') }}</p>
            <p class="text-2xl font-black text-indigo-600 dark:text-indigo-400 mt-1">{{ number_format((float) $summary['discount_total'], 2) }}</p>
            <p class="text-[10px] text-slate-400 mt-0.5">{{ __(':exempt exempt', ['exempt' => $summary['exempt_count']]) }}</p>
        </x-card>

        <x-card class="border-l-4 border-l-brand-600">
            <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">{{ __('Recovery Rate') }}</p>
            <p class="text-2xl font-black text-brand-600 dark:text-brand-400 mt-1">{{ number_format((float) $summary['collection_rate'], 1) }}%</p>
            <p class="text-[10px] text-slate-400 mt-0.5">{{ __('Verified vs expected') }}</p>
        </x-card>
    </div>

    <!-- Tabs, Exports & Filters -->
    <x-card>
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 border-b border-slate-200 dark:border-slate-800 pb-4 mb-4">
            <div class="inline-flex flex-wrap gap-1.5 bg-slate-100 dark:bg-slate-800/80 p-1 rounded-xl">
                <button
                    type="button"
                    wire:click="setReportMode('class_summary')"
                    class="px-3.5 py-2 rounded-lg text-xs font-bold transition-all cursor-pointer {{ $reportMode === 'class_summary' ? 'bg-white dark:bg-slate-900 text-slate-900 dark:text-white shadow-sm' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white' }}"
                >
                    {{ __('By Class Summary') }}
                </button>
                <button
                    type="button"
                    wire:click="setReportMode('collections')"
                    class="px-3.5 py-2 rounded-lg text-xs font-bold transition-all cursor-pointer {{ $reportMode === 'collections' ? 'bg-white dark:bg-slate-900 text-slate-900 dark:text-white shadow-sm' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white' }}"
                >
                    {{ __('Collected Receipts (:count)', ['count' => $summary['paid_count']]) }}
                </button>
                <button
                    type="button"
                    wire:click="setReportMode('unpaid')"
                    class="px-3.5 py-2 rounded-lg text-xs font-bold transition-all cursor-pointer {{ $reportMode === 'unpaid' ? 'bg-white dark:bg-slate-900 text-slate-900 dark:text-white shadow-sm' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white' }}"
                >
                    {{ __('Unpaid Students (:count)', ['count' => $summary['unpaid_count'] + $summary['rejected_count']]) }}
                </button>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <span class="text-[11px] font-bold uppercase text-slate-400 mr-1">{{ __('Export (§13):') }}</span>
                <button type="button" wire:click="exportCsv" class="px-3 py-1.5 rounded-lg text-xs font-bold bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 transition-colors cursor-pointer">
                    CSV
                </button>
                <button type="button" wire:click="exportXlsx" class="px-3 py-1.5 rounded-lg text-xs font-bold bg-emerald-50 hover:bg-emerald-100 dark:bg-emerald-950/60 dark:hover:bg-emerald-900 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800 transition-colors cursor-pointer">
                    XLSX
                </button>
                <button type="button" wire:click="exportPdf" class="px-3 py-1.5 rounded-lg text-xs font-bold bg-rose-50 hover:bg-rose-100 dark:bg-rose-950/60 dark:hover:bg-rose-900 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-800 transition-colors cursor-pointer">
                    PDF
                </button>
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 text-xs items-end">
            <div>
                <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">{{ __('Billing Month') }}</label>
                <input type="month" wire:model.live="month" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2" />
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
                <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">{{ __('Search') }}</label>
                <input
                    type="text"
                    wire:model.live.debounce.300ms="search"
                    placeholder="{{ __('Student, receipt #, or Ref #...') }}"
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

    <!-- Report Content Area -->
    @if ($reportMode === 'class_summary')
        <x-card :title="__('Monthly Collection Breakdown by Class — :month', ['month' => $overview['month_label']])">
            <div class="overflow-x-auto -mx-6">
                <table class="w-full text-left border-collapse min-w-[920px] text-xs">
                    <thead>
                        <tr class="border-b border-slate-200 dark:border-slate-800 text-[11px] font-bold text-slate-400 uppercase tracking-wider bg-slate-50/50 dark:bg-slate-900/50">
                            <th class="py-3 px-6">{{ __('Class & Teacher') }}</th>
                            <th class="py-3 px-4 text-right">{{ __('Fee Rate') }}</th>
                            <th class="py-3 px-4 text-center">{{ __('Paid / Billable') }}</th>
                            <th class="py-3 px-4 text-center">{{ __('Due') }}</th>
                            <th class="py-3 px-4 text-center">{{ __('Exempt') }}</th>
                            <th class="py-3 px-4 text-right">{{ __('Expected Net') }}</th>
                            <th class="py-3 px-4 text-right">{{ __('Collected') }}</th>
                            <th class="py-3 px-4 text-right">{{ __('Outstanding') }}</th>
                            <th class="py-3 px-4 text-right">{{ __('Recovery') }}</th>
                            <th class="py-3 px-6 text-right">{{ __('Actions') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800/60">
                        @forelse ($classRows as $row)
                            <tr class="hover:bg-slate-50/60 dark:hover:bg-slate-800/30 transition-colors">
                                <td class="py-3.5 px-6">
                                    <p class="font-bold text-slate-900 dark:text-white">{{ $row['class_title'] }}</p>
                                    <p class="text-[11px] text-slate-400">{{ $row['subject'] }} &bull; {{ $row['teacher_name'] }}</p>
                                </td>
                                <td class="py-3.5 px-4 text-right font-mono text-slate-600 dark:text-slate-300">{{ number_format((float) $row['fee_amount'], 2) }}</td>
                                <td class="py-3.5 px-4 text-center font-bold text-emerald-600 dark:text-emerald-400">{{ $row['paid_count'] }} / {{ $row['billable_students'] }}</td>
                                <td class="py-3.5 px-4 text-center font-bold text-rose-600 dark:text-rose-400">{{ $row['unpaid_count'] + $row['rejected_count'] }}</td>
                                <td class="py-3.5 px-4 text-center font-semibold text-indigo-600 dark:text-indigo-400">{{ $row['exempt_students'] }}</td>
                                <td class="py-3.5 px-4 text-right font-mono font-semibold text-slate-800 dark:text-slate-200">{{ number_format((float) $row['expected_total'], 2) }}</td>
                                <td class="py-3.5 px-4 text-right font-mono font-bold text-emerald-600 dark:text-emerald-400">{{ number_format((float) $row['collected_total'], 2) }}</td>
                                <td class="py-3.5 px-4 text-right font-mono font-bold text-rose-600 dark:text-rose-400">{{ number_format((float) $row['outstanding_total'], 2) }}</td>
                                <td class="py-3.5 px-4 text-right">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-black {{ $row['collection_rate'] >= 80 ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300' : ($row['collection_rate'] >= 50 ? 'bg-amber-100 text-amber-700 dark:bg-amber-950/60 dark:text-amber-300' : 'bg-rose-100 text-rose-700 dark:bg-rose-950/60 dark:text-rose-300') }}">
                                        {{ number_format((float) $row['collection_rate'], 1) }}%
                                    </span>
                                </td>
                                <td class="py-3.5 px-6 text-right">
                                    <button type="button" wire:click="inspectClassCollections({{ $row['class_id'] }})" class="text-xs font-bold text-brand-600 hover:text-brand-500 cursor-pointer">
                                        {{ __('Receipts') }} &rarr;
                                    </button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="10" class="py-10 text-center text-slate-400">
                                    {{ __('No classes found matching your filters.') }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-card>
    @elseif ($reportMode === 'collections')
        <x-card :title="__('Verified Fee Receipts Ledger — :month', ['month' => $overview['month_label']])">
            <div class="overflow-x-auto -mx-6">
                <table class="w-full text-left border-collapse min-w-[900px] text-xs">
                    <thead>
                        <tr class="border-b border-slate-200 dark:border-slate-800 text-[11px] font-bold text-slate-400 uppercase tracking-wider bg-slate-50/50 dark:bg-slate-900/50">
                            <th class="py-3 px-6">{{ __('Receipt #') }}</th>
                            <th class="py-3 px-4">{{ __('Student') }}</th>
                            <th class="py-3 px-4">{{ __('Class') }}</th>
                            <th class="py-3 px-4 text-right">{{ __('Discount') }}</th>
                            <th class="py-3 px-4 text-right">{{ __('Collected') }}</th>
                            <th class="py-3 px-4">{{ __('Reference No') }}</th>
                            <th class="py-3 px-6">{{ __('Verified By / At') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800/60">
                        @if ($collections && $collections->count() > 0)
                            @foreach ($collections as $p)
                                <tr class="hover:bg-slate-50/60 dark:hover:bg-slate-800/30 transition-colors">
                                    <td class="py-3.5 px-6">
                                        @if ($p->receipt)
                                            <a href="{{ route('finance.receipts.download', $p->receipt) }}" target="_blank" class="font-mono font-bold text-emerald-600 hover:underline">
                                                {{ $p->receipt->number }}
                                            </a>
                                        @else
                                            <span class="text-slate-400">—</span>
                                        @endif
                                    </td>
                                    <td class="py-3.5 px-4">
                                        <p class="font-bold text-slate-900 dark:text-white">{{ $p->student?->full_name ?? '—' }}</p>
                                        <p class="font-mono text-[10px] text-slate-400">{{ $p->student?->student_code ?? '' }}</p>
                                    </td>
                                    <td class="py-3.5 px-4 font-semibold text-slate-700 dark:text-slate-300">{{ $p->schoolClass?->title ?? '—' }}</td>
                                    <td class="py-3.5 px-4 text-right font-mono text-indigo-600 dark:text-indigo-400">{{ number_format((float) $p->discount_amount, 2) }}</td>
                                    <td class="py-3.5 px-4 text-right font-mono font-bold text-emerald-600 dark:text-emerald-400">{{ number_format((float) $p->amount, 2) }}</td>
                                    <td class="py-3.5 px-4 font-mono text-slate-500 dark:text-slate-400">{{ $p->reference_no ?? '—' }}</td>
                                    <td class="py-3.5 px-6 text-slate-500 dark:text-slate-400">
                                        <p>{{ $p->reviewedBy?->name ?? '—' }}</p>
                                        <p class="text-[10px]">{{ $p->reviewed_at?->format('Y-m-d H:i') ?? '—' }}</p>
                                    </td>
                                </tr>
                            @endforeach
                        @else
                            <tr>
                                <td colspan="7" class="py-10 text-center text-slate-400">
                                    {{ __('No verified fee collections found for the selected filters.') }}
                                </td>
                            </tr>
                        @endif
                    </tbody>
                </table>
            </div>

            @if ($collections)
                <div class="mt-4">
                    {{ $collections->links() }}
                </div>
            @endif
        </x-card>
    @else
        <x-card :title="__('Unpaid & Rejected Enrollments — :month', ['month' => $overview['month_label']])">
            <div class="overflow-x-auto -mx-6">
                <table class="w-full text-left border-collapse min-w-[820px] text-xs">
                    <thead>
                        <tr class="border-b border-slate-200 dark:border-slate-800 text-[11px] font-bold text-slate-400 uppercase tracking-wider bg-slate-50/50 dark:bg-slate-900/50">
                            <th class="py-3 px-6">{{ __('Student') }}</th>
                            <th class="py-3 px-4">{{ __('Class') }}</th>
                            <th class="py-3 px-4 text-right">{{ __('Concessions') }}</th>
                            <th class="py-3 px-4 text-right">{{ __('Net Due') }}</th>
                            <th class="py-3 px-4">{{ __('Status') }}</th>
                            <th class="py-3 px-6">{{ __('Grace Deadline') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800/60">
                        @forelse ($unpaidSlots as $slot)
                            @php
                                /** @var \App\Models\Student $st */
                                $st = $slot['student'];
                                /** @var \App\Models\SchoolClass $cls */
                                $cls = $slot['school_class'];
                                /** @var \App\Enums\PaymentStatus $stStatus */
                                $stStatus = $slot['status'];
                                $calc = $slot['calculation'];
                            @endphp
                            <tr class="hover:bg-slate-50/60 dark:hover:bg-slate-800/30 transition-colors">
                                <td class="py-3.5 px-6">
                                    <p class="font-bold text-slate-900 dark:text-white">{{ $st->full_name }}</p>
                                    <p class="font-mono text-[10px] text-slate-400">{{ $st->student_code }}</p>
                                </td>
                                <td class="py-3.5 px-4 font-semibold text-slate-700 dark:text-slate-300">{{ $cls->title }}</td>
                                <td class="py-3.5 px-4 text-right font-mono text-indigo-600 dark:text-indigo-400">{{ number_format((float) $calc['discount_total'], 2) }}</td>
                                <td class="py-3.5 px-4 text-right font-mono font-bold text-rose-600 dark:text-rose-400">{{ number_format((float) $calc['net_amount'], 2) }}</td>
                                <td class="py-3.5 px-4">
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold {{ $stStatus->badgeClass() }}">
                                        {{ $stStatus->label() }}
                                    </span>
                                </td>
                                <td class="py-3.5 px-6 text-slate-500 dark:text-slate-400">{{ $calc['grace_ends_on']->format('Y-m-d') }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="py-10 text-center text-slate-400">
                                    {{ __('All billable students have cleared their fees for this month.') }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-card>
    @endif
</div>
