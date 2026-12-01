<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\EnrollmentStatus;
use App\Enums\FreeCardStatus;
use App\Enums\FreeCardType;
use App\Enums\RoleName;
use App\Enums\StudentStatus;
use App\Models\Enrollment;
use App\Models\FreeCard;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use App\Notifications\FreeCardReviewReminderNotification;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use InvalidArgumentException;

class FreeCardService
{
    /**
     * Grant a new free card to a student (§5.4).
     *
     * @param  array{
     *     type?: string|FreeCardType,
     *     reason: string,
     *     class_id?: int|null,
     *     starts_on?: string|Carbon|null,
     *     review_on?: string|Carbon|null,
     *     expires_on?: string|Carbon|null,
     *     notes?: string|null
     * }  $data
     */
    public function grant(Student $student, array $data, User $grantedBy): FreeCard
    {
        $type = isset($data['type'])
            ? ($data['type'] instanceof FreeCardType ? $data['type'] : FreeCardType::from($data['type']))
            : FreeCardType::Full;

        $reason = trim($data['reason']);
        if ($reason === '') {
            throw new InvalidArgumentException(__('A reason is mandatory when granting a fee concession card.'));
        }

        $classId = isset($data['class_id']) && $data['class_id'] ? (int) $data['class_id'] : null;

        if ($classId !== null) {
            $class = SchoolClass::where('institution_id', $student->institution_id)->findOrFail($classId);
        }

        $startsOn = isset($data['starts_on']) && $data['starts_on']
            ? Carbon::parse($data['starts_on'])->startOfDay()
            : now()->startOfDay();

        $reviewOn = isset($data['review_on']) && $data['review_on']
            ? Carbon::parse($data['review_on'])->startOfDay()
            : null;

        $expiresOn = isset($data['expires_on']) && $data['expires_on']
            ? Carbon::parse($data['expires_on'])->startOfDay()
            : null;

        if ($reviewOn !== null && $reviewOn->lt($startsOn)) {
            throw new InvalidArgumentException(__('Review date cannot be earlier than the start date.'));
        }

        if ($expiresOn !== null && $expiresOn->lt($startsOn)) {
            throw new InvalidArgumentException(__('Expiry date cannot be earlier than the start date.'));
        }

        /** @var FreeCard $freeCard */
        $freeCard = DB::transaction(function () use ($student, $classId, $type, $reason, $grantedBy, $startsOn, $reviewOn, $expiresOn, $data) {
            // 1. If assigned to a specific class, ensure student is enrolled with source free_card (§5.4)
            if ($classId !== null) {
                Enrollment::firstOrCreate([
                    'institution_id' => $student->institution_id,
                    'student_id' => $student->id,
                    'class_id' => $classId,
                ], [
                    'status' => EnrollmentStatus::Active->value,
                    'source' => 'free_card',
                    'enrolled_at' => now(),
                ]);
            }

            // 2. Create the Free Card record
            $card = FreeCard::create([
                'institution_id' => $student->institution_id,
                'student_id' => $student->id,
                'class_id' => $classId,
                'type' => $type,
                'reason' => $reason,
                'granted_by' => $grantedBy->id,
                'starts_on' => $startsOn->toDateString(),
                'review_on' => $reviewOn?->toDateString(),
                'expires_on' => $expiresOn?->toDateString(),
                'status' => FreeCardStatus::Active,
                'notes' => isset($data['notes']) && $data['notes'] ? trim((string) $data['notes']) : null,
            ]);

            // 3. Transition student from registered to active if applicable (§5.3 state machine: Registered -> Active)
            if ($student->status === StudentStatus::Registered) {
                app(StudentStatusService::class)->activate(
                    $student,
                    __('Institutional free card granted: :reason', ['reason' => $reason]),
                    $grantedBy
                );
            }

            return $card;
        });

        if (function_exists('activity')) {
            activity()
                ->performedOn($freeCard)
                ->causedBy($grantedBy)
                ->withProperties([
                    'student_id' => $student->id,
                    'student_code' => $student->student_code,
                    'type' => $freeCard->type->value,
                    'class_id' => $freeCard->class_id,
                    'reason' => $freeCard->reason,
                    'review_on' => $freeCard->review_on?->toDateString(),
                    'expires_on' => $freeCard->expires_on?->toDateString(),
                ])
                ->log('student.free_card_granted');
        }

        return $freeCard;
    }

