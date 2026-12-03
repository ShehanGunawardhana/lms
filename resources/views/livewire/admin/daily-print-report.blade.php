<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">
    {{-- Header --}}
    <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-slate-900">{{ __('Daily Print Report & Audit Trail') }}</h1>
            <p class="mt-1 text-sm text-slate-600">
                {{ __('Period: :period (:tz)', ['period' => $overview['period_label'], 'tz' => $timezone]) }}
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <a
                href="{{ route('station.printing') }}"
                class="inline-flex items-center justify-center rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50 transition"
            >
                {{ __('Print Counter') }}
            </a>

            @hasanyrole('super_admin|admin')
                <a
                    href="{{ route('admin.reprints.index') }}"
                    class="inline-flex items-center justify-center rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50 transition"
                >
                    {{ __('Reprint Approvals') }}
                </a>
            @endhasanyrole

            <button
                type="button"
                wire:click="exportCsv"
                wire:loading.attr="disabled"
                class="inline-flex items-center justify-center rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50 transition cursor-pointer"
            >
                {{ __('Export CSV') }}
            </button>

            <button
                type="button"
                wire:click="exportXlsx"
                wire:loading.attr="disabled"
                class="inline-flex items-center justify-center rounded-xl border border-emerald-600 bg-emerald-600 px-3.5 py-2 text-sm font-semibold text-white hover:bg-emerald-700 transition cursor-pointer"
            >
                {{ __('Export Excel') }}
            </button>

            <button
                type="button"
                wire:click="exportPdf"
                wire:loading.attr="disabled"
                class="inline-flex items-center justify-center rounded-xl bg-brand-600 px-3.5 py-2 text-sm font-semibold text-white hover:bg-brand-700 transition cursor-pointer"
            >
                {{ __('Export PDF') }}
            </button>
        </div>
    </div>

    {{-- KPI Summary Strip --}}
    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-4">
        <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm">
            <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">{{ __('Transactions') }}</p>
            <p class="mt-2 text-2xl font-bold text-slate-900">{{ number_format($summary['total_transactions']) }}</p>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm">
            <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">{{ __('Total Copies') }}</p>
            <p class="mt-2 text-2xl font-bold text-indigo-700">{{ number_format($summary['total_copies']) }}</p>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm">
            <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">{{ __('Initial Copies') }}</p>
            <p class="mt-2 text-2xl font-bold text-emerald-700">{{ number_format($summary['initial_copies']) }}</p>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm">
            <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">{{ __('Reprints Used') }}</p>
            <p class="mt-2 text-2xl font-bold text-amber-700">{{ number_format($summary['reprint_copies']) }}</p>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm">
            <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">{{ __('Students Served') }}</p>
            <p class="mt-2 text-2xl font-bold text-slate-900">{{ number_format($summary['unique_students']) }}</p>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm">
            <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">{{ __('Materials Printed') }}</p>
            <p class="mt-2 text-2xl font-bold text-slate-900">{{ number_format($summary['unique_materials']) }}</p>
        </div>
    </div>

    {{-- Tabs & Filters --}}
    <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 pb-4">
            <div class="flex flex-wrap items-center gap-2">
                <button
                    type="button"
                    wire:click="setReportMode('records')"
                    class="px-4 py-2 rounded-xl text-sm font-semibold transition cursor-pointer {{ $reportMode === 'records' ? 'bg-brand-600 text-white shadow-sm' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' }}"
                >
                    {{ __('Print Activity Log') }}
                </button>
                <button
                    type="button"
                    wire:click="setReportMode('by_material')"
                    class="px-4 py-2 rounded-xl text-sm font-semibold transition cursor-pointer {{ $reportMode === 'by_material' ? 'bg-brand-600 text-white shadow-sm' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' }}"
                >
                    {{ __('Summary by Material') }}
                </button>
                <button
                    type="button"
                    wire:click="setReportMode('audit_trail')"
                    class="px-4 py-2 rounded-xl text-sm font-semibold transition cursor-pointer {{ $reportMode === 'audit_trail' ? 'bg-brand-600 text-white shadow-sm' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' }}"
                >
                    {{ __('Print Audit Trail') }}
                </button>
            </div>

            <div class="flex items-center gap-2">
                <button
                    type="button"
                    wire:click="setToday"
                    class="px-3 py-1.5 rounded-lg border border-slate-300 text-xs font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer"
                >
                    {{ __('Today') }}
                </button>
                <button
                    type="button"
                    wire:click="resetFilters"
                    class="px-3 py-1.5 rounded-lg border border-slate-300 text-xs font-semibold text-slate-600 hover:bg-slate-50 cursor-pointer"
                >
                    {{ __('Reset Filters') }}
                </button>
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3">
            <div>
                <label class="block text-xs font-semibold text-slate-600 mb-1">{{ __('From Date') }}</label>
                <input
                    type="date"
                    wire:model.live="dateFrom"
                    class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:ring-brand-500"
                />
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-600 mb-1">{{ __('To Date') }}</label>
                <input
                    type="date"
                    wire:model.live="dateTo"
                    class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:ring-brand-500"
                />
            </div>

            @if ($reportMode !== 'audit_trail')
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">{{ __('Class') }}</label>
                    <select
                        wire:model.live="classId"
                        class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:ring-brand-500"
                    >
                        <option value="">{{ __('All Classes') }}</option>
                        @foreach ($classes as $schoolClass)
                            <option value="{{ $schoolClass->id }}">{{ $schoolClass->title }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">{{ __('Staff Operator') }}</label>
                    <select
                        wire:model.live="operatorId"
                        class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:ring-brand-500"
                    >
                        <option value="">{{ __('All Operators') }}</option>
                        @foreach ($operators as $operator)
                            <option value="{{ $operator->id }}">{{ $operator->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">{{ __('Print Type') }}</label>
                    <select
                        wire:model.live="printType"
                        class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:ring-brand-500"
                    >
                        <option value="all">{{ __('All Types') }}</option>
                        <option value="initial">{{ __('Initial Only') }}</option>
                        <option value="reprint">{{ __('Reprints Only') }}</option>
                    </select>
                </div>
            @else
                <div class="lg:col-span-2">
                    <label class="block text-xs font-semibold text-slate-600 mb-1">{{ __('Audit Event') }}</label>
                    <select
                        wire:model.live="auditEvent"
                        class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:ring-brand-500"
                    >
                        <option value="all">{{ __('All Printing Events') }}</option>
                        <option value="printing.marked">{{ __('Initial Print Marked') }}</option>
                        <option value="printing.reprint_requested">{{ __('Reprint Requested') }}</option>
                        <option value="printing.reprint_approved">{{ __('Reprint Approved') }}</option>
                        <option value="printing.reprint_rejected">{{ __('Reprint Rejected') }}</option>
                        <option value="printing.reprint_used">{{ __('Approved Reprint Used') }}</option>
                    </select>
                </div>
            @endif

            <div class="{{ $reportMode === 'audit_trail' ? 'lg:col-span-2' : '' }}">
                <label class="block text-xs font-semibold text-slate-600 mb-1">{{ __('Search') }}</label>
                <input
                    type="text"
                    wire:model.live.debounce.300ms="search"
                    placeholder="{{ $reportMode === 'audit_trail' ? __('Search event, description, actor...') : __('Student, code, material, class...') }}"
                    class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:ring-brand-500"
                />
            </div>
        </div>
    </div>

    {{-- Tab 1: Print Activity Log --}}
    @if ($reportMode === 'records' && $records !== null)
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-xs uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-4 py-3 text-left font-semibold">{{ __('Printed At') }}</th>
                            <th class="px-4 py-3 text-left font-semibold">{{ __('Student') }}</th>
                            <th class="px-4 py-3 text-left font-semibold">{{ __('Class') }}</th>
                            <th class="px-4 py-3 text-left font-semibold">{{ __('Material & Month') }}</th>
                            <th class="px-4 py-3 text-left font-semibold">{{ __('Type & Copies') }}</th>
                            <th class="px-4 py-3 text-left font-semibold">{{ __('Operator') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse ($records as $record)
                            <tr class="hover:bg-slate-50/70">
                                <td class="px-4 py-3 whitespace-nowrap text-slate-700 font-mono text-xs">
                                    {{ $record->printed_at->timezone($timezone)->format('Y-m-d H:i') }}
                                </td>
                                <td class="px-4 py-3">
                                    <div class="font-semibold text-slate-900">{{ $record->student?->full_name ?? __('Student') }}</div>
                                    <div class="text-xs text-slate-500 font-mono">{{ $record->student?->student_code ?? '—' }}</div>
                                </td>
                                <td class="px-4 py-3 text-slate-700">
                                    {{ $record->schoolClass?->title ?? '—' }}
                                </td>
                                <td class="px-4 py-3">
                                    <div class="font-medium text-slate-900">{{ $record->material?->title ?? '—' }}</div>
                                    <div class="text-xs text-slate-500">{{ $record->month->format('F Y') }}</div>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="flex items-center gap-2">
                                        @if ($record->reprint_request_id !== null)
                                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-amber-100 text-amber-800">
                                                {{ __('Reprint') }}
                                            </span>
                                        @else
                                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-100 text-emerald-800">
                                                {{ __('Initial') }}
                                            </span>
                                        @endif
                                        <span class="font-semibold text-slate-800">{{ $record->copies }} {{ __('copy(ies)') }}</span>
                                    </div>
                                    @if ($record->reprintRequest !== null)
                                        <div class="mt-1 text-xs text-slate-500">
                                            {{ __('Approved by') }}: {{ $record->reprintRequest->approvedBy?->name ?? '—' }}
                                        </div>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-slate-700">
                                    {{ $record->printedBy?->name ?? __('System') }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-4 py-10 text-center text-sm text-slate-500">
                                    {{ __('No print records found for the selected filters.') }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($records->hasPages())
                <div class="px-4 py-3 border-t border-slate-200 bg-slate-50">
                    {{ $records->links() }}
                </div>
            @endif
        </div>

        {{-- Compact Staff Breakdown --}}
        @if ($byStaff->isNotEmpty())
            <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm">
                <h2 class="text-sm font-bold text-slate-800 mb-3">{{ __('Operator Breakdown') }}</h2>
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                    @foreach ($byStaff as $staffRow)
                        <div class="rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5 flex items-center justify-between">
                            <div>
                                <div class="text-sm font-semibold text-slate-800">{{ $staffRow['operator_name'] }}</div>
                                <div class="text-xs text-slate-500">{{ $staffRow['transactions'] }} {{ __('txns') }}</div>
                            </div>
                            <div class="text-right">
                                <div class="text-sm font-bold text-slate-900">{{ $staffRow['total_copies'] }} {{ __('copies') }}</div>
                                <div class="text-xs text-amber-700">{{ $staffRow['reprint_copies'] }} {{ __('reprints') }}</div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
    @endif

    {{-- Tab 2: Summary by Material & Operator --}}
    @if ($reportMode === 'by_material')
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="px-5 py-3.5 border-b border-slate-200 bg-slate-50">
                <h2 class="text-sm font-bold text-slate-800">{{ __('Handout Consumption by Material') }}</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-xs uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-4 py-3 text-left font-semibold">{{ __('Material') }}</th>
                            <th class="px-4 py-3 text-left font-semibold">{{ __('Class') }}</th>
                            <th class="px-4 py-3 text-left font-semibold">{{ __('Billing Month') }}</th>
                            <th class="px-4 py-3 text-right font-semibold">{{ __('Transactions') }}</th>
                            <th class="px-4 py-3 text-right font-semibold">{{ __('Total Copies') }}</th>
                            <th class="px-4 py-3 text-right font-semibold">{{ __('Reprint Copies') }}</th>
                            <th class="px-4 py-3 text-right font-semibold">{{ __('Unique Students') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse ($byMaterial as $row)
                            <tr class="hover:bg-slate-50/70">
                                <td class="px-4 py-3 font-semibold text-slate-900">{{ $row['material_title'] }}</td>
                                <td class="px-4 py-3 text-slate-700">{{ $row['class_title'] }}</td>
                                <td class="px-4 py-3 text-slate-600">{{ $row['month_label'] }}</td>
                                <td class="px-4 py-3 text-right font-mono text-slate-700">{{ number_format($row['transactions']) }}</td>
                                <td class="px-4 py-3 text-right font-mono font-bold text-slate-900">{{ number_format($row['total_copies']) }}</td>
                                <td class="px-4 py-3 text-right font-mono text-amber-700">{{ number_format($row['reprint_copies']) }}</td>
                                <td class="px-4 py-3 text-right font-mono text-slate-700">{{ number_format($row['unique_students']) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-4 py-10 text-center text-sm text-slate-500">
                                    {{ __('No material print activity found for this period.') }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="px-5 py-3.5 border-b border-slate-200 bg-slate-50">
                <h2 class="text-sm font-bold text-slate-800">{{ __('Summary by Staff Operator') }}</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-xs uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-4 py-3 text-left font-semibold">{{ __('Operator') }}</th>
                            <th class="px-4 py-3 text-right font-semibold">{{ __('Transactions') }}</th>
                            <th class="px-4 py-3 text-right font-semibold">{{ __('Total Copies') }}</th>
                            <th class="px-4 py-3 text-right font-semibold">{{ __('Reprint Copies') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse ($byStaff as $staffRow)
                            <tr class="hover:bg-slate-50/70">
                                <td class="px-4 py-3 font-semibold text-slate-900">{{ $staffRow['operator_name'] }}</td>
                                <td class="px-4 py-3 text-right font-mono text-slate-700">{{ number_format($staffRow['transactions']) }}</td>
                                <td class="px-4 py-3 text-right font-mono font-bold text-slate-900">{{ number_format($staffRow['total_copies']) }}</td>
                                <td class="px-4 py-3 text-right font-mono text-amber-700">{{ number_format($staffRow['reprint_copies']) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="px-4 py-8 text-center text-sm text-slate-500">
                                    {{ __('No operator activity recorded in this period.') }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    {{-- Tab 3: Immutable Print Audit Trail --}}
    @if ($reportMode === 'audit_trail' && $auditLogs !== null)
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-xs uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-4 py-3 text-left font-semibold">{{ __('Timestamp') }}</th>
                            <th class="px-4 py-3 text-left font-semibold">{{ __('Event') }}</th>
                            <th class="px-4 py-3 text-left font-semibold">{{ __('Actor') }}</th>
                            <th class="px-4 py-3 text-left font-semibold">{{ __('Subject') }}</th>
                            <th class="px-4 py-3 text-left font-semibold">{{ __('Details') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse ($auditLogs as $log)
                            @php
                                $eventName = (string) ($log->event ?? '');
                                $badgeClass = match ($eventName) {
                                    'printing.marked', 'printing.reprint_used' => 'bg-emerald-100 text-emerald-800',
                                    'printing.reprint_approved' => 'bg-sky-100 text-sky-800',
                                    'printing.reprint_rejected' => 'bg-rose-100 text-rose-800',
                                    default => 'bg-amber-100 text-amber-800',
                                };
                                $props = $log->properties?->toArray() ?? [];
                            @endphp
                            <tr class="hover:bg-slate-50/70">
                                <td class="px-4 py-3 whitespace-nowrap font-mono text-xs text-slate-700">
                                    {{ $log->created_at?->timezone($timezone)->format('Y-m-d H:i:s') ?? '—' }}
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap">
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold {{ $badgeClass }}">
                                        {{ $eventName }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-slate-800 font-medium">
                                    {{ $log->causer?->name ?? __('System') }}
                                </td>
                                <td class="px-4 py-3 font-mono text-xs text-slate-600">
                                    {{ class_basename((string) $log->subject_type) }} #{{ $log->subject_id }}
                                </td>
                                <td class="px-4 py-3 text-slate-700">
                                    <div class="font-medium text-slate-900">{{ $log->description }}</div>
                                    @if (! empty($props))
                                        <div class="mt-1 text-xs text-slate-500 font-mono break-all">
                                            {{ json_encode($props, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}
                                        </div>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-4 py-10 text-center text-sm text-slate-500">
                                    {{ __('No print audit trail events found for this period.') }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($auditLogs->hasPages())
                <div class="px-4 py-3 border-t border-slate-200 bg-slate-50">
                    {{ $auditLogs->links() }}
                </div>
            @endif
        </div>
    @endif
</div>
