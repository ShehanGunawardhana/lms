<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\AttendanceMethod;
use App\Enums\AttendanceStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\ScanResult;
use App\Models\AttendanceRecord;
use App\Models\ClassSession;
use App\Models\Institution;
use App\Models\ScanLog;
use App\Models\SchoolClass;
use App\Models\Setting;
use App\Models\Student;
use App\Models\StudentToken;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

class AttendanceService
{
    public function __construct(
        private readonly SettingsService $settings
    ) {}

    /**
     * Process a QR attendance scan attempt and log every outcome to scan_logs (§7.4).
     *
     * @return array{
     *     ok: bool,
     *     result: ?ScanResult,
     *     requires_session_picker: bool,
     *     eligible_sessions: Collection<int, ClassSession>,
     *     attendance: ?AttendanceRecord,
     *     attendance_status: ?AttendanceStatus,
     *     student: ?Student,
     *     session: ?ClassSession,
     *     scan_log: ?ScanLog,
     *     payment_cleared: bool,
     *     today_sessions: Collection<int, ClassSession>,
     *     tone: 'green'|'amber'|'red',
     *     message: string
     * }
     */
    public function processScan(
        string $rawPayload,
        int $institutionId,
        ?User $scannedBy = null,
        ?int $sessionId = null,
        string $station = 'attendance',
        ?Carbon $scanTime = null
    ): array {
        $now = ($scanTime ?? now())->copy();
        $timezone = $this->resolveTimezone($institutionId);
        $localNow = $now->copy()->setTimezone($timezone);
        $hash = hash('sha256', trim($rawPayload));

        // 1. Lookup token by SHA-256 hash within institution
        $token = StudentToken::where('institution_id', $institutionId)
            ->where('token_hash', $hash)
            ->with(['student.photo', 'student.activeFreeCards', 'student.classes'])
            ->first();

        // Unknown token
        if ($token === null) {
            $log = $this->createScanLog(
                institutionId: $institutionId,
                studentId: null,
                sessionId: $sessionId,
                tokenId: null,
                result: ScanResult::Unknown,
                station: $station,
                scannedBy: $scannedBy,
                payloadHash: $hash,
                notes: __('Unrecognized QR token payload.')
            );

            return $this->responsePayload(
                ok: false,
                result: ScanResult::Unknown,
                message: __('Unknown or invalid QR code.'),
                scanLog: $log
            );
        }

        $student = $token->student;

        // Revoked token or blocked/left/suspended student (§7.3, §5.3)
        if ($token->isRevoked() || $student === null || $student->isSuspended() || $student->hasLeft()) {
            $reason = $token->isRevoked()
                ? ($token->revocation_reason ?: __('Card revoked'))
                : ($student === null ? __('Student record missing') : ($student->status_reason ?: $student->resolvedStatus()->label()));

            $log = $this->createScanLog(
                institutionId: $institutionId,
                studentId: $student?->id,
                sessionId: $sessionId,
                tokenId: $token->id,
                result: ScanResult::Revoked,
                station: $station,
                scannedBy: $scannedBy,
                payloadHash: $hash,
                notes: $reason
            );

            return $this->responsePayload(
                ok: false,
                result: ScanResult::Revoked,
                message: $token->isRevoked()
                    ? __('This card has been revoked: :reason', ['reason' => $reason])
                    : __('Student access blocked (:status): :reason', [
                        'status' => $student !== null ? $student->resolvedStatus()->label() : 'Invalid',
                        'reason' => $reason,
                    ]),
                student: $student,
                scanLog: $log
            );
        }

        // Update token last scan timestamp
        $token->update(['last_scanned_at' => $now]);

        // Load today's enrolled classes & sessions for student overview
        /** @var array<int> $enrolledClassIds */
        $enrolledClassIds = $student->classes()
            ->wherePivot('status', EnrollmentStatus::Active->value)
            ->pluck('school_classes.id')
            ->all();

        $todaySessions = $this->getEnrolledSessionsForDate($student, $institutionId, $localNow, $enrolledClassIds);

        // Read attendance window & late configuration (§19)
        $windowBefore = (int) $this->setting($institutionId, 'attendance.window_before_min', 30);
        $windowAfter = (int) $this->setting($institutionId, 'attendance.window_after_min', 30);
        $lateAfter = (int) $this->setting($institutionId, 'attendance.late_after_min', 15);
        $blockIfUnpaid = (bool) $this->setting($institutionId, 'attendance.block_if_unpaid', false);

        // 2. Session detection & enrollment check
        $targetSession = null;

        if ($sessionId !== null) {
            $targetSession = ClassSession::where('institution_id', $institutionId)
                ->with('schoolClass')
                ->find($sessionId);

            if ($targetSession === null || $targetSession->status === 'cancelled') {
                $log = $this->createScanLog(
                    institutionId: $institutionId,
                    studentId: $student->id,
                    sessionId: $targetSession?->id,
                    tokenId: $token->id,
                    result: ScanResult::OutsideWindow,
                    station: $station,
                    scannedBy: $scannedBy,
                    payloadHash: $hash,
                    notes: __('Selected session does not exist or is cancelled.')
                );

                return $this->responsePayload(
                    ok: false,
                    result: ScanResult::OutsideWindow,
                    message: __('Session is not active or has been cancelled.'),
                    student: $student,
                    session: $targetSession,
                    scanLog: $log,
                    todaySessions: $todaySessions
                );
            }

            if (! in_array($targetSession->class_id, $enrolledClassIds, true)) {
                $log = $this->createScanLog(
                    institutionId: $institutionId,
                    studentId: $student->id,
                    sessionId: $targetSession->id,
                    tokenId: $token->id,
                    result: ScanResult::NotEnrolled,
                    station: $station,
                    scannedBy: $scannedBy,
                    payloadHash: $hash,
                    notes: __('Student is not actively enrolled in class #:id.', ['id' => $targetSession->class_id])
                );

                $className = $targetSession->schoolClass !== null ? $targetSession->schoolClass->title : __('this class');

                return $this->responsePayload(
                    ok: false,
                    result: ScanResult::NotEnrolled,
                    message: __('Student is not enrolled in :class.', [
                        'class' => $className,
                    ]),
                    student: $student,
                    session: $targetSession,
                    scanLog: $log,
                    todaySessions: $todaySessions
                );
            }

            if (! $this->isWithinScanWindow($targetSession, $localNow, $timezone, $windowBefore, $windowAfter)) {
                $log = $this->createScanLog(
                    institutionId: $institutionId,
                    studentId: $student->id,
                    sessionId: $targetSession->id,
                    tokenId: $token->id,
                    result: ScanResult::OutsideWindow,
                    station: $station,
                    scannedBy: $scannedBy,
                    payloadHash: $hash,
                    notes: __('Scan at :time is outside allowed scan window.', ['time' => $localNow->format('H:i')])
                );

                $className = $targetSession->schoolClass !== null ? $targetSession->schoolClass->title : __('this session');

                return $this->responsePayload(
                    ok: false,
                    result: ScanResult::OutsideWindow,
                    message: __('Scan is outside the allowed window for :class.', [
                        'class' => $className,
                    ]),
                    student: $student,
                    session: $targetSession,
                    scanLog: $log,
                    todaySessions: $todaySessions
                );
            }
        } else {
            // Auto-detect active session(s) in scan window across enrolled classes
            $candidateSessions = $this->getEnrolledSessionsAroundNow($institutionId, $localNow, $enrolledClassIds);

            /** @var Collection<int, ClassSession> $inWindowSessions */
            $inWindowSessions = $candidateSessions->filter(
                fn (ClassSession $session) => $this->isWithinScanWindow($session, $localNow, $timezone, $windowBefore, $windowAfter)
            )->values();

            if ($inWindowSessions->count() > 1) {
                return [
                    'ok' => false,
                    'result' => null,
                    'requires_session_picker' => true,
                    'eligible_sessions' => $inWindowSessions,
                    'attendance' => null,
                    'attendance_status' => null,
                    'student' => $student,
                    'session' => null,
                    'scan_log' => null,
                    'payment_cleared' => true,
                    'today_sessions' => $todaySessions,
                    'tone' => 'amber',
                    'message' => __('Multiple overlapping sessions found. Please select a session to mark attendance.'),
                ];
            }

            if ($inWindowSessions->isEmpty()) {
                // Distinguish between OutsideWindow (enrolled session today, but outside window) and NotEnrolled (no enrolled session today)
                if ($todaySessions->isNotEmpty()) {
                    /** @var ClassSession $nearest */
                    $nearest = $todaySessions->first();
                    $log = $this->createScanLog(
                        institutionId: $institutionId,
                        studentId: $student->id,
                        sessionId: $nearest->id,
                        tokenId: $token->id,
                        result: ScanResult::OutsideWindow,
                        station: $station,
                        scannedBy: $scannedBy,
                        payloadHash: $hash,
                        notes: __('Enrolled sessions scheduled today, but none within active scan window.')
                    );

                    return $this->responsePayload(
                        ok: false,
                        result: ScanResult::OutsideWindow,
                        message: __('Outside scan window for today\'s enrolled classes.'),
                        student: $student,
                        session: $nearest,
                        scanLog: $log,
                        todaySessions: $todaySessions
                    );
                }

                $log = $this->createScanLog(
                    institutionId: $institutionId,
                    studentId: $student->id,
                    sessionId: null,
                    tokenId: $token->id,
                    result: ScanResult::NotEnrolled,
                    station: $station,
                    scannedBy: $scannedBy,
                    payloadHash: $hash,
                    notes: __('No active enrolled sessions found for this student today.')
                );

                return $this->responsePayload(
                    ok: false,
                    result: ScanResult::NotEnrolled,
                    message: __('Student has no enrolled class session happening now.'),
                    student: $student,
                    scanLog: $log,
                    todaySessions: $todaySessions
                );
            }

            /** @var ClassSession $targetSession */
            $targetSession = $inWindowSessions->first();
        }

        $schoolClass = $targetSession->schoolClass;
        $paymentCleared = $schoolClass !== null
            ? $this->hasClearedFeeForClassMonth($student, $schoolClass, $targetSession->date)
            : true;

        // 3. Duplicate scan check
        $existingRecord = AttendanceRecord::where('session_id', $targetSession->id)
            ->where('student_id', $student->id)
            ->first();

        if ($existingRecord !== null) {
            $log = $this->createScanLog(
                institutionId: $institutionId,
                studentId: $student->id,
                sessionId: $targetSession->id,
                tokenId: $token->id,
                result: ScanResult::Duplicate,
                station: $station,
                scannedBy: $scannedBy,
                payloadHash: $hash,
                notes: __('Duplicate scan; already marked as :status.', ['status' => $existingRecord->status->value])
            );

            return $this->responsePayload(
                ok: false,
                result: ScanResult::Duplicate,
                message: __('Already marked (:status) at :time.', [
                    'status' => $existingRecord->status->label(),
                    'time' => $existingRecord->scanned_at?->copy()->setTimezone($timezone)->format('H:i') ?? '--:--',
                ]),
                attendance: $existingRecord,
                attendanceStatus: $existingRecord->status,
                student: $student,
                session: $targetSession,
                scanLog: $log,
                paymentCleared: $paymentCleared,
                todaySessions: $todaySessions
            );
        }

        // 4. Optional Unpaid Fee Gate (§7.4)
        if ($blockIfUnpaid && ! $paymentCleared) {
            $log = $this->createScanLog(
                institutionId: $institutionId,
                studentId: $student->id,
                sessionId: $targetSession->id,
                tokenId: $token->id,
                result: ScanResult::BlockedUnpaid,
                station: $station,
                scannedBy: $scannedBy,
                payloadHash: $hash,
                notes: __('Fee payment for :month has not been cleared.', [
                    'month' => $targetSession->date->format('F Y'),
                ])
            );

            return $this->responsePayload(
                ok: false,
                result: ScanResult::BlockedUnpaid,
                message: __('Attendance blocked: fee unpaid for :month.', [
                    'month' => $targetSession->date->format('F Y'),
                ]),
                student: $student,
                session: $targetSession,
                scanLog: $log,
                paymentCleared: false,
                todaySessions: $todaySessions
            );
        }

        // 5. Present vs Late Cutoff Rule (§7.4)
        $sessionStart = $this->sessionStartCarbon($targetSession, $timezone);
        $lateCutoff = $sessionStart->copy()->addMinutes($lateAfter);
        $attendanceStatus = $localNow->gt($lateCutoff)
            ? AttendanceStatus::Late
            : AttendanceStatus::Present;

        /** @var array{attendance: AttendanceRecord, log: ScanLog} $saved */
        $saved = DB::transaction(function () use (
            $institutionId,
            $targetSession,
            $student,
            $attendanceStatus,
            $now,
            $scannedBy,
            $token,
            $station,
            $hash
        ) {
            $attendance = AttendanceRecord::create([
                'institution_id' => $institutionId,
                'session_id' => $targetSession->id,
                'student_id' => $student->id,
                'status' => $attendanceStatus,
                'scanned_at' => $now,
                'scanned_by' => $scannedBy?->id,
                'method' => AttendanceMethod::Qr,
            ]);

            $log = $this->createScanLog(
                institutionId: $institutionId,
                studentId: $student->id,
                sessionId: $targetSession->id,
                tokenId: $token->id,
                result: ScanResult::Ok,
                station: $station,
                scannedBy: $scannedBy,
                payloadHash: $hash,
                notes: __('Marked :status via QR scan.', ['status' => $attendanceStatus->value])
            );

            return [
                'attendance' => $attendance,
                'log' => $log,
            ];
        });

        $classLabel = $schoolClass !== null ? $schoolClass->title : __('session');

        return $this->responsePayload(
            ok: true,
            result: ScanResult::Ok,
            message: $attendanceStatus === AttendanceStatus::Late
                ? __('Marked Late for :class.', ['class' => $classLabel])
                : __('Attendance Marked Present for :class.', ['class' => $classLabel]),
            attendance: $saved['attendance'],
            attendanceStatus: $attendanceStatus,
            student: $student,
            session: $targetSession,
            scanLog: $saved['log'],
            paymentCleared: $paymentCleared,
            todaySessions: $todaySessions
        );
    }

