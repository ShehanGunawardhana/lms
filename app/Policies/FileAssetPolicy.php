<?php

namespace App\Policies;

use App\Enums\RoleName;
use App\Models\FileAsset;
use App\Models\Payment;
use App\Models\Receipt;
use App\Models\User;

class FileAssetPolicy extends BasePolicy
{
    /**
     * Determine whether the user can view/download the file asset.
     */
    public function view(User $user, FileAsset $fileAsset): bool
    {
        if (! $this->belongsToSameInstitution($user, $fileAsset)) {
            return false;
        }

        // 1. The original uploader can always download their file
        if ($fileAsset->uploaded_by && (int) $user->id === (int) $fileAsset->uploaded_by) {
            return true;
        }

        // 2. Administrators, Cashiers, and Teachers of the institution
        if ($user->hasAnyRole([
            RoleName::SuperAdmin->value,
            RoleName::Admin->value,
            RoleName::Teacher->value,
            RoleName::Cashier->value,
        ])) {
            return true;
        }

        // 3. Learning materials, question/quiz media & profile photos in the same institution
        if ($fileAsset->purpose === 'profile_photo'
            || $fileAsset->purpose === 'material'
            || $fileAsset->purpose === 'activity_submission'
            || $fileAsset->purpose === 'question_asset'
            || $fileAsset->purpose === 'quiz_asset') {
            return true;
        }

        // 4. Payment slips may only be viewed by uploader, finance staff, or the student/guardian linked to the payment
        if ($fileAsset->purpose === 'payment_slip') {
            $payment = Payment::query()
                ->with('student')
                ->where('institution_id', $fileAsset->institution_id)
                ->where('slip_file_id', $fileAsset->id)
                ->first();

            if ($payment !== null && $payment->student !== null) {
                return (int) $payment->student->user_id === (int) $user->id
                    || $payment->student->isGuardian($user);
            }
        }

        // 5. Official fee receipts may only be viewed by uploader, finance staff, or the student/guardian linked to the payment
        if ($fileAsset->purpose === 'receipt') {
            $receipt = Receipt::query()
                ->with('payment.student')
                ->where('institution_id', $fileAsset->institution_id)
                ->where('pdf_file_id', $fileAsset->id)
                ->first();

            $student = $receipt?->payment?->student;
            if ($student !== null) {
                return (int) $student->user_id === (int) $user->id
                    || $student->isGuardian($user);
            }
        }

        return false;
    }

    /**
     * Determine whether the user can delete the file asset.
     */
    public function delete(User $user, FileAsset $fileAsset): bool
    {
        if (! $this->belongsToSameInstitution($user, $fileAsset)) {
            return false;
        }

        if ($fileAsset->uploaded_by && (int) $user->id === (int) $fileAsset->uploaded_by) {
            return true;
        }

        return $user->hasRole(RoleName::Admin->value);
    }
}
