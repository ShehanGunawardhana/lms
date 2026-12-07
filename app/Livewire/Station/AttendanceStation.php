<?php

declare(strict_types=1);

namespace App\Livewire\Station;

use App\Enums\AttendanceStatus;
use App\Enums\RoleName;
use App\Enums\ScanResult;
use App\Models\AttendanceRecord;
use App\Models\ClassSession;
use App\Models\Institution;
use App\Models\ScanLog;
use App\Models\Student;
use App\Models\User;
use App\Services\AttendanceService;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.station')]
class AttendanceStation extends Component
{
    use AuthorizesRequests;

    public string $qrPayload = '';

    public ?int $selectedSessionId = null;

    public string $stationName = 'Main Gate Kiosk';

    public bool $soundEnabled = true;

    public bool $cameraActive = false;

    /**
     * Last scan result formatted for visual feedback (large photo, result, today's classes & payment status).
     *
     * @var array<string, mixed>|null
     */
    public ?array $lastScanResult = null;

    /**
     * Pending session picker state when a student is enrolled in multiple overlapping sessions (§7.4).
     */
    public string $pendingPickerPayload = '';

    /**
     * @var array<int, array<string, mixed>>
     */
    public array $pickerSessions = [];

    public function mount(): void
    {
        /** @var User|null $user */
        $user = auth()->user();
        if ($user === null || ! $user->hasAnyRole([
            RoleName::SuperAdmin->value,
            RoleName::Admin->value,
            RoleName::AttendanceMarshal->value,
        ])) {
            abort(403, __('Access restricted to attendance station operators.'));
        }
    }

    public function toggleSound(): void
    {
        $this->soundEnabled = ! $this->soundEnabled;
    }

    public function toggleCamera(): void
    {
        $this->cameraActive = ! $this->cameraActive;
        $this->dispatch('station-camera-toggle', active: $this->cameraActive);
    }

