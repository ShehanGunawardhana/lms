<div class="space-y-6">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-black text-slate-900 dark:text-white tracking-tight">{{ __('Manual Attendance & Overrides (§7.4)') }}</h1>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
                {{ __('Mark or correct session attendance manually with mandatory reason and immutable audit logging.') }}
            </p>
        </div>
        <div class="flex items-center gap-2">
            <a href="{{ route('attendance.dashboard') }}" class="px-3.5 py-2 rounded-xl text-xs font-bold text-slate-700 bg-white hover:bg-slate-50 dark:text-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 border border-slate-200 dark:border-slate-700 transition-colors">
                &larr; {{ __('Scan Logs & Check-ins') }}
            </a>
            @if ($currentSession && $rosterStudents->isNotEmpty())
                <button
                    type="button"
                    wire:click="openBulkAbsentModal"
                    class="px-4 py-2 rounded-xl text-xs font-bold text-white bg-rose-600 hover:bg-rose-700 shadow-sm transition-all cursor-pointer"
                >
                    {{ __('Mark Unmarked as Absent') }}
                </button>
            @endif
        </div>
    </div>

    <!-- Flash Message -->
    @if (session('success'))
        <div class="p-4 rounded-2xl bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800 text-xs font-semibold text-emerald-800 dark:text-emerald-300 flex items-center justify-between">
            <span>{{ session('success') }}</span>
            <button type="button" onclick="this.parentElement.remove()" class="text-emerald-500 hover:text-emerald-700">&times;</button>
        </div>
    @endif

    <!-- Session & Roster Selector Bar -->
    <x-card>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 text-xs">
            <div>
                <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">{{ __('Class') }}</label>
                <select wire:model.live="selectedClassId" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2">
                    <option value="">{{ __('All Classes') }}</option>
                    @foreach ($classes as $cls)
                        <option value="{{ $cls->id }}">{{ $cls->title }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">{{ __('Session Date') }}</label>
                <input type="date" wire:model.live="selectedDate" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2" />
            </div>

            <div>
                <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">{{ __('Target Session') }}</label>
                <select wire:model.live="selectedSessionId" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2">
                    <option value="">{{ __('Choose session...') }}</option>
                    @foreach ($availableSessions as $sess)
                        <option value="{{ $sess->id }}">
                            {{ $sess->schoolClass?->title ?? $sess->title }} ({{ substr((string) $sess->starts_at, 0, 5) }} - {{ substr((string) $sess->ends_at, 0, 5) }})
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">{{ __('Search Student') }}</label>
                <input
                    type="text"
                    wire:model.live.debounce.300ms="studentSearch"
                    placeholder="{{ __('Name or Student ID...') }}"
                    class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2"
                />
            </div>
        </div>
    </x-card>

    <!-- Main Layout: Class Roster (2 Cols) + Audit Feed (1 Col) -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <!-- Enrolled Roster Table -->
        <div class="lg:col-span-2">
            <x-card :title="$currentSession ? __('Roster: :class (:time)', ['class' => $currentSession->schoolClass?->title ?? $currentSession->title, 'time' => substr((string) $currentSession->starts_at, 0, 5)]) : __('Session Attendance Roster')">
                @if (! $currentSession)
                    <div class="p-8 text-center text-xs text-slate-400">
                        {{ __('Select a class and session date above to load enrolled students for manual roll call.') }}
                    </div>
                @elseif ($rosterStudents->isEmpty())
                    <div class="p-8 text-center text-xs text-slate-400">
                        {{ __('No actively enrolled students match this session or search query.') }}
                    </div>
                @else
                    <div class="overflow-x-auto -mx-6">
                        <table class="w-full text-left border-collapse text-xs">
                            <thead>
                                <tr class="border-b border-slate-200 dark:border-slate-800 text-[11px] font-bold text-slate-400 uppercase tracking-wider bg-slate-50/50 dark:bg-slate-900/50">
                                    <th class="py-3 px-6">{{ __('Student') }}</th>
                                    <th class="py-3 px-4">{{ __('Attendance Status') }}</th>
                                    <th class="py-3 px-4">{{ __('Method & Audit Reason') }}</th>
                                    <th class="py-3 px-6 text-right">{{ __('Action') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 dark:divide-slate-800 text-slate-700 dark:text-slate-300">
                                @foreach ($rosterStudents as $stu)
                                    @php $rec = $recordsByStudent->get($stu->id); @endphp
                                    <tr class="hover:bg-slate-50/70 dark:hover:bg-slate-800/40 transition-colors">
                                        <td class="py-3.5 px-6">
                                            <div class="flex items-center gap-3">
                                                <div class="w-9 h-9 rounded-xl bg-brand-50 dark:bg-brand-950/60 border border-brand-200 dark:border-brand-800 flex items-center justify-center font-bold text-brand-700 dark:text-brand-300 shrink-0 overflow-hidden">
                                                    @if ($stu->photo_file_id && $stu->photo)
                                                        <img src="{{ $stu->photo->getInlineUrl() }}" alt="{{ $stu->full_name }}" class="w-full h-full object-cover" />
                                                    @else
                                                        <span>{{ strtoupper(substr($stu->first_name, 0, 1).substr($stu->last_name, 0, 1)) }}</span>
                                                    @endif
                                                </div>
                                                <div>
                                                    <a href="{{ route('students.profile', $stu) }}" class="font-bold text-slate-900 dark:text-white hover:text-brand-600 dark:hover:text-brand-400">
                                                        {{ $stu->full_name }}
                                                    </a>
                                                    <p class="font-mono text-[10px] text-slate-400">{{ $stu->student_code }}</p>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="py-3.5 px-4">
                                            @if ($rec)
                                                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold border {{ $rec->status->badgeClasses() }}">
                                                    {{ $rec->status->label() }}
                                                </span>
                                                <p class="text-[10px] font-mono text-slate-400 mt-1">
                                                    {{ $rec->scanned_at?->setTimezone($timezone)->format('H:i:s') }}
                                                </p>
                                            @else
                                                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-semibold bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-400 border border-slate-200 dark:border-slate-700">
                                                    {{ __('Not Marked') }}
                                                </span>
                                            @endif
                                        </td>
                                        <td class="py-3.5 px-4 max-w-xs">
                                            @if ($rec)
                                                <span class="text-[11px] font-semibold {{ $rec->method === \App\Enums\AttendanceMethod::Manual ? 'text-indigo-600 dark:text-indigo-400' : 'text-emerald-600 dark:text-emerald-400' }}">
                                                    {{ $rec->method->label() }}
                                                </span>
                                                @if ($rec->manual_reason)
                                                    <p class="text-[11px] text-slate-500 dark:text-slate-400 line-clamp-2 mt-0.5">
                                                        "{{ $rec->manual_reason }}"
                                                    </p>
                                                @endif
                                            @else
                                                <span class="text-slate-400 italic text-[11px]">—</span>
                                            @endif
                                        </td>
                                        <td class="py-3.5 px-6 text-right">
                                            <button
                                                type="button"
                                                wire:click="openMarkModal({{ $stu->id }})"
                                                class="px-3 py-1.5 rounded-xl text-xs font-bold text-indigo-700 bg-indigo-50 hover:bg-indigo-100 dark:text-indigo-300 dark:bg-indigo-950/60 dark:hover:bg-indigo-900 border border-indigo-200 dark:border-indigo-800 transition-colors cursor-pointer"
                                            >
                                                {{ $rec ? __('Override') : __('Mark Manual') }}
                                            </button>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-card>
        </div>

        <!-- Recent Manual Attendance Audit Log (§7.4) -->
        <div>
            <x-card :title="__('Recent Manual Override Audit')">
                <div class="space-y-3 text-xs">
                    @forelse ($manualAuditLogs as $audit)
                        <div class="p-3 rounded-2xl border border-slate-100 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-900/50 space-y-1">
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-bold text-slate-900 dark:text-white truncate">
                                    {{ $audit->properties['student_code'] ?? __('Student') }}
                                </span>
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-indigo-100 text-indigo-800 dark:bg-indigo-950 dark:text-indigo-300 uppercase">
                                    {{ $audit->properties['status'] ?? 'manual' }}
                                </span>
                            </div>
                            <p class="text-[11px] text-slate-600 dark:text-slate-300 italic">
                                "{{ $audit->properties['reason'] ?? $audit->description }}"
                            </p>
                            <div class="flex items-center justify-between text-[10px] text-slate-400 pt-1 border-t border-slate-200/50 dark:border-slate-800">
                                <span>{{ __('By :name', ['name' => $audit->causer?->name ?? 'Admin']) }}</span>
                                <span class="font-mono">{{ $audit->created_at?->setTimezone($timezone)->format('M d H:i') }}</span>
                            </div>
                        </div>
                    @empty
                        <div class="p-6 text-center text-slate-400 italic">
                            {{ __('No manual attendance overrides logged yet.') }}
                        </div>
                    @endforelse
                </div>
            </x-card>
        </div>
    </div>

    <!-- Single Student Manual Mark / Override Modal -->
    @if ($showMarkModal && $markingStudent)
        <div class="fixed inset-0 z-50 overflow-y-auto" aria-labelledby="mark-modal-title" role="dialog" aria-modal="true">
            <div class="flex items-center justify-center min-h-screen px-4 pt-4 pb-20 text-center sm:p-0">
                <div wire:click="closeMarkModal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-xs transition-opacity"></div>
                <form wire:submit.prevent="confirmMarkManual" class="relative inline-block w-full max-w-md p-6 overflow-hidden text-left align-middle transition-all transform bg-white dark:bg-slate-900 rounded-3xl shadow-xl border border-slate-200 dark:border-slate-800 space-y-4">
                    <div class="flex items-center justify-between pb-3 border-b border-slate-100 dark:border-slate-800">
                        <div>
                            <h3 class="text-base font-bold text-slate-900 dark:text-white">{{ __('Mark Attendance Manually (§7.4)') }}</h3>
                            <p class="text-[11px] font-mono text-slate-400">{{ $markingStudent->full_name }} ({{ $markingStudent->student_code }})</p>
                        </div>
                        <button type="button" wire:click="closeMarkModal" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200">✕</button>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                            {{ __('Attendance Status') }} <span class="text-rose-500">*</span>
                        </label>
                        <select wire:model.defer="markingStatus" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2.5">
                            @foreach ($attendanceStatuses as $st)
                                <option value="{{ $st->value }}">{{ $st->label() }}</option>
                            @endforeach
                        </select>
                        @error('markingStatus') <p class="text-[11px] text-rose-500 mt-1">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                            {{ __('Mandatory Audit Reason (§7.4)') }} <span class="text-rose-500">*</span>
                        </label>
                        <textarea
                            wire:model.defer="markingReason"
                            rows="3"
                            placeholder="{{ __('e.g. Student forgot ID card; identity verified in person by admin.') }}"
                            class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2"
                            required
                        ></textarea>
                        @error('markingReason') <p class="text-[11px] text-rose-500 mt-1">{{ $message }}</p> @enderror
                    </div>

                    <div class="flex items-center justify-end gap-3 pt-3 border-t border-slate-100 dark:border-slate-800">
                        <button type="button" wire:click="closeMarkModal" class="px-4 py-2 rounded-xl text-xs font-semibold text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800">
                            {{ __('Cancel') }}
                        </button>
                        <button type="submit" class="px-5 py-2 rounded-xl text-xs font-bold text-white bg-indigo-600 hover:bg-indigo-700 shadow-sm">
                            {{ __('Save Manual Record') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    <!-- Bulk Mark Remaining Unmarked as Absent Modal -->
    @if ($showBulkAbsentModal)
        <div class="fixed inset-0 z-50 overflow-y-auto" aria-labelledby="bulk-modal-title" role="dialog" aria-modal="true">
            <div class="flex items-center justify-center min-h-screen px-4 pt-4 pb-20 text-center sm:p-0">
                <div wire:click="closeBulkAbsentModal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-xs transition-opacity"></div>
                <form wire:submit.prevent="confirmBulkAbsent" class="relative inline-block w-full max-w-md p-6 overflow-hidden text-left align-middle transition-all transform bg-white dark:bg-slate-900 rounded-3xl shadow-xl border border-slate-200 dark:border-slate-800 space-y-4">
                    <div class="flex items-center justify-between pb-3 border-b border-slate-100 dark:border-slate-800">
                        <h3 class="text-base font-bold text-rose-600 dark:text-rose-400">{{ __('Mark Unmarked Students Absent') }}</h3>
                        <button type="button" wire:click="closeBulkAbsentModal" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200">✕</button>
                    </div>

                    <div class="p-3.5 rounded-xl bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800 text-xs text-amber-800 dark:text-amber-300">
                        {{ __('All actively enrolled students in this session who have not checked in will be recorded as Absent with an audit log entry.') }}
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                            {{ __('Mandatory Audit Reason (§7.4)') }} <span class="text-rose-500">*</span>
                        </label>
                        <textarea
                            wire:model.defer="bulkAbsentReason"
                            rows="3"
                            class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2"
                            required
                        ></textarea>
                        @error('bulkAbsentReason') <p class="text-[11px] text-rose-500 mt-1">{{ $message }}</p> @enderror
                    </div>

                    <div class="flex items-center justify-end gap-3 pt-3 border-t border-slate-100 dark:border-slate-800">
                        <button type="button" wire:click="closeBulkAbsentModal" class="px-4 py-2 rounded-xl text-xs font-semibold text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800">
                            {{ __('Cancel') }}
                        </button>
                        <button type="submit" class="px-5 py-2 rounded-xl text-xs font-bold text-white bg-rose-600 hover:bg-rose-700 shadow-sm">
                            {{ __('Confirm Bulk Absent') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