    /**
     * Update an existing free card record.
     *
     * @param  array{
     *     type?: string|FreeCardType,
     *     reason?: string,
     *     class_id?: int|null,
     *     starts_on?: string|Carbon|null,
     *     review_on?: string|Carbon|null,
     *     expires_on?: string|Carbon|null,
     *     notes?: string|null
     * }  $data
     */
    public function update(FreeCard $freeCard, array $data, User $updater): FreeCard
    {
        $updateFields = [];

        if (isset($data['type'])) {
            $updateFields['type'] = $data['type'] instanceof FreeCardType
                ? $data['type']
                : FreeCardType::from($data['type']);
        }

        if (isset($data['reason'])) {
            $reason = trim($data['reason']);
            if ($reason !== '') {
                $updateFields['reason'] = $reason;
            }
        }

        if (array_key_exists('class_id', $data)) {
            $updateFields['class_id'] = $data['class_id'] ? (int) $data['class_id'] : null;
        }

        if (isset($data['starts_on'])) {
            $updateFields['starts_on'] = Carbon::parse($data['starts_on'])->startOfDay()->toDateString();
        }

        if (array_key_exists('review_on', $data)) {
            $updateFields['review_on'] = $data['review_on']
                ? Carbon::parse($data['review_on'])->startOfDay()->toDateString()
                : null;
        }

        if (array_key_exists('expires_on', $data)) {
            $updateFields['expires_on'] = $data['expires_on']
                ? Carbon::parse($data['expires_on'])->startOfDay()->toDateString()
                : null;
        }

        if (array_key_exists('notes', $data)) {
            $updateFields['notes'] = $data['notes'] ? trim((string) $data['notes']) : null;
        }

        $freeCard->update($updateFields);

        if (function_exists('activity')) {
            activity()
                ->performedOn($freeCard)
                ->causedBy($updater)
                ->withProperties($updateFields)
                ->log('student.free_card_updated');
        }

        return $freeCard->fresh() ?? $freeCard;
    }

    /**
     * Revoke a free card with mandatory reason (§5.4).
     */
    public function revoke(FreeCard $freeCard, string $reason, User $revokedBy): FreeCard
    {
        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            throw new InvalidArgumentException(__('A revocation reason is required.'));
        }

        $freeCard->update([
            'status' => FreeCardStatus::Revoked,
            'revoked_at' => now(),
            'revoked_by' => $revokedBy->id,
            'revocation_reason' => $cleanReason,
        ]);

        if (function_exists('activity')) {
            activity()
                ->performedOn($freeCard)
                ->causedBy($revokedBy)
                ->withProperties([
                    'student_id' => $freeCard->student_id,
                    'reason' => $cleanReason,
                    'revoked_at' => now()->toIso8601String(),
                ])
                ->log('student.free_card_revoked');
        }

        return $freeCard;
    }

    /**
     * Review and renew a free card with updated review and expiry dates (§5.4).
     */
    public function renew(
        FreeCard $freeCard,
        Carbon $newReviewDate,
        ?Carbon $newExpiryDate = null,
        ?User $reviewer = null,
        ?string $notes = null
    ): FreeCard {
        $data = [
            'review_on' => $newReviewDate->startOfDay()->toDateString(),
            'status' => FreeCardStatus::Active,
        ];

        if ($newExpiryDate !== null) {
            $data['expires_on'] = $newExpiryDate->startOfDay()->toDateString();
        }

        if ($notes !== null && trim($notes) !== '') {
            $existingNotes = $freeCard->notes ? $freeCard->notes."\n" : '';
            $data['notes'] = $existingNotes.now()->format('Y-m-d').': '.trim($notes);
        }

        $freeCard->update($data);

        if (function_exists('activity')) {
            activity()
                ->performedOn($freeCard)
                ->causedBy($reviewer)
                ->withProperties([
                    'new_review_on' => $newReviewDate->toDateString(),
                    'new_expires_on' => $newExpiryDate?->toDateString(),
                ])
                ->log('student.free_card_renewed');
        }

        return $freeCard;
    }

    /**
     * Check active free cards whose expiry date has passed and update status to expired.
     */
    public function checkExpirations(): int
    {
        $today = now()->startOfDay()->toDateString();

        return FreeCard::where('status', FreeCardStatus::Active->value)
            ->whereNotNull('expires_on')
            ->whereDate('expires_on', '<', $today)
            ->update([
                'status' => FreeCardStatus::Expired->value,
            ]);
    }

    /**
     * Find free cards due for review within the specified days and dispatch reminder notifications (§5.4).
     */
    public function sendReviewReminders(int $daysAhead = 7): int
    {
        $today = now()->startOfDay();
        $cutoffDate = now()->addDays($daysAhead)->endOfDay()->toDateString();

        /** @var Collection<int, FreeCard> $dueCards */
        $dueCards = FreeCard::with(['student', 'schoolClass', 'institution'])
            ->whereIn('status', [FreeCardStatus::Active->value, FreeCardStatus::UnderReview->value])
            ->whereNotNull('review_on')
            ->whereDate('review_on', '<=', $cutoffDate)
            ->where(function ($query) {
                $query->whereNull('last_reminder_sent_at')
                    ->orWhereDate('last_reminder_sent_at', '<=', now()->subDays(7)->toDateString());
            })
            ->get();

        if ($dueCards->isEmpty()) {
            return 0;
        }

        $remindedCount = 0;

        foreach ($dueCards as $card) {
            // Calculate days remaining (negative if overdue)
            $reviewDate = $card->review_on ? $card->review_on->startOfDay() : $today;
            $daysRemaining = (int) $today->diffInDays($reviewDate, false);

            // Find institution administrators with permission
            /** @var Collection<int, User> $admins */
            $admins = User::where('institution_id', $card->institution_id)
                ->where('status', 'active')
                ->whereHas('roles', function ($q) {
                    $q->whereIn('name', [RoleName::SuperAdmin->value, RoleName::Admin->value]);
                })
                ->get();

            if ($admins->isNotEmpty()) {
                Notification::send($admins, new FreeCardReviewReminderNotification($card, $daysRemaining));
                $card->update(['last_reminder_sent_at' => now()]);
                $remindedCount++;
            }
        }

        return $remindedCount;
    }
}