    public function submitScan(?string $payload = null, ?int $sessionId = null): void
    {
        /** @var User|null $operator */
        $operator = auth()->user();
        if ($operator === null || ! $operator->hasAnyRole([
            RoleName::SuperAdmin->value,
            RoleName::Admin->value,
            RoleName::AttendanceMarshal->value,
        ])) {
            abort(403);
        }

        $rawCode = trim($payload ?? $this->qrPayload);
        $this->qrPayload = '';

        if ($rawCode === '') {
            return;
        }

        $institutionId = current_institution_id() ?? ($operator->institution_id ?? 1);

        // Rate limit rapid-fire station scan attempts (§14, T-8.3)
        $rateLimitKey = 'attendance-scan-livewire:'.$operator->id.'|'.request()->ip();
        $maxPerMinute = (int) portal_setting('attendance.scan_rate_limit_per_min', 120);

        if (RateLimiter::tooManyAttempts($rateLimitKey, max(1, $maxPerMinute))) {
            $retryAfter = RateLimiter::availableIn($rateLimitKey);

            if (function_exists('audit')) {
                audit(
                    'attendance.scan_rate_limited',
                    "Attendance station scan rate limit exceeded by operator {$operator->name}",
                    $operator,
                    ['ip_address' => request()->ip(), 'retry_after' => $retryAfter],
                    $operator
                );
            }

            $this->lastScanResult = [
                'ok' => false,
                'requires_picker' => false,
                'result_value' => 'rate_limited',
                'result_label' => __('Rate Limit Exceeded'),
                'attendance_status' => null,
                'attendance_status_label' => null,
                'tone' => 'red',
                'message' => __('Too many scan attempts. Please wait :seconds seconds before scanning again (§14).', ['seconds' => $retryAfter]),
                'student' => null,
                'session' => null,
                'payment_cleared' => false,
                'today_classes' => [],
                'scanned_at' => now()->setTimezone($this->resolveTimezone((int) $institutionId))->format('H:i:s'),
            ];

            $this->dispatch('station-scan-feedback', tone: 'red', playSound: $this->soundEnabled);

            return;
        }

        RateLimiter::hit($rateLimitKey, 60);

        $effectiveSessionId = $sessionId ?? $this->selectedSessionId;

        $service = app(AttendanceService::class);
        $response = $service->processScan(
            rawPayload: $rawCode,
            institutionId: (int) $institutionId,
            scannedBy: $operator,
            sessionId: $effectiveSessionId,
            station: $this->stationName
        );

        /** @var Student|null $student */
        $student = $response['student'];

        // Build formatted today's classes & payment status overview (§7.4)
        $todayClassesOverview = [];
        if ($student !== null) {
            foreach ($response['today_sessions'] as $todaySession) {
                $schoolClass = $todaySession->schoolClass;
                $feeCleared = $schoolClass !== null
                    ? $service->hasClearedFeeForClassMonth($student, $schoolClass, $todaySession->date)
                    : true;

                $todayClassesOverview[] = [
                    'session_id' => $todaySession->id,
                    'class_title' => $schoolClass !== null ? $schoolClass->title : ($todaySession->title ?? __('Class')),
                    'room' => $todaySession->room ?: ($schoolClass !== null ? ($schoolClass->room ?? __('Main Hall')) : __('Main Hall')),
                    'starts_at' => substr((string) $todaySession->starts_at, 0, 5),
                    'ends_at' => substr((string) $todaySession->ends_at, 0, 5),
                    'payment_cleared' => $feeCleared,
                    'is_matched' => $response['session']?->id === $todaySession->id,
                ];
            }
        }

        $studentData = null;
        if ($student !== null) {
            $studentData = [
                'id' => $student->id,
                'student_code' => $student->student_code,
                'full_name' => $student->full_name,
                'initials' => strtoupper(substr($student->first_name, 0, 1).substr($student->last_name, 0, 1)),
                'photo_url' => $student->photo_file_id && $student->photo
                    ? $student->photo->getInlineUrl()
                    : null,
                'status_label' => $student->resolvedStatus()->label(),
                'status_badge' => $student->resolvedStatus()->badgeClasses(),
            ];
        }

        // Overlapping Sessions Picker Handling (§7.4)
        if ($response['requires_session_picker']) {
            $this->pendingPickerPayload = $rawCode;
            $this->pickerSessions = $response['eligible_sessions']->map(function (ClassSession $sess) {
                $sessClass = $sess->schoolClass;

                return [
                    'id' => $sess->id,
                    'class_title' => $sessClass !== null ? $sessClass->title : ($sess->title ?? __('Session')),
                    'session_title' => $sess->title ?: __('Scheduled Session'),
                    'room' => $sess->room ?: ($sessClass !== null ? ($sessClass->room ?? __('Main Hall')) : __('Main Hall')),
                    'starts_at' => substr((string) $sess->starts_at, 0, 5),
                    'ends_at' => substr((string) $sess->ends_at, 0, 5),
                ];
            })->values()->all();

            $this->lastScanResult = [
                'ok' => false,
                'requires_picker' => true,
                'result_value' => 'pick_session',
                'result_label' => __('Select Class Session'),
                'attendance_status' => null,
                'tone' => 'amber',
                'message' => $response['message'],
                'student' => $studentData,
                'session' => null,
                'payment_cleared' => true,
                'today_classes' => $todayClassesOverview,
                'scanned_at' => now()->setTimezone($this->resolveTimezone((int) $institutionId))->format('H:i:s'),
            ];

            $this->dispatch('station-scan-feedback', tone: 'amber', playSound: $this->soundEnabled);

            return;
        }

        // Clear any pending picker state
        $this->pendingPickerPayload = '';
        $this->pickerSessions = [];

        /** @var ScanResult|null $scanResult */
        $scanResult = $response['result'];
        /** @var AttendanceStatus|null $attendanceStatus */
        $attendanceStatus = $response['attendance_status'];
        /** @var ClassSession|null $matchedSession */
        $matchedSession = $response['session'];
        $matchedClass = $matchedSession?->schoolClass;

        $this->lastScanResult = [
            'ok' => $response['ok'],
            'requires_picker' => false,
            'result_value' => $scanResult !== null ? $scanResult->value : 'unknown',
            'result_label' => $scanResult !== null ? $scanResult->label() : __('Unknown'),
            'attendance_status' => $attendanceStatus?->value,
            'attendance_status_label' => $attendanceStatus?->label(),
            'tone' => $response['tone'],
            'message' => $response['message'],
            'student' => $studentData,
            'session' => $matchedSession !== null ? [
                'id' => $matchedSession->id,
                'class_title' => $matchedClass !== null ? $matchedClass->title : ($matchedSession->title ?? __('Class')),
                'room' => $matchedSession->room ?: ($matchedClass !== null ? ($matchedClass->room ?? __('Main Hall')) : __('Main Hall')),
                'starts_at' => substr((string) $matchedSession->starts_at, 0, 5),
            ] : null,
            'payment_cleared' => $response['payment_cleared'],
            'today_classes' => $todayClassesOverview,
            'scanned_at' => now()->setTimezone($this->resolveTimezone((int) $institutionId))->format('H:i:s'),
        ];

        $this->dispatch('station-scan-feedback', tone: $response['tone'], playSound: $this->soundEnabled);
    }

