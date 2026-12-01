<div
    class="h-full flex flex-col justify-between space-y-5"
    x-data="attendanceStationController()"
    x-on:station-scan-feedback.window="handleFeedback($event.detail)"
    x-on:station-camera-toggle.window="toggleCameraStream($event.detail.active)"
    x-on:station-refocus.window="focusWedgeInput()"
>
    <!-- Top Station Control & Metrics Bar -->
    <div class="bg-slate-900/95 rounded-2xl border border-slate-800 p-4 flex flex-col lg:flex-row lg:items-center justify-between gap-4 shadow-xl">
        <!-- Session Lock / Picker Filter -->
        <div class="flex flex-col sm:flex-row sm:items-center gap-3 flex-1">
            <div class="flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-slate-400 shrink-0">
                <svg class="w-4 h-4 text-brand-400" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5" />
                </svg>
                <span>{{ __('Session Mode') }}:</span>
            </div>
            <select
                wire:model.live="selectedSessionId"
                x-on:change="focusWedgeInput()"
                class="w-full sm:max-w-sm text-xs font-semibold rounded-xl border border-slate-700 bg-slate-800 text-slate-100 px-3 py-2 focus:ring-brand-500 focus:border-brand-500"
            >
                <option value="">{{ __('Auto-Detect Student Enrolled Session (Smart Picker)') }}</option>
                @foreach ($todaySessions as $sess)
                    <option value="{{ $sess->id }}">
                        {{ $sess->schoolClass?->title ?? $sess->title }} ({{ substr((string) $sess->starts_at, 0, 5) }} - {{ substr((string) $sess->ends_at, 0, 5) }})
                    </option>
                @endforeach
            </select>
        </div>

        <!-- Quick Live Counters & Hardware Controls -->
        <div class="flex flex-wrap items-center justify-between lg:justify-end gap-3">
            <!-- Today Counters -->
            <div class="flex items-center gap-2 text-xs">
                <span class="px-2.5 py-1 rounded-lg bg-emerald-950/70 border border-emerald-800/70 text-emerald-300 font-mono font-bold">
                    ✓ {{ $presentTodayCount }} {{ __('Present') }}
                </span>
                <span class="px-2.5 py-1 rounded-lg bg-amber-950/70 border border-amber-800/70 text-amber-300 font-mono font-bold">
                    ⏱ {{ $lateTodayCount }} {{ __('Late') }}
                </span>
                <span class="px-2.5 py-1 rounded-lg bg-rose-950/70 border border-rose-800/70 text-rose-300 font-mono font-bold">
                    ✕ {{ $rejectedTodayCount }} {{ __('Blocked') }}
                </span>
            </div>

            <!-- Hardware Toggles -->
            <div class="flex items-center gap-2">
                <button
                    type="button"
                    wire:click="toggleCamera"
                    class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-xs font-bold transition-colors cursor-pointer {{ $cameraActive ? 'bg-cyan-600 text-white shadow-md shadow-cyan-500/20' : 'bg-slate-800 text-slate-300 hover:bg-slate-700 border border-slate-700' }}"
                >
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6.827 6.175A2.31 2.31 0 0 1 5.186 7.23c-.38.054-.757.112-1.134.175C2.999 7.58 2.25 8.507 2.25 9.574V18a2.25 2.25 0 0 0 2.25 2.25h15A2.25 2.25 0 0 0 21.75 18V9.574c0-1.067-.75-1.994-1.802-2.169a47.865 47.865 0 0 0-1.134-.175 2.31 2.31 0 0 1-1.64-1.055l-.822-1.316a2.192 2.192 0 0 0-1.736-1.039 48.774 48.774 0 0 0-5.232 0 2.192 2.192 0 0 0-1.736 1.039l-.821 1.316Z" />
                        <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 12.75a4.5 4.5 0 1 1-9 0 4.5 4.5 0 0 1 9 0Z" />
                    </svg>
                    <span>{{ $cameraActive ? __('Camera Active') : __('Enable Camera') }}</span>
                </button>

                <button
                    type="button"
                    wire:click="toggleSound"
                    x-on:click="unlockAudio()"
                    class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-xs font-bold transition-colors cursor-pointer {{ $soundEnabled ? 'bg-slate-800 text-emerald-300 border border-emerald-700/50 hover:bg-slate-700' : 'bg-slate-800 text-slate-400 border border-slate-700 hover:bg-slate-700' }}"
                    title="{{ __('Toggle Result Sound') }}"
                >
                    @if ($soundEnabled)
                        <span>🔊 {{ __('Sound On') }}</span>
                    @else
                        <span>🔇 {{ __('Muted') }}</span>
                    @endif
                </button>
            </div>
        </div>
    </div>

    <!-- Main Kiosk Grid -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 flex-1">
        <!-- Left & Center: Scanner + Visual Identity Verification Card (2 Cols) -->
        <div class="lg:col-span-2 flex flex-col space-y-5">
            <!-- USB-Wedge & Manual Barcode Input Bar -->
            <form wire:submit.prevent="submitScan" class="bg-slate-900 rounded-2xl border border-slate-800 p-4 flex flex-col sm:flex-row items-stretch sm:items-center gap-3 shadow-lg">
                <div class="relative flex-1">
                    <div class="absolute inset-y-0 left-3.5 flex items-center pointer-events-none">
                        <span class="w-2.5 h-2.5 rounded-full bg-emerald-400 animate-pulse"></span>
                    </div>
                    <input
                        x-ref="wedgeInput"
                        type="text"
                        wire:model="qrPayload"
                        autocomplete="off"
                        autofocus
                        placeholder="{{ __('USB Scanner Ready — Scan Student QR Card or Enter Token...') }}"
                        class="w-full pl-9 pr-4 py-3 text-sm font-mono rounded-xl border border-slate-700 bg-slate-950 text-white placeholder-slate-500 focus:ring-2 focus:ring-brand-500 focus:border-brand-500"
                    />
                </div>
                <button
                    type="submit"
                    class="px-5 py-3 rounded-xl text-xs font-black uppercase tracking-wider text-white bg-brand-600 hover:bg-brand-500 active:scale-[0.98] transition-all cursor-pointer shrink-0"
                >
                    {{ __('Check In / Verify') }}
                </button>
                @if ($lastScanResult !== null)
                    <button
                        type="button"
                        wire:click="clearDisplay"
                        class="px-4 py-3 rounded-xl text-xs font-bold text-slate-300 bg-slate-800 hover:bg-slate-700 border border-slate-700 transition-colors cursor-pointer shrink-0"
                    >
                        {{ __('Clear') }}
                    </button>
                @endif
            </form>

            <!-- Camera Preview Panel (Shown when cameraActive = true) -->
            <div x-show="$wire.cameraActive" x-cloak class="bg-slate-900 rounded-3xl border border-cyan-500/40 p-4 shadow-2xl space-y-3">
                <div class="flex items-center justify-between text-xs">
                    <span class="font-bold text-cyan-300 flex items-center gap-2">
                        <span class="w-2 h-2 rounded-full bg-cyan-400 animate-ping"></span>
                        {{ __('Live Camera QR Scanner (§7.4)') }}
                    </span>
                    <span class="text-slate-400 text-[11px]" x-text="cameraStatusMessage"></span>
                </div>
                <div wire:ignore class="rounded-2xl overflow-hidden bg-black border border-slate-800 max-w-md mx-auto">
                    <div id="station-qr-reader" class="w-full"></div>
                </div>
            </div>

            <!-- Primary Verification & Feedback Viewport (§7.4) -->
            @if ($lastScanResult === null)
                <!-- Standby Screen -->
                <div class="flex-1 bg-slate-900 rounded-3xl border border-slate-800 p-8 flex flex-col items-center justify-center text-center relative overflow-hidden shadow-2xl min-h-[340px]">
                    <div class="absolute inset-0 bg-gradient-to-b from-brand-500/10 via-transparent to-black/50 pointer-events-none"></div>
                    <div class="w-48 h-48 sm:w-56 sm:h-56 border-2 border-brand-400/70 rounded-3xl relative flex items-center justify-center bg-black/40 shadow-inner mb-6">
                        <div class="absolute inset-x-0 h-1 bg-gradient-to-r from-transparent via-cyan-400 to-transparent shadow-lg shadow-cyan-400/50 animate-pulse"></div>
                        <svg class="w-20 h-20 text-brand-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm12 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z"/>
                        </svg>
                    </div>
                    <h2 class="text-xl sm:text-2xl font-black text-white tracking-tight">{{ __('Ready for Next Student Pass') }}</h2>
                    <p class="text-xs sm:text-sm text-slate-400 mt-1 max-w-md">
                        {{ __('Hold student QR ID card to the USB scanner or enable device camera. Student photo, enrollment, and fee status display immediately.') }}
                    </p>
                </div>
            @else
                <!-- Active Result Verification Card (Large Photo + Green / Amber / Red Status + Today's Classes & Payment Status) -->
                @php
                    $tone = $lastScanResult['tone'];
                    $borderClass = match ($tone) {
                        'green' => 'border-emerald-500 ring-4 ring-emerald-500/20 bg-gradient-to-br from-emerald-950/60 via-slate-900 to-slate-900',
                        'amber' => 'border-amber-500 ring-4 ring-amber-500/20 bg-gradient-to-br from-amber-950/60 via-slate-900 to-slate-900',
                        default => 'border-rose-500 ring-4 ring-rose-500/20 bg-gradient-to-br from-rose-950/60 via-slate-900 to-slate-900',
                    };
                    $bannerClass = match ($tone) {
                        'green' => 'bg-emerald-500 text-slate-950',
                        'amber' => 'bg-amber-400 text-slate-950',
                        default => 'bg-rose-600 text-white',
                    };
                    $photoBorderClass = match ($tone) {
                        'green' => 'border-emerald-400 shadow-emerald-500/30',
                        'amber' => 'border-amber-400 shadow-amber-500/30',
                        default => 'border-rose-500 shadow-rose-500/30',
                    };
                @endphp

                <div class="flex-1 rounded-3xl border-2 p-6 sm:p-7 shadow-2xl flex flex-col justify-between space-y-6 {{ $borderClass }}">
                    <!-- Top Status Banner -->
                    <div class="rounded-2xl px-5 py-3.5 flex flex-wrap items-center justify-between gap-3 shadow-lg {{ $bannerClass }}">
                        <div class="flex items-center gap-3">
                            <span class="text-2xl font-black">
                                @if ($tone === 'green')
                                    ✓
                                @elseif ($tone === 'amber')
                                    ⚠
                                @else
                                    ✕
                                @endif
                            </span>
                            <div>
                                <div class="text-base sm:text-lg font-black uppercase tracking-wide">
                                    {{ $lastScanResult['attendance_status_label'] ?? $lastScanResult['result_label'] }}
                                </div>
                                <div class="text-xs font-bold opacity-90">
                                    {{ $lastScanResult['message'] }}
                                </div>
                            </div>
                        </div>
                        <span class="font-mono text-xs font-black px-2.5 py-1 rounded-lg bg-black/20">
                            {{ $lastScanResult['scanned_at'] }}
                        </span>
                    </div>

                    <!-- Student Large Photo + Identity Block (§7.4 Visual Match Confirmation) -->
                    @if ($lastScanResult['student'])
                        @php $stu = $lastScanResult['student']; @endphp
                        <div class="flex flex-col sm:flex-row items-center sm:items-start gap-6 bg-slate-950/60 rounded-2xl p-5 border border-slate-800/80">
                            <!-- Large Student Photo -->
                            <div class="w-36 h-36 sm:w-44 sm:h-44 rounded-3xl border-4 overflow-hidden shrink-0 shadow-2xl bg-slate-800 flex items-center justify-center {{ $photoBorderClass }}">
                                @if ($stu['photo_url'])
                                    <img src="{{ $stu['photo_url'] }}" alt="{{ $stu['full_name'] }}" class="w-full h-full object-cover" />
                                @else
                                    <span class="text-4xl sm:text-5xl font-black text-slate-300">
                                        {{ $stu['initials'] }}
                                    </span>
                                @endif
                            </div>

                            <!-- Identity & Match Details -->
                            <div class="flex-1 text-center sm:text-left space-y-3">
                                <div>
                                    <div class="flex flex-wrap items-center justify-center sm:justify-start gap-2 mb-1">
                                        <span class="font-mono text-xs sm:text-sm font-black px-3 py-1 rounded-lg bg-brand-500/20 text-brand-300 border border-brand-500/30">
                                            {{ $stu['student_code'] }}
                                        </span>
                                        <span class="px-2.5 py-1 rounded-full text-[11px] font-bold border {{ $stu['status_badge'] }}">
                                            {{ $stu['status_label'] }}
                                        </span>
                                    </div>
                                    <h3 class="text-2xl sm:text-3xl font-black text-white tracking-tight">
                                        {{ $stu['full_name'] }}
                                    </h3>
                                </div>

                                @if ($lastScanResult['session'])
                                    @php $sess = $lastScanResult['session']; @endphp
                                    <div class="p-3 rounded-xl bg-slate-900 border border-slate-800 text-xs flex flex-wrap items-center justify-between gap-2">
                                        <div>
                                            <span class="text-slate-400 text-[10px] font-bold uppercase block">{{ __('Matched Session') }}</span>
                                            <span class="font-bold text-slate-100">{{ $sess['class_title'] }}</span>
                                        </div>
                                        <div class="text-right font-mono text-slate-300">
                                            <span class="block">{{ $sess['starts_at'] }}</span>
                                            <span class="text-[10px] text-slate-400">{{ $sess['room'] }}</span>
                                        </div>
                                    </div>
                                @endif

                                <!-- Today's Classes & Payment Status (§7.4) -->
                                <div class="space-y-2 pt-1">
                                    <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">
                                        {{ __("Today's Classes & Payment Status") }}
                                    </p>
                                    @if (empty($lastScanResult['today_classes']))
                                        <p class="text-xs text-slate-500 italic">{{ __('No enrolled sessions scheduled for today.') }}</p>
                                    @else
                                        <div class="grid grid-cols-1 gap-2">
                                            @foreach ($lastScanResult['today_classes'] as $tc)
                                                <div class="px-3.5 py-2.5 rounded-xl border text-xs flex flex-wrap items-center justify-between gap-2 {{ $tc['is_matched'] ? 'bg-brand-950/50 border-brand-500/50' : 'bg-slate-900/80 border-slate-800' }}">
                                                    <div>
                                                        <span class="font-bold text-white">{{ $tc['class_title'] }}</span>
                                                        <span class="text-slate-400 text-[11px] ml-2 font-mono">{{ $tc['starts_at'] }} - {{ $tc['ends_at'] }} &bull; {{ $tc['room'] }}</span>
                                                    </div>
                                                    @if ($tc['payment_cleared'])
                                                        <span class="px-2 py-0.5 rounded-md text-[10px] font-bold bg-emerald-500/20 text-emerald-300 border border-emerald-500/30">
                                                            ✓ {{ __('Fee Cleared / Free Card') }}
                                                        </span>
                                                    @else
                                                        <span class="px-2 py-0.5 rounded-md text-[10px] font-bold bg-rose-500/20 text-rose-300 border border-rose-500/30">
                                                            ✕ {{ __('Fee Unpaid') }}
                                                        </span>
                                                    @endif
                                                </div>
                                            @endforeach
                                        </div>
                                    @endif
                                </div>
                            </div>
                        </div>
                    @else
                        <!-- Unknown Card Notice -->
                        <div class="p-8 bg-slate-950/60 rounded-2xl border border-rose-800/60 text-center space-y-2">
                            <p class="text-lg font-bold text-rose-300">{{ __('Unrecognized QR Token') }}</p>
                            <p class="text-xs text-slate-400">{{ __('No registered student pass matches this token within the institution. Ask the student to confirm their card at the administration office.') }}</p>
                        </div>
                    @endif
                </div>
            @endif
        </div>

        <!-- Right Sidebar: Live Recent Scans Stream -->
        <div class="bg-slate-900/90 rounded-3xl border border-slate-800 p-5 flex flex-col justify-between shadow-xl">
            <div class="space-y-4">
                <div class="flex items-center justify-between pb-3 border-b border-slate-800">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-slate-400">{{ __('Recent Station Scans') }}</h3>
                    <span class="text-[11px] text-cyan-400 font-mono">{{ $recentScans->count() }} {{ __('Logged') }}</span>
                </div>

                <div class="space-y-2.5 max-h-[520px] overflow-y-auto pr-1">
                    @forelse ($recentScans as $log)
                        <div class="p-3 rounded-2xl bg-slate-950/70 border border-slate-800/90 flex items-center justify-between gap-3 text-xs">
                            <div class="flex items-center gap-3 min-w-0">
                                <div class="w-10 h-10 rounded-xl bg-slate-800 border border-slate-700 flex items-center justify-center font-bold text-slate-300 shrink-0 overflow-hidden">
                                    @if ($log->student && $log->student->photo_file_id && $log->student->photo)
                                        <img src="{{ $log->student->photo->getInlineUrl() }}" alt="{{ $log->student->full_name }}" class="w-full h-full object-cover" />
                                    @elseif ($log->student)
                                        <span>{{ strtoupper(substr($log->student->first_name, 0, 1).substr($log->student->last_name, 0, 1)) }}</span>
                                    @else
                                        <span>?</span>
                                    @endif
                                </div>
                                <div class="min-w-0">
                                    <p class="font-bold text-slate-100 truncate">
                                        {{ $log->student?->full_name ?? __('Unknown Token') }}
                                    </p>
                                    <p class="text-[10px] text-slate-400 truncate">
                                        {{ $log->student?->student_code ?? __('Unrecognized') }}
                                        @if ($log->session?->schoolClass)
                                            &bull; {{ $log->session->schoolClass->title }}
                                        @endif
                                    </p>
                                </div>
                            </div>
                            <div class="text-right shrink-0 space-y-1">
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold border {{ $log->result->badgeClasses() }}">
                                    {{ $log->result->label() }}
                                </span>
                                <p class="text-[10px] font-mono text-slate-500">
                                    {{ $log->created_at?->setTimezone($timezone)->format('H:i:s') }}
                                </p>
                            </div>
                        </div>
                    @empty
                        <div class="p-6 rounded-2xl bg-slate-950/60 border border-slate-800 text-xs text-slate-500 text-center">
                            {{ __('No scans processed in this station yet.') }}
                        </div>
                    @endforelse
                </div>
            </div>

            <!-- Station Operator Info -->
            <div class="pt-4 mt-4 border-t border-slate-800 text-xs text-slate-400 flex items-center justify-between">
                <div>
                    <span class="block text-[10px] text-slate-500 uppercase font-bold">{{ __('Station Operator') }}</span>
                    <span class="font-bold text-slate-200">{{ auth()->user()?->name ?? 'Marshal Staff' }}</span>
                </div>
                <span class="px-2.5 py-1 rounded-lg bg-slate-800 text-slate-300 font-mono text-[11px] border border-slate-700">
                    {{ strtoupper($stationName) }}
                </span>
            </div>
        </div>
    </div>

    <!-- Overlapping Sessions Picker Modal (§7.4) -->
    @if (! empty($pickerSessions))
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/85 backdrop-blur-sm" role="dialog" aria-modal="true">
            <div class="bg-slate-900 rounded-3xl max-w-md w-full p-6 border-2 border-amber-500/60 shadow-2xl space-y-5">
                <div class="flex items-center justify-between pb-3 border-b border-slate-800">
                    <div>
                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase bg-amber-500/20 text-amber-300 border border-amber-500/30">
                            {{ __('Overlapping Sessions Detected (§7.4)') }}
                        </span>
                        <h3 class="text-lg font-black text-white mt-1.5">{{ __('Pick Class Session for Check-In') }}</h3>
                    </div>
                    <button type="button" wire:click="cancelPicker" class="p-1.5 rounded-xl text-slate-400 hover:text-white hover:bg-slate-800">
                        ✕
                    </button>
                </div>

                @if ($lastScanResult && $lastScanResult['student'])
                    <div class="flex items-center gap-3 p-3 rounded-2xl bg-slate-950/80 border border-slate-800">
                        <div class="w-12 h-12 rounded-xl bg-slate-800 overflow-hidden flex items-center justify-center font-bold text-slate-200 shrink-0">
                            @if ($lastScanResult['student']['photo_url'])
                                <img src="{{ $lastScanResult['student']['photo_url'] }}" alt="{{ $lastScanResult['student']['full_name'] }}" class="w-full h-full object-cover" />
                            @else
                                <span>{{ $lastScanResult['student']['initials'] }}</span>
                            @endif
                        </div>
                        <div>
                            <p class="font-bold text-white text-sm">{{ $lastScanResult['student']['full_name'] }}</p>
                            <p class="font-mono text-xs text-brand-400">{{ $lastScanResult['student']['student_code'] }}</p>
                        </div>
                    </div>
                @endif

                <div class="space-y-2.5">
                    @foreach ($pickerSessions as $ps)
                        <button
                            type="button"
                            wire:click="pickSession({{ $ps['id'] }})"
                            class="w-full p-4 rounded-2xl bg-slate-800 hover:bg-brand-600 border border-slate-700 hover:border-brand-400 text-left transition-all cursor-pointer group flex items-center justify-between gap-3"
                        >
                            <div>
                                <p class="font-bold text-white text-sm">{{ $ps['class_title'] }}</p>
                                <p class="text-xs text-slate-400 group-hover:text-brand-100 mt-0.5">
                                    {{ $ps['starts_at'] }} - {{ $ps['ends_at'] }} &bull; {{ $ps['room'] }}
                                </p>
                            </div>
                            <span class="px-3 py-1.5 rounded-xl bg-slate-900/70 group-hover:bg-white/20 text-xs font-bold text-brand-300 group-hover:text-white shrink-0">
                                {{ __('Select') }} &rarr;
                            </span>
                        </button>
                    @endforeach
                </div>

                <div class="pt-2 flex justify-end">
                    <button type="button" wire:click="cancelPicker" class="px-4 py-2 rounded-xl text-xs font-semibold text-slate-400 hover:text-white hover:bg-slate-800 transition-colors">
                        {{ __('Cancel') }}
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>

@script
<script>
    Alpine.data('attendanceStationController', () => ({
        audioCtx: null,
        html5QrCode: null,
        lastScannedText: '',
        lastScanTimestamp: 0,
        cameraStatusMessage: '{{ __("Initializing camera...") }}',

        init() {
            this.focusWedgeInput();
        },

        focusWedgeInput() {
            this.$nextTick(() => {
                const input = this.$refs.wedgeInput;
                if (input && document.activeElement?.tagName !== 'SELECT') {
                    input.focus();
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

                if (tone === 'green') {
                    // Pleasant ascending confirmation chime
                    this.beep(880, now, 0.09, 'sine', 0.25);
                    this.beep(1174.66, now + 0.1, 0.14, 'sine', 0.28);
                } else if (tone === 'amber') {
                    // Neutral double alert tone (duplicate / picker)
                    this.beep(660, now, 0.1, 'triangle', 0.22);
                    this.beep(523.25, now + 0.12, 0.12, 'triangle', 0.22);
                } else {
                    // Distinct error buzz (revoked / unpaid / invalid)
                    this.beep(240, now, 0.14, 'sawtooth', 0.2);
                    this.beep(190, now + 0.16, 0.2, 'sawtooth', 0.2);
                }
            } catch (e) {
                // Ignore Web Audio autoplay restrictions silently
            }
        },

        beep(freq, startTime, duration, type, volume) {
            const osc = this.audioCtx.createOscillator();
            const gain = this.audioCtx.createGain();
            osc.type = type;
            osc.frequency.setValueAtTime(freq, startTime);
            gain.gain.setValueAtTime(volume, startTime);
            gain.gain.exponentialRampToValueAtTime(0.001, startTime + duration);
            osc.connect(gain);
            gain.connect(this.audioCtx.destination);
            osc.start(startTime);
            osc.stop(startTime + duration);
        },

        async toggleCameraStream(active) {
            if (active) {
                await this.startCamera();
            } else {
                await this.stopCamera();
            }
        },

        async startCamera() {
            if (!window.Html5Qrcode) {
                this.cameraStatusMessage = '{{ __("QR library unavailable.") }}';
                return;
            }
            try {
                this.cameraStatusMessage = '{{ __("Requesting camera permission...") }}';
                if (!this.html5QrCode) {
                    this.html5QrCode = new window.Html5Qrcode('station-qr-reader');
                }
                await this.html5QrCode.start(
                    { facingMode: 'environment' },
                    { fps: 10, qrbox: { width: 240, height: 240 } },
                    (decodedText) => {
                        const nowMs = Date.now();
                        if (decodedText === this.lastScannedText && (nowMs - this.lastScanTimestamp) < 1800) {
                            return;
                        }
                        this.lastScannedText = decodedText;
                        this.lastScanTimestamp = nowMs;
                        this.$wire.submitScan(decodedText);
                    },
                    () => {}
                );
                this.cameraStatusMessage = '{{ __("Camera scanning active") }}';
            } catch (err) {
                this.cameraStatusMessage = '{{ __("Camera error or permission denied.") }}';
            }
        },

        async stopCamera() {
            if (this.html5QrCode && this.html5QrCode.isScanning) {
                try {
                    await this.html5QrCode.stop();
                } catch (e) {
                    // Ignore stop failures
                }
            }
            this.focusWedgeInput();
        }
    }));
</script>
@endscript