    /**
     * Mark or update attendance manually with a mandatory reason and audit log (§7.4).
     */
    public function markManual(
        ClassSession $session,
        Student $student,
        AttendanceStatus $status,
        string $reason,
        User $actor
    ): AttendanceRecord {
        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            throw new InvalidArgumentException(__('A reason is required when marking or editing attendance manually (§7.4).'));
        }

        if ((int) $session->institution_id !== (int) $student->institution_id) {
            throw new InvalidArgumentException(__('Student and session must belong to the same institution.'));
        }

        $previousRecord = AttendanceRecord::where('session_id', $session->id)
            ->where('student_id', $student->id)
            ->first();

        $previousStatus = $previousRecord !== null ? $previousRecord->status->value : null;
        $previousMethod = $previousRecord !== null ? $previousRecord->method->value : null;

        $record = AttendanceRecord::updateOrCreate(
            [
                'session_id' => $session->id,
                'student_id' => $student->id,
            ],
            [
                'institution_id' => $session->institution_id,
                'status' => $status,
                'scanned_at' => now(),
                'scanned_by' => $actor->id,
                'method' => AttendanceMethod::Manual,
                'manual_reason' => $cleanReason,
            ]
        );

        if (function_exists('audit')) {
            audit(
                'attendance.manual',
                "Manual attendance marked for {$student->full_name} ({$student->student_code}) as {$status->value}: {$cleanReason}",
                $record,
                [
                    'student_id' => $student->id,
                    'student_code' => $student->student_code,
                    'session_id' => $session->id,
                    'previous_status' => $previousStatus,
                    'previous_method' => $previousMethod,
                    'status' => $status->value,
                    'reason' => $cleanReason,
                ],
                $actor
            );
        }

