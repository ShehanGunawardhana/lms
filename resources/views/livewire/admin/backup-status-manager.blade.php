<div class="space-y-6">
    <!-- Header & Manual Controls -->
    <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
        <div>
            <div class="flex items-center gap-2.5">
                <h1 class="text-2xl font-bold text-slate-900 dark:text-white tracking-tight">
                    {{ __('Backup Status & Schedule') }}
                </h1>
                @if ($status['overall_healthy'])
                    <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-100 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300">
                        {{ __('Healthy') }}
                    </span>
                @else
                    <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-rose-100 text-rose-700 dark:bg-rose-950/60 dark:text-rose-300">
                        {{ __('Attention Required') }}
                    </span>
                @endif
            </div>
            <p class="text-sm text-slate-500 dark:text-slate-400 mt-1">
                {{ __('Monitor automated spatie/laravel-backup destinations, storage utilization, retention schedules, and archive downloads (§15).') }}
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-3">
            <label class="inline-flex items-center gap-2 text-xs font-medium text-slate-700 dark:text-slate-300 cursor-pointer">
                <input type="checkbox" wire:model="databaseOnly" class="rounded border-slate-300 text-brand-600">
                <span>{{ __('Database only (faster)') }}</span>
            </label>
            <button
                type="button"
                wire:click="triggerCleanup"
                class="px-3.5 py-2.5 rounded-xl text-xs font-semibold text-slate-700 dark:text-slate-200 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-700 transition-colors cursor-pointer"
            >
                {{ __('Run Retention Cleanup') }}
            </button>
            <button
                type="button"
                wire:click="triggerBackup"
                class="px-4 py-2.5 rounded-xl text-xs font-bold text-white bg-brand-600 hover:bg-brand-500 transition-colors cursor-pointer shadow-sm"
            >
                {{ __('Run Backup Now') }}
            </button>
        </div>
    </div>

    @if (session()->has('success'))
        <div class="rounded-2xl bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800 px-4 py-3 text-sm font-medium text-emerald-800 dark:text-emerald-200">
            {{ session('success') }}
        </div>
    @endif

    @if (session()->has('error'))
        <div class="rounded-2xl bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800 px-4 py-3 text-sm font-medium text-rose-800 dark:text-rose-200">
            {{ session('error') }}
        </div>
    @endif

    <!-- Overview KPIs -->
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-4">
            <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                {{ __('Monitored Destinations') }}
            </div>
            <div class="mt-1 text-2xl font-bold text-slate-900 dark:text-white">
                {{ count($status['destinations']) }}
            </div>
        </div>
        <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-4">
            <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                {{ __('Stored Archives') }}
            </div>
            <div class="mt-1 text-2xl font-bold text-brand-600 dark:text-brand-400">
                {{ $status['total_archives'] }}
            </div>
        </div>
        <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-4">
            <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                {{ __('Total Storage Used') }}
            </div>
            <div class="mt-1 text-2xl font-bold text-slate-900 dark:text-white">
                {{ $status['total_storage_human'] }}
            </div>
        </div>
    </div>

    <!-- Destination Health Grid -->
    <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl overflow-hidden">
        <div class="px-5 py-3.5 border-b border-slate-200 dark:border-slate-800">
            <h2 class="text-sm font-bold text-slate-900 dark:text-white">{{ __('Backup Destinations Health') }}</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-800 text-xs">
                <thead class="bg-slate-50 dark:bg-slate-800/60">
                    <tr>
                        <th class="px-4 py-3 text-left font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">{{ __('Backup Name') }}</th>
                        <th class="px-4 py-3 text-left font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">{{ __('Disk') }}</th>
                        <th class="px-4 py-3 text-left font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">{{ __('Health Status') }}</th>
                        <th class="px-4 py-3 text-left font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">{{ __('Count') }}</th>
                        <th class="px-4 py-3 text-left font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">{{ __('Newest Backup') }}</th>
                        <th class="px-4 py-3 text-left font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">{{ __('Used Storage') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @foreach ($status['destinations'] as $dest)
                        <tr>
                            <td class="px-4 py-3 font-semibold text-slate-900 dark:text-white">{{ $dest['backup_name'] }}</td>
                            <td class="px-4 py-3 font-mono text-slate-600 dark:text-slate-300">{{ $dest['disk_name'] }}</td>
                            <td class="px-4 py-3">
                                @if ($dest['healthy'] && $dest['reachable'])
                                    <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-100 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300">
                                        {{ __('Healthy') }}
                                    </span>
                                @else
                                    <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-rose-100 text-rose-700 dark:bg-rose-950/60 dark:text-rose-300">
                                        {{ __('Unhealthy') }}
                                    </span>
                                    @if ($dest['health_error'])
                                        <span class="block text-[11px] text-rose-600 dark:text-rose-300 mt-1">
                                            {{ $dest['health_error'] }}
                                        </span>
                                    @endif
                                @endif
                            </td>
                            <td class="px-4 py-3 text-slate-700 dark:text-slate-300">{{ $dest['backups_count'] }}</td>
                            <td class="px-4 py-3 text-slate-600 dark:text-slate-300">
                                {{ $dest['newest_backup_at'] ? $dest['newest_backup_at'].' ('.$dest['newest_backup_age'].')' : __('No backups yet') }}
                            </td>
                            <td class="px-4 py-3 font-mono text-slate-700 dark:text-slate-300">{{ $dest['used_storage_human'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <!-- Automated Daily Schedule -->
    <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl overflow-hidden">
        <div class="px-5 py-3.5 border-b border-slate-200 dark:border-slate-800">
            <h2 class="text-sm font-bold text-slate-900 dark:text-white">{{ __('Automated Backup Schedule (§15)') }}</h2>
        </div>
        <div class="divide-y divide-slate-100 dark:divide-slate-800">
            @foreach ($status['schedule'] as $job)
                <div class="px-5 py-3 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 text-xs">
                    <div>
                        <span class="font-mono font-bold text-brand-600 dark:text-brand-400">{{ $job['command'] }}</span>
                        <span class="text-slate-600 dark:text-slate-300 ml-2">{{ $job['purpose'] }}</span>
                    </div>
                    <span class="px-2.5 py-1 rounded-lg bg-slate-100 dark:bg-slate-800 font-semibold text-slate-700 dark:text-slate-300 self-start sm:self-auto">
                        {{ $job['frequency'] }}
                    </span>
                </div>
            @endforeach
        </div>
    </div>

    <!-- Backup Archives Inventory -->
    <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl overflow-hidden">
        <div class="px-5 py-3.5 border-b border-slate-200 dark:border-slate-800">
            <h2 class="text-sm font-bold text-slate-900 dark:text-white">{{ __('Available Backup Archives') }}</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-800 text-xs">
                <thead class="bg-slate-50 dark:bg-slate-800/60">
                    <tr>
                        <th class="px-4 py-3 text-left font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">{{ __('Archive') }}</th>
                        <th class="px-4 py-3 text-left font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">{{ __('Disk') }}</th>
                        <th class="px-4 py-3 text-left font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">{{ __('Created') }}</th>
                        <th class="px-4 py-3 text-left font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">{{ __('Size') }}</th>
                        <th class="px-4 py-3 text-right font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">{{ __('Actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse ($status['archives'] as $archive)
                        <tr>
                            <td class="px-4 py-3 font-mono font-semibold text-slate-900 dark:text-white">{{ $archive['filename'] }}</td>
                            <td class="px-4 py-3 font-mono text-slate-600 dark:text-slate-300">{{ $archive['disk'] }}</td>
                            <td class="px-4 py-3 text-slate-600 dark:text-slate-300">{{ $archive['date_label'] }} ({{ $archive['age_human'] }})</td>
                            <td class="px-4 py-3 font-mono text-slate-700 dark:text-slate-300">{{ $archive['size_human'] }}</td>
                            <td class="px-4 py-3 text-right space-x-2 whitespace-nowrap">
                                <button
                                    type="button"
                                    wire:click="downloadArchive('{{ $archive['disk'] }}', '{{ $archive['path'] }}')"
                                    class="px-2.5 py-1 rounded-lg font-semibold text-brand-600 dark:text-brand-400 hover:bg-brand-50 dark:hover:bg-brand-950/40 cursor-pointer"
                                >
                                    {{ __('Download') }}
                                </button>
                                <button
                                    type="button"
                                    wire:click="deleteArchive('{{ $archive['disk'] }}', '{{ $archive['path'] }}')"
                                    class="px-2.5 py-1 rounded-lg font-semibold text-rose-600 dark:text-rose-400 hover:bg-rose-50 dark:hover:bg-rose-950/40 cursor-pointer"
                                >
                                    {{ __('Delete') }}
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-4 py-8 text-center text-slate-500 dark:text-slate-400">
                                {{ __('No backup archives stored yet. Click "Run Backup Now" to create the first snapshot.') }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if ($lastCommandOutput)
        <div class="bg-slate-900 text-slate-100 rounded-2xl p-4 text-xs font-mono whitespace-pre-wrap">{{ $lastCommandOutput }}</div>
    @endif
</div>