    public function pickSession(int $sessionId): void
    {
        if ($this->pendingPickerPayload === '') {
            return;
        }

        $this->submitScan($this->pendingPickerPayload, $sessionId);
    }

    public function cancelPicker(): void
    {
        $this->pendingPickerPayload = '';
        $this->pickerSessions = [];
        $this->dispatch('station-refocus');
    }

    public function clearDisplay(): void
    {
        $this->lastScanResult = null;
        $this->pendingPickerPayload = '';
        $this->pickerSessions = [];
        $this->dispatch('station-refocus');
    }

    public function render(): View
    {
        /** @var User|null $user */
        $user = auth()->user();
        $institutionId = current_institution_id() ?? ($user !== null ? $user->institution_id : 1) ?? 1;
        $timezone = $this->resolveTimezone((int) $institutionId);
        $todayDate = Carbon::now($timezone)->toDateString();

        // Today's active scheduled sessions for optional station session lock/picker
        $todaySessions = ClassSession::where('institution_id', $institutionId)
            ->whereDate('date', $todayDate)
            ->where('status', '!=', 'cancelled')
            ->with('schoolClass')
            ->orderBy('starts_at')
            ->get();

        // Recent scan activity feed (latest 10 scan attempts)
        $recentScans = ScanLog::where('institution_id', $institutionId)
            ->with(['student.photo', 'session.schoolClass'])
            ->latest('created_at')
            ->latest('id')
            ->take(10)
            ->get();

        // Today's quick station metrics (single grouped aggregation query)
        $todayStartUtc = Carbon::now($timezone)->startOfDay()->setTimezone('UTC');
        $todayEndUtc = Carbon::now($timezone)->endOfDay()->setTimezone('UTC');

        $attendanceCounts = AttendanceRecord::where('institution_id', $institutionId)
            ->whereIn('status', [AttendanceStatus::Present->value, AttendanceStatus::Late->value])
            ->whereBetween('scanned_at', [$todayStartUtc, $todayEndUtc])
            ->selectRaw('status, COUNT(*) as aggregate_count')
            ->groupBy('status')
            ->pluck('aggregate_count', 'status');

        $presentTodayCount = (int) ($attendanceCounts[AttendanceStatus::Present->value] ?? 0);
        $lateTodayCount = (int) ($attendanceCounts[AttendanceStatus::Late->value] ?? 0);

        $rejectedTodayCount = ScanLog::where('institution_id', $institutionId)
            ->whereIn('result', [
                ScanResult::Revoked->value,
                ScanResult::Unknown->value,
                ScanResult::OutsideWindow->value,
                ScanResult::NotEnrolled->value,
                ScanResult::BlockedUnpaid->value,
            ])
            ->whereBetween('created_at', [$todayStartUtc, $todayEndUtc])
            ->count();

        return view('livewire.station.attendance-station', [
            'todaySessions' => $todaySessions,
            'recentScans' => $recentScans,
            'presentTodayCount' => $presentTodayCount,
            'lateTodayCount' => $lateTodayCount,
            'rejectedTodayCount' => $rejectedTodayCount,
            'timezone' => $timezone,
        ]);
    }

    private function resolveTimezone(int $institutionId): string
    {
        $tz = Cache::remember(
            Institution::timezoneCacheKey($institutionId),
            3600,
            static fn (): string => (string) (Institution::where('id', $institutionId)->value('timezone') ?? '')
        );

        if ($tz !== '') {
            return $tz;
        }

        return (string) config('portal.timezone', config('app.timezone', 'UTC'));
    }
}
