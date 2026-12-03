<div
    class="h-full flex flex-col justify-between space-y-5"
    x-data="printingStationController()"
    x-on:station-scan-feedback.window="handleFeedback($event.detail)"
    x-on:station-camera-toggle.window="toggleCameraStream($event.detail.active)"
    x-on:station-refocus.window="focusWedgeInput()"
>
    {{-- Top Counter Metrics & Hardware Controls --}}
    <div class="bg-slate-900/95 rounded-2xl border border-slate-800 p-4 flex flex-col lg:flex-row lg:items-center justify-between gap-4 shadow-xl">
        <div class="flex flex-wrap items-center gap-2 text-xs">
            <span class="px-3 py-1.5 rounded-xl bg-emerald-950/70 border border-emerald-800/70 text-emerald-300 font-mono font-bold">
                {{ $todayPrintsCount }} {{ __('Prints Today') }}
            </span>
            <span class="px-3 py-1.5 rounded-xl bg-sky-950/70 border border-sky-800/70 text-sky-300 font-mono font-bold">
                {{ $todayCopiesCount }} {{ __('Copies') }}
            </span>
            <span class="px-3 py-1.5 rounded-xl bg-indigo-950/70 border border-indigo-800/70 text-indigo-300 font-mono font-bold">
                {{ $todayStudentsCount }} {{ __('Students Served') }}
            </span>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @if ($activeStudentId !== null)
                <button
                    type="button"
                    wire:click="clearCounter"
                    class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-xs font-bold bg-slate-800 text-slate-200 hover:bg-slate-700 border border-slate-700 transition-colors cursor-pointer"
                >
                    <span>{{ __('Clear Student') }}</span>
                </button>
            @endif

            <button
                type="button"
                wire:click="toggleCamera"
                class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-xs font-bold transition-colors cursor-pointer {{ $cameraActive ? 'bg-cyan-600 text-white shadow-md shadow-cyan-500/20' : 'bg-slate-800 text-slate-300 hover:bg-slate-700 border border-slate-700' }}"
            >
                <span>{{ $cameraActive ? __('Camera Active') : __('Enable Camera') }}</span>
            </button>

            <a
                href="{{ route('admin.printing.reports') }}"
                class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-xs font-bold bg-slate-800 text-slate-200 hover:bg-slate-700 border border-slate-700 transition-colors"
            >
                <span>{{ __('Daily Report & Audit') }}</span>
            </a>

            <button
                type="button"
                wire:click="toggleSound"
                x-on:click="unlockAudio()"
                class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-xs font-bold transition-colors cursor-pointer {{ $soundEnabled ? 'bg-slate-800 text-emerald-300 border border-emerald-700/50 hover:bg-slate-700' : 'bg-slate-800 text-slate-400 border border-slate-700 hover:bg-slate-700' }}"
            >
                <span>{{ $soundEnabled ? __('Sound On') : __('Muted') }}</span>
            </button>
        </div>
    </div>

    {{-- Main Counter Grid --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 flex-1">
        {{-- Left & Center: Scanner + Student Verification + Printable Materials Queue --}}
        <div class="lg:col-span-2 flex flex-col space-y-5">
            {{-- USB-Wedge & Manual Pass Input --}}
            <form wire:submit.prevent="submitScan" class="bg-slate-900 rounded-2xl border border-slate-800 p-4 flex flex-col sm:flex-row items-stretch sm:items-center gap-3 shadow-lg">
                <div class="relative flex-1">
                    <div class="absolute inset-y-0 left-3.5 flex items-center pointer-events-none">
                        <span class="w-2.5 h-2.5 rounded-full bg-cyan-400 animate-pulse"></span>
                    </div>
                    <input
                        x-ref="wedgeInput"
                        type="text"
                        wire:model="qrPayload"
                        autocomplete="off"
                        autofocus
                        placeholder="{{ __('Scan Student QR Pass or Enter Student Code (e.g. ASI-26-00001)...') }}"
                        class="w-full pl-9 pr-4 py-3 text-sm font-mono rounded-xl border border-slate-700 bg-slate-950 text-white placeholder-slate-500 focus:ring-2 focus:ring-brand-500 focus:border-brand-500"
                    />
                </div>
                <button
                    type="submit"
                    class="px-5 py-3 rounded-xl bg-brand-600 hover:bg-brand-500 text-white text-sm font-bold transition-colors cursor-pointer shrink-0"
                >
                    {{ __('Verify Pass') }}
                </button>
            </form>

            {{-- Optional Camera QR Scanner Viewport --}}
            @if ($cameraActive)
                <div class="bg-slate-900 rounded-2xl border border-cyan-800/60 p-4 space-y-2">
                    <div id="printing-qr-reader" class="w-full max-w-sm mx-auto rounded-xl overflow-hidden bg-black"></div>
                    <p class="text-center text-xs text-cyan-300 font-mono" x-text="cameraStatusMessage"></p>
                </div>
            @endif

            {{-- Action Flash Messages --}}
            @if ($actionStatus)
                <div class="rounded-2xl border border-emerald-700/60 bg-emerald-950/70 px-4 py-3 text-sm font-semibold text-emerald-200">
                    {{ $actionStatus }}
                </div>
            @endif

            @if ($actionError)
                <div class="rounded-2xl border border-rose-700/60 bg-rose-950/70 px-4 py-3 text-sm font-semibold text-rose-200">
                    {{ $actionError }}
                </div>
            @endif

            {{-- Scan Error / Blocked Pass Banner --}}
            @if ($scanFeedback && ! $scanFeedback['ok'])
                <div class="rounded-3xl border border-rose-700/70 bg-rose-950/60 p-6 shadow-xl flex flex-col sm:flex-row items-center gap-5">
                    @if ($scanFeedback['student'])
                        <div class="w-24 h-24 rounded-2xl bg-slate-800 border-2 border-rose-500/60 overflow-hidden flex items-center justify-center shrink-0">
                            @if ($scanFeedback['student']['photo_url'])
                                <img src="{{ $scanFeedback['student']['photo_url'] }}" alt="{{ $scanFeedback['student']['full_name'] }}" class="w-full h-full object-cover" />
                            @else
                                <span class="text-2xl font-black text-rose-300">{{ $scanFeedback['student']['initials'] }}</span>
                            @endif
                        </div>
                    @endif
                    <div class="space-y-1 text-center sm:text-left">
                        <p class="text-xs font-bold uppercase tracking-wider text-rose-400">{{ __('Pass Verification Rejected') }}</p>
                        @if ($scanFeedback['student'])
                            <p class="text-lg font-bold text-white">
                                {{ $scanFeedback['student']['full_name'] }}
                                <span class="text-xs font-mono text-slate-300">({{ $scanFeedback['student']['student_code'] }})</span>
                            </p>
                        @endif
                        <p class="text-sm text-rose-200">{{ $scanFeedback['message'] }}</p>
                    </div>
                </div>
            @endif

            {{-- Active Verified Student Identity + Payment Per Month + Printable Materials Queue --}}
            @if ($studentSummary !== null)
                <div class="bg-slate-900 rounded-3xl border border-slate-800 p-6 shadow-2xl space-y-6">
                    {{-- Student Photo, Name, Code & Enrolled Classes --}}
                    <div class="flex flex-col sm:flex-row items-center sm:items-start gap-5 pb-5 border-b border-slate-800">
                        <div class="w-28 h-28 rounded-2xl bg-slate-800 border-2 border-emerald-500/60 overflow-hidden flex items-center justify-center shrink-0 shadow-lg">
                            @if ($studentSummary['photo_url'])
                                <img src="{{ $studentSummary['photo_url'] }}" alt="{{ $studentSummary['full_name'] }}" class="w-full h-full object-cover" />
                            @else
                                <span class="text-3xl font-black text-emerald-300">{{ $studentSummary['initials'] }}</span>
                            @endif
                        </div>

                        <div class="flex-1 text-center sm:text-left space-y-2 min-w-0">
                            <div class="flex flex-wrap items-center justify-center sm:justify-start gap-2">
                                <h2 class="text-2xl font-black text-white tracking-tight">{{ $studentSummary['full_name'] }}</h2>
                                <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-emerald-500/20 text-emerald-300 border border-emerald-500/40">
                                    {{ $studentSummary['status_label'] }}
                                </span>
                            </div>

                            <p class="text-sm font-mono text-slate-300">{{ $studentSummary['student_code'] }}</p>

                            @if ($enrolledClasses->isNotEmpty())
                                <div class="flex flex-wrap justify-center sm:justify-start gap-1.5 pt-1">
                                    @foreach ($enrolledClasses as $enrolledClass)
                                        <span class="px-2.5 py-1 rounded-lg bg-slate-800 border border-slate-700 text-xs font-medium text-slate-200">
                                            {{ $enrolledClass->title }}
                                        </span>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    </div>

                    {{-- Monthly Payment Status Matrix --}}
                    @if ($monthlyStatuses !== [])
                        <div class="space-y-2">
                            <p class="text-xs font-bold uppercase tracking-wider text-slate-400">
                                {{ __('Payment Clearance by Class & Month') }}
                            </p>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                @foreach ($monthlyStatuses as $slot)
                                    <div class="flex items-center justify-between gap-3 rounded-xl bg-slate-950/80 border border-slate-800 px-3.5 py-2.5 text-xs">
                                        <div class="min-w-0">
                                            <p class="font-semibold text-slate-100 truncate">{{ $slot['class_title'] }}</p>
                                            <p class="text-[11px] text-slate-400">{{ $slot['month_label'] }}</p>
                                        </div>
                                        <span class="shrink-0 px-2.5 py-0.5 rounded-full font-bold text-[11px] {{ $slot['status']->badgeClass() }}">
                                            {{ $slot['status']->label() }}
                                        </span>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    {{-- Filters for Printable Materials --}}
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 pt-2 border-t border-slate-800">
                        <div>
                            <select wire:model.live="classFilter" class="w-full rounded-xl border-slate-700 bg-slate-950 text-xs text-slate-200 focus:border-brand-500 focus:ring-brand-500">
                                <option value="all">{{ __('All Enrolled Classes') }}</option>
                                @foreach ($enrolledClasses as $classOption)
                                    <option value="{{ $classOption->id }}">{{ $classOption->title }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <input
                                type="month"
                                wire:model.live="monthFilter"
                                class="w-full rounded-xl border-slate-700 bg-slate-950 text-xs text-slate-200 focus:border-brand-500 focus:ring-brand-500"
                            />
                        </div>

                        <div>
                            <select wire:model.live="statusFilter" class="w-full rounded-xl border-slate-700 bg-slate-950 text-xs text-slate-200 focus:border-brand-500 focus:ring-brand-500">
                                <option value="all">{{ __('All Printable Items') }}</option>
                                <option value="available">{{ __('Available to Print') }}</option>
                                <option value="printed">{{ __('Already Printed') }}</option>
                                <option value="unpaid">{{ __('Unpaid / Blocked') }}</option>
                            </select>
                        </div>
                    </div>

                    {{-- Printable Materials List --}}
                    <div class="space-y-3">
                        <div class="flex items-center justify-between">
                            <p class="text-xs font-bold uppercase tracking-wider text-slate-400">
                                {{ __('Printable Materials') }}
                            </p>
                            <span class="text-xs text-slate-400">{{ $materialRows->count() }} {{ __('items') }}</span>
                        </div>

                        @if ($materialRows->isEmpty())
                            <div class="rounded-2xl border border-slate-800 bg-slate-950/60 p-6 text-center text-sm text-slate-400">
                                {{ __('No printable materials found matching the selected filters.') }}
                            </div>
                        @else
                            <div class="space-y-3">
                                @foreach ($materialRows as $row)
                                    @php($material = $row['material'])
                                    @php($eval = $row['eval'])
                                    @php($printedAt = $row['local_printed_at'])
                                    <div wire:key="print-mat-{{ $material->id }}" class="rounded-2xl border {{ $eval['eligible'] ? 'border-emerald-700/60 bg-slate-950/90' : 'border-slate-800 bg-slate-950/60' }} p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                                        <div class="space-y-1 min-w-0">
                                            <div class="flex flex-wrap items-center gap-2">
                                                <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $material->kind->badgeClass() }}">
                                                    {{ $material->kind->shortLabel() }}
                                                </span>
                                                <p class="text-sm font-bold text-white">{{ $material->title }}</p>
                                            </div>

                                            <p class="text-xs text-slate-400">
                                                {{ $material->schoolClass?->title ?? __('Class') }}
                                                &middot; {{ $material->month->format('F Y') }}
                                                @if ($material->session)
                                                    &middot; {{ $material->session->date->format('M j') }}{{ $material->session->title ? ' ('.$material->session->title.')' : '' }}
                                                @endif
                                            </p>

                                            <div class="pt-1 flex flex-wrap items-center gap-2">
                                                @if ($eval['reason'] === 'eligible_initial')
                                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-emerald-500/20 text-emerald-300 border border-emerald-500/30">
                                                        {{ __('Available') }}
                                                        @if ($eval['max_per_month'] > 1)
                                                            ({{ __(':rem of :max left', ['rem' => $eval['remaining_initial'], 'max' => $eval['max_per_month']]) }})
                                                        @endif
                                                    </span>
                                                @elseif ($eval['reason'] === 'eligible_reprint')
                                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-indigo-500/20 text-indigo-300 border border-indigo-500/30">
                                                        {{ __('Reprint Approved (1 Copy)') }}
                                                    </span>
                                                @elseif ($eval['reason'] === 'limit_reached')
                                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-slate-700/80 text-slate-200 border border-slate-600">
                                                        {{ __('Printed on :date', ['date' => $printedAt ? $printedAt->format('M j, Y H:i') : '']) }}
                                                    </span>
                                                    @if ($eval['pending_reprint_request_id'] !== null)
                                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-amber-500/20 text-amber-300">
                                                            {{ __('Reprint Pending Approval') }}
                                                        </span>
                                                    @endif
                                                @else
                                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-rose-500/20 text-rose-300 border border-rose-500/30">
                                                        @if ($eval['reason'] === 'payment_pending')
                                                            {{ __('Slip Pending Verification — Locked') }}
                                                        @elseif ($eval['reason'] === 'payment_rejected')
                                                            {{ __('Slip Rejected — Cannot Print') }}
                                                        @else
                                                            {{ __('Unpaid — Cannot Print') }}
                                                        @endif
                                                    </span>
                                                @endif
                                            </div>
                                        </div>

                                        <div class="shrink-0 flex flex-wrap items-center gap-2">
                                            @if ($eval['eligible'])
                                                @if ($material->isFile() && $material->file)
                                                    <a
                                                        href="{{ $material->getStreamUrl(30) }}"
                                                        target="_blank"
                                                        rel="noopener noreferrer"
                                                        class="px-3 py-2 rounded-xl border border-slate-700 bg-slate-800 hover:bg-slate-700 text-xs font-semibold text-slate-200 transition-colors"
                                                    >
                                                        {{ __('Open File') }}
                                                    </a>
                                                @endif

                                                <button
                                                    type="button"
                                                    wire:click="markPrinted({{ $material->id }})"
                                                    wire:loading.attr="disabled"
                                                    class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold shadow-md shadow-emerald-600/25 transition-colors cursor-pointer"
                                                >
                                                    {{ __('Mark printed') }}
                                                </button>
                                            @else
                                                @if ($eval['reason'] === 'limit_reached' && $eval['pending_reprint_request_id'] === null && $eval['latest_print_record'] !== null)
                                                    <button
                                                        type="button"
                                                        wire:click="openReprintModal({{ $eval['latest_print_record']->id }})"
                                                        class="px-3.5 py-2 rounded-xl border border-amber-600/60 bg-amber-950/60 hover:bg-amber-900/70 text-xs font-bold text-amber-300 transition-colors cursor-pointer"
                                                    >
                                                        {{ __('Request Reprint') }}
                                                    </button>
                                                @elseif ($eval['reason'] === 'limit_reached' && $eval['pending_reprint_request_id'] !== null)
                                                    <span class="px-3.5 py-2 rounded-xl bg-amber-950/40 text-amber-300 text-xs font-semibold border border-amber-700/40">
                                                        {{ __('Awaiting Admin Approval') }}
                                                    </span>
                                                @else
                                                    <button
                                                        type="button"
                                                        disabled
                                                        class="px-4 py-2 rounded-xl bg-slate-800 text-slate-500 text-xs font-semibold border border-slate-700 cursor-not-allowed"
                                                    >
                                                        {{ $eval['reason'] === 'limit_reached' ? __('Printed') : __('Blocked') }}
                                                    </button>
                                                @endif
                                            @endif
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </div>
            @elseif (! $scanFeedback)
                <div class="bg-slate-900 rounded-3xl border border-slate-800 p-10 flex-1 flex flex-col items-center justify-center text-center space-y-4">
                    <div class="w-24 h-24 rounded-3xl border-2 border-dashed border-brand-500/50 bg-slate-950/70 flex items-center justify-center text-brand-400">
                        <svg class="w-12 h-12" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/>
                        </svg>
                    </div>
                    <div class="max-w-md space-y-1">
                        <p class="text-lg font-bold text-white">{{ __('Printing Counter Ready') }}</p>
                        <p class="text-xs text-slate-400">
                            {{ __('Scan a student QR pass to inspect identity photo, monthly fee clearance, and printable handout eligibility.') }}
                        </p>
                    </div>
                </div>
            @endif
        </div>

        {{-- Right Column: Live Recent Print Feed Today --}}
        <div class="bg-slate-900/90 rounded-3xl border border-slate-800 p-5 flex flex-col justify-between shadow-xl space-y-4">
            <div class="space-y-4">
                <div class="flex items-center justify-between border-b border-slate-800 pb-3">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-slate-300">
                        {{ __("Today's Printed Queue") }}
                    </h3>
                    <span class="px-2 py-0.5 rounded-full bg-slate-800 text-[11px] font-mono text-cyan-400">
                        {{ $todayPrintsCount }}
                    </span>
                </div>

                @if ($recentPrints->isEmpty())
                    <p class="text-xs text-slate-500 py-8 text-center">
                        {{ __('No materials marked as printed today yet.') }}
                    </p>
                @else
                    <div class="space-y-2.5 max-h-[60vh] overflow-y-auto pr-1">
                        @foreach ($recentPrints as $recent)
                            <div class="rounded-2xl bg-slate-950/80 border border-slate-800 p-3 text-xs space-y-1">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="font-bold text-slate-100 truncate">
                                        {{ $recent->student?->full_name ?? __('Student') }}
                                    </span>
                                    <span class="font-mono text-[10px] text-emerald-400 shrink-0">
                                        {{ $recent->printed_at->copy()->setTimezone($stationTimezone)->format('H:i:s') }}
                                    </span>
                                </div>
                                <p class="text-slate-300 truncate">{{ $recent->material?->title ?? __('Material') }}</p>
                                <p class="text-[11px] text-slate-500">
                                    {{ $recent->schoolClass?->title ?? '' }}
                                    &middot; {{ $recent->month->format('M Y') }}
                                    @if ($recent->reprint_request_id !== null)
                                        &middot; <span class="text-indigo-400">{{ __('Reprint') }}</span>
                                    @endif
                                </p>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>

            <div class="pt-4 border-t border-slate-800 text-xs text-slate-400 flex items-center justify-between">
                <div>
                    <span class="block text-slate-500">{{ __('Operator') }}</span>
                    <span class="font-bold text-slate-200">{{ auth()->user()?->name }}</span>
                </div>
                <span class="px-2.5 py-1 rounded-lg bg-slate-800 text-slate-300 font-mono text-[11px]">
                    {{ __('COUNTER #1') }}
                </span>
            </div>
        </div>
    </div>

    {{-- Request Reprint Modal (§7.7, T-11.3) --}}
    @if ($showReprintModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/80 p-4">
            <div class="w-full max-w-md rounded-2xl bg-slate-900 border border-slate-700 shadow-2xl overflow-hidden">
                <div class="flex items-center justify-between border-b border-slate-800 px-6 py-4">
                    <div>
                        <h3 class="text-base font-bold text-white">{{ __('Request Single-Use Reprint') }}</h3>
                        <p class="text-xs text-slate-400">{{ $reprintMaterialTitle }} &middot; {{ $reprintStudentName }}</p>
                    </div>
                    <button
                        type="button"
                        wire:click="closeReprintModal"
                        class="rounded-lg p-1 text-slate-400 hover:bg-slate-800 hover:text-white"
                    >
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <form wire:submit.prevent="submitReprintRequest" class="p-6 space-y-4">
                    <div>
                        <label class="block text-xs font-semibold text-slate-300 mb-1.5">{{ __('Reason for Extra Copy') }} *</label>
                        <textarea
                            wire:model="reprintReason"
                            rows="3"
                            placeholder="{{ __('e.g. Torn copy during stapling, printer paper jam, or verified lost handout...') }}"
                            class="w-full rounded-xl border-slate-700 bg-slate-950 text-sm text-white placeholder-slate-500 focus:border-amber-500 focus:ring-amber-500"
                        ></textarea>
                        @error('reprintReason')
                            <p class="mt-1 text-xs text-rose-400">{{ $message }}</p>
                        @enderror
                    </div>

                    <p class="text-[11px] text-slate-400">
                        {{ __('An administrator must approve this request before 1 extra copy can be printed for this month.') }}
                    </p>

                    <div class="flex justify-end gap-3 pt-2 border-t border-slate-800">
                        <button
                            type="button"
                            wire:click="closeReprintModal"
                            class="rounded-xl border border-slate-700 bg-slate-800 px-4 py-2 text-xs font-semibold text-slate-200 hover:bg-slate-700"
                        >
                            {{ __('Cancel') }}
                        </button>
                        <button
                            type="submit"
                            class="rounded-xl bg-amber-600 px-4 py-2 text-xs font-bold text-white hover:bg-amber-500"
                        >
                            {{ __('Submit Reprint Request') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>

@script
<script>
    Alpine.data('printingStationController', () => ({
        audioCtx: null,
        html5QrCode: null,
        cameraStatusMessage: '{{ __("Initializing camera...") }}',
        lastScannedText: '',
        lastScanTimestamp: 0,

        init() {
            this.focusWedgeInput();
        },

        focusWedgeInput() {
            this.$nextTick(() => {
                if (this.$refs.wedgeInput) {
                    this.$refs.wedgeInput.focus();
                }
            });
        },

        unlockAudio() {
            if (!this.audioCtx && (window.AudioContext || window.webkitAudioContext)) {
                const AudioCtx = window.AudioContext || window.webkitAudioContext;
                this.audioCtx = new AudioCtx();
            }
            if (this.audioCtx && this.audioCtx.state === 'suspended') {
                this.audioCtx.resume().catch(() => {});
            }
        },

        handleFeedback(detail) {
            if (detail && detail.playSound) {
                this.playTone(detail.tone || 'red');
            }
            this.focusWedgeInput();
        },

        playTone(tone) {
            try {
                this.unlockAudio();
                if (!this.audioCtx) return;
                const now = this.audioCtx.currentTime;
                const osc = this.audioCtx.createOscillator();
                const gain = this.audioCtx.createGain();
                osc.type = tone === 'green' ? 'sine' : 'triangle';
                osc.frequency.setValueAtTime(tone === 'green' ? 980 : (tone === 'amber' ? 620 : 220), now);
                gain.gain.setValueAtTime(0.2, now);
                gain.gain.exponentialRampToValueAtTime(0.001, now + 0.16);
                osc.connect(gain);
                gain.connect(this.audioCtx.destination);
                osc.start(now);
                osc.stop(now + 0.17);
            } catch (e) {}
        },

        async toggleCameraStream(active) {
            if (!window.Html5Qrcode) {
                this.cameraStatusMessage = '{{ __("QR library unavailable.") }}';
                return;
            }
            if (active) {
                try {
                    if (!this.html5QrCode) {
                        this.html5QrCode = new window.Html5Qrcode('printing-qr-reader');
                    }
                    await this.html5QrCode.start(
                        { facingMode: 'environment' },
                        { fps: 10, qrbox: { width: 220, height: 220 } },
                        (decodedText) => {
                            const nowMs = Date.now();
                            if (decodedText === this.lastScannedText && (nowMs - this.lastScanTimestamp) < 1800) return;
                            this.lastScannedText = decodedText;
                            this.lastScanTimestamp = nowMs;
                            this.$wire.submitScan(decodedText);
                        },
                        () => {}
                    );
                    this.cameraStatusMessage = '{{ __("Camera scanning active") }}';
                } catch (err) {
                    this.cameraStatusMessage = '{{ __("Camera permission denied or unavailable.") }}';
                }
            } else if (this.html5QrCode && this.html5QrCode.isScanning) {
                await this.html5QrCode.stop().catch(() => {});
                this.focusWedgeInput();
            }
        }
    }));
</script>
@endscript
