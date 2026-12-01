<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\AttendanceRecord;
use App\Models\ClassSession;
use App\Models\User;
use App\Services\AttendanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AttendanceScanController extends Controller
{
    /**
     * Handle QR attendance scan submission with strict RBAC and rate limiting (§7.4, §14).
     */
    public function scan(Request $request, AttendanceService $attendanceService): JsonResponse
    {
        Gate::authorize('scan', AttendanceRecord::class);

        $validated = $request->validate([
            'payload' => ['required', 'string', 'max:255'],
            'session_id' => ['nullable', 'integer'],
            'station' => ['nullable', 'string', 'max:50'],
        ]);

        /** @var User $operator */
        $operator = $request->user();
        $institutionId = current_institution_id() ?? ($operator->institution_id ?? 1);

        $response = $attendanceService->processScan(
            rawPayload: (string) $validated['payload'],
            institutionId: (int) $institutionId,
            scannedBy: $operator,
            sessionId: isset($validated['session_id']) ? (int) $validated['session_id'] : null,
            station: (string) ($validated['station'] ?? 'api-station')
        );

        $student = $response['student'];
        $session = $response['session'];
        $attendance = $response['attendance'];
        $scanLog = $response['scan_log'];
        $result = $response['result'];

        $statusCode = ($response['ok'] || $response['requires_session_picker']) ? 200 : 422;

        return response()->json([
            'ok' => $response['ok'],
            'result' => $result?->value,
            'result_label' => $result?->label(),
            'tone' => $response['tone'],
            'message' => $response['message'],
            'requires_session_picker' => $response['requires_session_picker'],
            'eligible_sessions' => $response['eligible_sessions']->map(function (ClassSession $sess) {
                $schoolClass = $sess->schoolClass;

                return [
                    'id' => $sess->id,
                    'class_title' => $schoolClass !== null ? $schoolClass->title : ($sess->title ?? __('Session')),
                    'starts_at' => substr((string) $sess->starts_at, 0, 5),
                    'ends_at' => substr((string) $sess->ends_at, 0, 5),
                    'room' => $sess->room ?: ($schoolClass !== null ? $schoolClass->room : null),
                ];
            })->values()->all(),
            'student' => $student !== null ? [
                'id' => $student->id,
                'student_code' => $student->student_code,
                'full_name' => $student->full_name,
                'status' => $student->resolvedStatus()->value,
                'photo_url' => $student->photo_file_id && $student->photo
                    ? $student->photo->getInlineUrl()
                    : null,
            ] : null,
            'session' => $session !== null ? [
                'id' => $session->id,
                'class_title' => $session->schoolClass !== null ? $session->schoolClass->title : $session->title,
                'starts_at' => substr((string) $session->starts_at, 0, 5),
            ] : null,
            'attendance' => $attendance !== null ? [
                'id' => $attendance->id,
                'status' => $attendance->status->value,
                'scanned_at' => $attendance->scanned_at?->toIso8601String(),
            ] : null,
            'scan_log_id' => $scanLog?->id,
            'payment_cleared' => $response['payment_cleared'],
        ], $statusCode);
    }
}