        return $record;
    }

    /**
     * Mark all remaining unmarked actively enrolled students in a session as Absent manually with audit reason (§7.4).
     */
    public function markRemainingAbsentManual(ClassSession $session, string $reason, User $actor): int
    {
        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            throw new InvalidArgumentException(__('A reason is required when marking bulk absence manually (§7.4).'));
        }

        $alreadyMarkedIds = AttendanceRecord::where('session_id', $session->id)
            ->pluck('student_id')
            ->all();

        $schoolClass = $session->schoolClass;
        if ($schoolClass === null) {
            return 0;
        }

        $unmarkedStudents = $schoolClass->students()
            ->wherePivot('status', EnrollmentStatus::Active->value)
            ->when(! empty($alreadyMarkedIds), fn ($q) => $q->whereNotIn('students.id', $alreadyMarkedIds))
            ->get();

        $count = 0;

        DB::transaction(function () use ($unmarkedStudents, $session, $cleanReason, $actor, &$count) {
            foreach ($unmarkedStudents as $student) {
                $this->markManual($session, $student, AttendanceStatus::Absent, $cleanReason, $actor);
                $count++;
            }
        });

        return $count;
    }

    /**
     * Determine whether a student has checked in (Present or Late) for a class session.
     */
    public function hasCheckedIn(ClassSession $session, Student $student): bool
    {
        return AttendanceRecord::where('session_id', $session->id)
            ->where('student_id', $student->id)
            ->whereIn('status', [AttendanceStatus::Present->value, AttendanceStatus::Late->value])
            ->exists();
    }

    /**
     * Determine whether a student has cleared the fee for a class in a given month.
     */
    public function hasClearedFeeForClassMonth(Student $student, SchoolClass $schoolClass, Carbon $sessionDate): bool
    {
        // 1. Free classes require no fee
        if ((float) $schoolClass->fee_amount <= 0) {
            return true;
        }

        // 2. Full Free Card skips fee gating (§5.4)
        $freeCard = $student->getActiveFreeCard($schoolClass->id);
        if ($freeCard !== null && $freeCard->isFull()) {
            return true;
        }

        // 3. Check approved payments table (Phase 9 integration)
        if (Schema::hasTable('payments')) {
            $monthStart = $sessionDate->copy()->startOfMonth()->toDateString();

            $hasApprovedPayment = DB::table('payments')
                ->where('institution_id', $student->institution_id)
                ->where('student_id', $student->id)
                ->where('class_id', $schoolClass->id)
                ->whereDate('month', $monthStart)
                ->where('status', 'approved')
                ->exists();

            if ($hasApprovedPayment) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<int>  $enrolledClassIds
     * @return Collection<int, ClassSession>
     */
    private function getEnrolledSessionsForDate(Student $student, int $institutionId, Carbon $localNow, array $enrolledClassIds): Collection
    {
        if (empty($enrolledClassIds)) {
            return new Collection;
        }

        return ClassSession::where('institution_id', $institutionId)
            ->whereIn('class_id', $enrolledClassIds)
            ->whereDate('date', $localNow->toDateString())
            ->where('status', '!=', 'cancelled')
            ->with('schoolClass')
            ->orderBy('starts_at')
            ->get();
    }

    /**
     * @param  array<int>  $enrolledClassIds
     * @return Collection<int, ClassSession>
     */
    private function getEnrolledSessionsAroundNow(int $institutionId, Carbon $localNow, array $enrolledClassIds): Collection
    {
        if (empty($enrolledClassIds)) {
            return new Collection;
        }

        $dates = [
            $localNow->copy()->subDay()->toDateString(),
            $localNow->toDateString(),
            $localNow->copy()->addDay()->toDateString(),
        ];

        return ClassSession::where('institution_id', $institutionId)
            ->whereIn('class_id', $enrolledClassIds)
            ->where(function ($query) use ($dates) {
                foreach ($dates as $date) {
                    $query->orWhereDate('date', $date);
                }
            })
            ->where('status', '!=', 'cancelled')
            ->with('schoolClass')
            ->orderBy('date')
            ->orderBy('starts_at')
            ->get();
    }

    private function isWithinScanWindow(
        ClassSession $session,
        Carbon $localNow,
        string $timezone,
        int $windowBeforeMin,
        int $windowAfterMin
    ): bool {
        $sessionStart = $this->sessionStartCarbon($session, $timezone);
        $opensAt = $sessionStart->copy()->subMinutes($windowBeforeMin);
        $closesAt = $sessionStart->copy()->addMinutes($windowAfterMin);

        return $localNow->betweenIncluded($opensAt, $closesAt);
    }

    private function sessionStartCarbon(ClassSession $session, string $timezone): Carbon
    {
        $dateString = $session->date->format('Y-m-d');

        return Carbon::parse($dateString.' '.$session->starts_at, $timezone);
    }

    private function resolveTimezone(int $institutionId): string
    {
        $institution = Institution::find($institutionId);
        if ($institution !== null && ! empty($institution->timezone)) {
            return (string) $institution->timezone;
        }

        return (string) config('portal.timezone', config('app.timezone', 'UTC'));
    }

    private function setting(int $institutionId, string $key, mixed $default): mixed
    {
        $record = Setting::where('institution_id', $institutionId)
            ->where('key', $key)
            ->first();

        if ($record !== null) {
            return $record->getTypedValue();
        }

        return $this->settings->get($key, $default);
    }

    private function createScanLog(
        int $institutionId,
        ?int $studentId,
        ?int $sessionId,
        ?int $tokenId,
        ScanResult $result,
        string $station,
        ?User $scannedBy,
        string $payloadHash,
        ?string $notes = null
    ): ScanLog {
        return ScanLog::create([
            'institution_id' => $institutionId,
            'student_id' => $studentId,
            'session_id' => $sessionId,
            'token_id' => $tokenId,
            'result' => $result,
            'station' => $station,
            'scanned_by' => $scannedBy?->id,
            'raw_payload_hash' => $payloadHash,
            'ip_address' => request()->ip(),
            'notes' => $notes,
        ]);
    }

    /**
     * @param  Collection<int, ClassSession>|null  $todaySessions
     * @param  Collection<int, ClassSession>|null  $eligibleSessions
     * @return array{
     *     ok: bool,
     *     result: ?ScanResult,
     *     requires_session_picker: bool,
     *     eligible_sessions: Collection<int, ClassSession>,
     *     attendance: ?AttendanceRecord,
     *     attendance_status: ?AttendanceStatus,
     *     student: ?Student,
     *     session: ?ClassSession,
     *     scan_log: ?ScanLog,
     *     payment_cleared: bool,
     *     today_sessions: Collection<int, ClassSession>,
     *     tone: 'green'|'amber'|'red',
     *     message: string
     * }
     */
    private function responsePayload(
        bool $ok,
        ?ScanResult $result,
        string $message,
        ?AttendanceRecord $attendance = null,
        ?AttendanceStatus $attendanceStatus = null,
        ?Student $student = null,
        ?ClassSession $session = null,
        ?ScanLog $scanLog = null,
        bool $paymentCleared = true,
        ?Collection $todaySessions = null,
        bool $requiresSessionPicker = false,
        ?Collection $eligibleSessions = null
    ): array {
        /** @var 'green'|'amber'|'red' $tone */
        $tone = $result !== null ? $result->tone() : ($ok ? 'green' : 'amber');

        return [
            'ok' => $ok,
            'result' => $result,
            'requires_session_picker' => $requiresSessionPicker,
            'eligible_sessions' => $eligibleSessions ?? new Collection,
            'attendance' => $attendance,
            'attendance_status' => $attendanceStatus,
            'student' => $student,
            'session' => $session,
            'scan_log' => $scanLog,
            'payment_cleared' => $paymentCleared,
            'today_sessions' => $todaySessions ?? new Collection,
            'tone' => $tone,
            'message' => $message,
        ];
    }
}
