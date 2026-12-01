<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Student;
use App\Models\StudentToken;
use App\Models\User;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Illuminate\Support\Str;

class QrService
{
    /**
     * Generate an opaque, unguessable QR token for a student, store its SHA-256 hash,
     * enforce that only one active token exists per student, and return the plain payload (§7.3).
     *
     * @return array{token: StudentToken, payload: string}
     */
    public function generateToken(Student $student, ?User $issuer = null, ?string $prefix = null): array
    {
        $qrPrefix = $prefix ?: (string) config('portal.qr.prefix', 'LP1.');
        $randomSecret = Str::random(48);
        $plainPayload = $qrPrefix.$randomSecret;
        $tokenHash = hash('sha256', $plainPayload);

        // Versioning: next version sequence for this student
        $nextVersion = ((int) $student->tokens()->max('version')) + 1;

        // Ensure only one token is active per student (§7.3)
        $student->tokens()
            ->where('is_active', true)
            ->update([
                'is_active' => false,
                'revoked_at' => now(),
                'revoked_by' => $issuer?->id,
                'revocation_reason' => __('Superseded by new token version :v', ['v' => $nextVersion]),
            ]);

        // Pre-render SVG representation
        $svgMarkup = $this->renderSvg($plainPayload);

        // Create the newly activated token record with hashed storage
        $studentToken = StudentToken::create([
            'institution_id' => $student->institution_id,
            'student_id' => $student->id,
            'token_hash' => $tokenHash,
            'token_encrypted' => $plainPayload,
            'qr_svg' => $svgMarkup,
            'version' => $nextVersion,
            'prefix' => $qrPrefix,
            'is_active' => true,
            'issued_at' => now(),
            'issued_by' => $issuer?->id,
        ]);

        return [
            'token' => $studentToken,
            'payload' => $plainPayload,
        ];
    }

    /**
     * Get the currently active token for a student.
     */
    public function getActiveToken(Student $student): ?StudentToken
    {
        return $student->tokens()
            ->where('is_active', true)
            ->latest('version')
            ->first();
    }

    /**
     * Revoke a student's active token (e.g. lost card, security measure).
     */
    public function revokeActiveToken(Student $student, string $reason, ?User $revoker = null): bool
    {
        $activeToken = $this->getActiveToken($student);
        if (! $activeToken) {
            return false;
        }

        $activeToken->revoke($reason, $revoker?->id);

        audit(
            'student.token_revoked',
            "Revoked QR card token (v{$activeToken->version}) for student {$student->student_code} ({$student->full_name}). Reason: {$reason}",
            $student,
            [
                'token_id' => $activeToken->id,
                'version' => $activeToken->version,
                'reason' => $reason,
                'revoked_by' => $revoker?->id,
            ],
            $revoker
        );

        return true;
    }

    /**
     * Reissue a new active token for a student, revoking any old active card (§7.3, T-7.6).
     *
     * @return array{token: StudentToken, payload: string}
     */
    public function reissueToken(Student $student, string $reason, ?User $issuer = null): array
    {
        // 1. Revoke existing active token
        $this->revokeActiveToken($student, $reason, $issuer);

        // 2. Generate new active token
        $result = $this->generateToken($student, $issuer);

        audit(
            'student.token_reissued',
            "Reissued new QR card token (v{$result['token']->version}) for student {$student->student_code} ({$student->full_name}). Reason: {$reason}",
            $student,
            [
                'token_id' => $result['token']->id,
                'version' => $result['token']->version,
                'reason' => $reason,
                'issued_by' => $issuer?->id,
            ],
            $issuer
        );

        return $result;
    }

    /**
     * Render the QR code as a raw standalone SVG string.
     */
    public function renderSvg(string $payload, int $size = 300): string
    {
        $scale = max(1, (int) round($size / 29));
        $options = new QROptions([
            'outputType' => QRCode::OUTPUT_MARKUP_SVG,
            'imageBase64' => false,
            'scale' => $scale,
        ]);

        return (new QRCode($options))->render($payload);
    }

    /**
     * Render the QR code as an SVG Data URI (data:image/svg+xml;base64,...).
     */
    public function renderSvgDataUri(string $payload, int $size = 300): string
    {
        $scale = max(1, (int) round($size / 29));
        $options = new QROptions([
            'outputType' => QRCode::OUTPUT_MARKUP_SVG,
            'imageBase64' => true,
            'scale' => $scale,
        ]);

        return (new QRCode($options))->render($payload);
    }

    /**
     * Render the QR code as raw binary PNG data.
     */
    public function renderPng(string $payload, int $size = 300): string
    {
        $scale = max(1, (int) round($size / 29));
        $options = new QROptions([
            'outputType' => QRCode::OUTPUT_IMAGE_PNG,
            'imageBase64' => false,
            'scale' => $scale,
        ]);

        return (new QRCode($options))->render($payload);
    }

    /**
     * Render the QR code as a PNG Data URI (data:image/png;base64,...).
     */
    public function renderPngDataUri(string $payload, int $size = 300): string
    {
        $scale = max(1, (int) round($size / 29));
        $options = new QROptions([
            'outputType' => QRCode::OUTPUT_IMAGE_PNG,
            'imageBase64' => true,
            'scale' => $scale,
        ]);

        return (new QRCode($options))->render($payload);
    }

    /**
     * Resolve a student from a scanned raw QR payload (e.g. from USB scanner or camera).
     * Hashes the raw payload with SHA-256 and retrieves the student if the token is active.
     */
    public function resolveStudentFromPayload(string $rawPayload, int $institutionId): ?Student
    {
        $hash = hash('sha256', trim($rawPayload));

        $token = StudentToken::where('institution_id', $institutionId)
            ->where('token_hash', $hash)
            ->where('is_active', true)
            ->with('student')
            ->first();

        if (! $token || ! $token->student) {
            return null;
        }

        if ($token->student->isSuspended() || $token->student->hasLeft()) {
            return null;
        }

        $token->update(['last_scanned_at' => now()]);

        return $token->student;
    }

    /**
     * Validate a scanned raw QR payload and return status, token, and student record.
     *
     * @return array{status: 'active'|'revoked'|'unknown', student: ?Student, token: ?StudentToken, message: string}
     */
    public function validatePayload(string $rawPayload, int $institutionId): array
    {
        $hash = hash('sha256', trim($rawPayload));

        $token = StudentToken::where('institution_id', $institutionId)
            ->where('token_hash', $hash)
            ->with(['student', 'student.classes'])
            ->first();

        if (! $token) {
            return [
                'status' => 'unknown',
                'student' => null,
                'token' => null,
                'message' => __('Unrecognized QR code or invalid token.'),
            ];
        }

        if ($token->isRevoked()) {
            return [
                'status' => 'revoked',
                'student' => $token->student,
                'token' => $token,
                'message' => __('This card has been revoked: :reason', [
                    'reason' => $token->revocation_reason ?: __('Replaced or deactivated'),
                ]),
            ];
        }

        if ($token->student !== null && ($token->student->isSuspended() || $token->student->hasLeft())) {
            $statusReason = $token->student->status_reason ?: $token->student->resolvedStatus()->label();

            return [
                'status' => 'revoked',
                'student' => $token->student,
                'token' => $token,
                'message' => __('Student access is currently blocked (:status): :reason', [
                    'status' => $token->student->resolvedStatus()->label(),
                    'reason' => $statusReason,
                ]),
            ];
        }

        $token->update(['last_scanned_at' => now()]);

        return [
            'status' => 'active',
            'student' => $token->student,
            'token' => $token,
            'message' => __('Valid active student card.'),
        ];
    }
}
