<div class="space-y-6">
    <!-- Header -->
    <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-slate-900 dark:text-white tracking-tight">
                {{ __('Bulk CSV Import & Export') }}
            </h1>
            <p class="text-sm text-slate-500 dark:text-slate-400 mt-1">
                {{ __('Upload CSV files with full row-level validation preview before committing students, parents, classes, or enrollments, or export filtered institution data.') }}
            </p>
        </div>

        <button
            type="button"
            wire:click="downloadTemplate"
            class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-xs font-semibold text-slate-700 dark:text-slate-200 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-700 transition-colors cursor-pointer self-start lg:self-auto"
        >
            <span>{{ __('Download Sample CSV Template') }}</span>
        </button>
    </div>

    @if (session()->has('success'))
        <div class="rounded-2xl bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800 px-4 py-3 text-sm font-medium text-emerald-800 dark:text-emerald-200">
            {{ session('success') }}
        </div>
    @endif

    <!-- Entity Switcher Tabs -->
    <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-2 flex flex-wrap gap-2">
        @php
            $entities = [
                'students' => __('Students'),
                'parents' => __('Parents & Guardians'),
                'classes' => __('Classes & Groups'),
                'enrollments' => __('Class Enrollments'),
            ];
        @endphp

        @foreach ($entities as $key => $label)
            <button
                type="button"
                wire:click="setActiveEntity('{{ $key }}')"
                class="px-4 py-2 rounded-xl text-xs font-semibold transition-all cursor-pointer {{ $activeEntity === $key ? 'bg-brand-600 text-white shadow-sm' : 'text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800' }}"
            >
                {{ $label }}
            </button>
        @endforeach
    </div>

    <!-- Schema Reference + Export Card -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <!-- Upload & Validation Box -->
        <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-5 space-y-4">
            <div>
                <h2 class="text-base font-bold text-slate-900 dark:text-white">
                    {{ __('1. Upload CSV for Validation Preview') }}
                </h2>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
                    {{ __('Required columns:') }}
                    <span class="font-mono text-slate-700 dark:text-slate-200">{{ implode(', ', $schema['required']) }}</span>
                </p>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                    {{ __('Supported columns:') }}
                    <span class="font-mono">{{ implode(', ', $schema['headings']) }}</span>
                </p>
            </div>

            <div>
                <input
                    type="file"
                    wire:model="csvFile"
                    accept=".csv,.txt"
                    class="block w-full text-sm text-slate-600 dark:text-slate-300 file:mr-4 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-semibold file:bg-brand-50 file:text-brand-700 hover:file:bg-brand-100 dark:file:bg-brand-950/50 dark:file:text-brand-300"
                >
                @error('csvFile')
                    <p class="text-xs font-semibold text-rose-600 dark:text-rose-400 mt-2">{{ $message }}</p>
                @enderror
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3 pt-2 border-t border-slate-100 dark:border-slate-800">
                <label class="inline-flex items-center gap-2 text-xs font-medium text-slate-700 dark:text-slate-300 cursor-pointer">
                    <input type="checkbox" wire:model="skipInvalidRows" class="rounded border-slate-300 text-brand-600">
                    <span>{{ __('Skip invalid rows during commit') }}</span>
                </label>

                <div class="flex items-center gap-2">
                    @if ($preview !== null)
                        <button
                            type="button"
                            wire:click="clearPreview"
                            class="px-3 py-2 rounded-xl text-xs font-semibold text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 cursor-pointer"
                        >
                            {{ __('Clear') }}
                        </button>
                    @endif
                    <button
                        type="button"
                        wire:click="validatePreview"
                        class="px-4 py-2 rounded-xl text-xs font-bold text-white bg-brand-600 hover:bg-brand-500 transition-colors cursor-pointer shadow-sm"
                    >
                        {{ __('Validate & Preview') }}
                    </button>
                </div>
            </div>
        </div>

        <!-- Export Filtered Institution Data Box -->
        <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-5 space-y-4">
            <div>
                <h2 class="text-base font-bold text-slate-900 dark:text-white">
                    {{ __('2. Export :entity Data (CSV)', ['entity' => $schema['label']]) }}
                </h2>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
                    {{ __('Download a clean UTF-8 CSV snapshot scoped strictly to this institution with optional filters.') }}
                </p>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1">{{ __('Search') }}</label>
                    <input
                        type="text"
                        wire:model="exportSearch"
                        placeholder="{{ __('Name, code, email, title...') }}"
                        class="w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-800 dark:text-white text-sm"
                    >
                </div>
                @if ($activeEntity !== 'parents')
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1">{{ __('Status Filter') }}</label>
                        <select wire:model="exportStatus" class="w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-800 dark:text-white text-sm">
                            <option value="all">{{ __('All Statuses') }}</option>
                            @if ($activeEntity === 'students')
                                <option value="registered">{{ __('Registered') }}</option>
                                <option value="active">{{ __('Active') }}</option>
                                <option value="applied">{{ __('Applied') }}</option>
                                <option value="suspended">{{ __('Suspended') }}</option>
                            @elseif ($activeEntity === 'classes')
                                <option value="active">{{ __('Active') }}</option>
                                <option value="inactive">{{ __('Inactive') }}</option>
                                <option value="archived">{{ __('Archived') }}</option>
                            @elseif ($activeEntity === 'enrollments')
                                <option value="active">{{ __('Active') }}</option>
                                <option value="waitlisted">{{ __('Waitlisted') }}</option>
                                <option value="dropped">{{ __('Dropped') }}</option>
                            @endif
                        </select>
                    </div>
                @endif
            </div>

            <div class="pt-2 border-t border-slate-100 dark:border-slate-800 flex justify-end">
                <button
                    type="button"
                    wire:click="exportCsv"
                    class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-xs font-bold text-slate-800 dark:text-white bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 transition-colors cursor-pointer"
                >
                    <span>{{ __('Export CSV') }}</span>
                </button>
            </div>
        </div>
    </div>

    <!-- Last Import Result Summary -->
    @if ($lastImportResult !== null)
        <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div class="space-y-1">
                <h3 class="text-sm font-bold text-slate-900 dark:text-white">
                    {{ __('Import Summary') }}
                </h3>
                <p class="text-xs text-slate-600 dark:text-slate-300">
                    {{ __('Imported: :imported | Skipped due to errors: :skipped', ['imported' => $lastImportResult['imported'], 'skipped' => $lastImportResult['skipped']]) }}
                </p>
            </div>
            @if ($lastImportResult['failed_rows'] !== [])
                <button
                    type="button"
                    wire:click="downloadErrorRowsCsv"
                    class="px-4 py-2 rounded-xl text-xs font-semibold text-rose-700 dark:text-rose-200 bg-rose-50 dark:bg-rose-950/50 border border-rose-200 dark:border-rose-800 hover:bg-rose-100 cursor-pointer"
                >
                    {{ __('Download Skipped Error Rows CSV') }}
                </button>
            @endif
        </div>
    @endif

    <!-- Validation Preview Panel -->
    @if ($preview !== null)
        <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-200 dark:border-slate-800 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
                <div class="flex flex-wrap items-center gap-4">
                    <h2 class="text-sm font-bold text-slate-900 dark:text-white">
                        {{ __('Validation Preview') }}
                    </h2>
                    <span class="px-2.5 py-1 rounded-lg text-xs font-semibold bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300">
                        {{ __('Total: :count', ['count' => $preview['summary']['total']]) }}
                    </span>
                    <span class="px-2.5 py-1 rounded-lg text-xs font-semibold bg-emerald-100 dark:bg-emerald-950/50 text-emerald-700 dark:text-emerald-300">
                        {{ __('Valid: :count', ['count' => $preview['summary']['valid']]) }}
                    </span>
                    <span class="px-2.5 py-1 rounded-lg text-xs font-semibold bg-rose-100 dark:bg-rose-950/50 text-rose-700 dark:text-rose-300">
                        {{ __('Invalid: :count', ['count' => $preview['summary']['invalid']]) }}
                    </span>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    @if ($preview['summary']['invalid'] > 0)
                        <button
                            type="button"
                            wire:click="downloadErrorRowsCsv"
                            class="px-3.5 py-2 rounded-xl text-xs font-semibold text-rose-700 dark:text-rose-300 bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800 hover:bg-rose-100 cursor-pointer"
                        >
                            {{ __('Download Error Rows CSV') }}
                        </button>
                    @endif
                    @if ($preview['summary']['valid'] > 0 && $preview['missing_columns'] === [])
                        <button
                            type="button"
                            wire:click="commitImport"
                            class="px-4 py-2 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-500 transition-colors cursor-pointer shadow-sm"
                        >
                            {{ __('Commit :count Valid Row(s)', ['count' => $preview['summary']['valid']]) }}
                        </button>
                    @endif
                </div>
            </div>

            @if ($preview['missing_columns'] !== [])
                <div class="p-5 bg-rose-50 dark:bg-rose-950/30 text-sm text-rose-700 dark:text-rose-200">
                    {{ __('Missing required CSV column(s): :cols', ['cols' => implode(', ', $preview['missing_columns'])]) }}
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-800 text-xs">
                        <thead class="bg-slate-50 dark:bg-slate-800/60">
                            <tr>
                                <th class="px-3 py-3 text-left font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">{{ __('Row') }}</th>
                                <th class="px-3 py-3 text-left font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">{{ __('Status') }}</th>
                                @foreach ($preview['headings'] as $heading)
                                    <th class="px-3 py-3 text-left font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">{{ $heading }}</th>
                                @endforeach
                                <th class="px-3 py-3 text-left font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">{{ __('Validation Notes') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            @forelse ($preview['rows'] as $row)
                                <tr class="{{ $row['valid'] ? 'bg-white dark:bg-slate-900' : 'bg-rose-50/60 dark:bg-rose-950/20' }}">
                                    <td class="px-3 py-2.5 font-mono text-slate-500 dark:text-slate-400">{{ $row['row_number'] }}</td>
                                    <td class="px-3 py-2.5 whitespace-nowrap">
                                        @if ($row['valid'])
                                            <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-100 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300">
                                                {{ __('Valid') }}
                                            </span>
                                        @else
                                            <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-rose-100 text-rose-700 dark:bg-rose-950/60 dark:text-rose-300">
                                                {{ __('Invalid') }}
                                            </span>
                                        @endif
                                    </td>
                                    @foreach ($preview['headings'] as $col)
                                        <td class="px-3 py-2.5 text-slate-700 dark:text-slate-300 whitespace-nowrap">
                                            {{ ($row['values'][$col] ?? '') !== '' ? $row['values'][$col] : '—' }}
                                        </td>
                                    @endforeach
                                    <td class="px-3 py-2.5 text-rose-600 dark:text-rose-300">
                                        {{ $row['errors'] !== [] ? implode(' | ', $row['errors']) : __('OK') }}
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="{{ count($preview['headings']) + 3 }}" class="px-4 py-8 text-center text-sm text-slate-500 dark:text-slate-400">
                                        {{ __('No data rows found below header.') }}
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    @endif
</div>
