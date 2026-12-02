<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\PaymentStatus;
use App\Models\FileAsset;
use App\Models\Institution;
use App\Models\Payment;
use App\Models\Receipt;
use App\Support\Scopes\InstitutionScope;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdfInstance;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

class ReceiptService
{
    public function __construct(
        private FileService $fileService,
        private InstitutionContext $institutionContext,
    ) {}

    /**
     * Generate a collision-free, institution-unique receipt number (e.g. RCP-ASI-2026-00001).
     */
    public function generateNumber(int $institutionId): string
    {
        $institution = Institution::find($institutionId);
        $prefixCode = 'INS';

        if ($institution !== null && ! empty($institution->slug)) {
            $cleaned = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', substr((string) $institution->slug, 0, 3)));
            if ($cleaned !== '') {
                $prefixCode = $cleaned;
            }
        }

        $year = date('Y');
        $seq = Receipt::withoutGlobalScope(InstitutionScope::class)
            ->withTrashed()
            ->where('institution_id', $institutionId)
            ->count() + 1;

        do {
            $candidate = 'RCP-'.$prefixCode.'-'.$year.'-'.str_pad((string) $seq, 5, '0', STR_PAD_LEFT);
            $exists = Receipt::withoutGlobalScope(InstitutionScope::class)
                ->withTrashed()
                ->where('institution_id', $institutionId)
                ->where('number', $candidate)
                ->exists();

            if ($exists) {
                $seq++;
            }
        } while ($exists);

        return $candidate;
    }

    /**
     * Idempotently issue a receipt and store its generated PDF FileAsset for an approved payment (§7.5).
     *
     * @throws InvalidArgumentException
     */
    public function generateForPayment(Payment $payment): Receipt
    {
        if ($payment->status !== PaymentStatus::Paid) {
            throw new InvalidArgumentException(__('Official receipts can only be issued for approved payments.'));
        }

        $existing = Receipt::withoutGlobalScope(InstitutionScope::class)
            ->with('pdfFile')
            ->where('institution_id', $payment->institution_id)
            ->where('payment_id', $payment->id)
            ->first();

        if ($existing !== null && $existing->pdfFile !== null) {
            return $existing;
        }

        $payment->loadMissing(['institution', 'student', 'schoolClass', 'reviewedBy']);
        $institutionId = (int) $payment->institution_id;

        $receiptNumber = $existing !== null ? $existing->number : $this->generateNumber($institutionId);
        $issuedAt = $existing !== null ? $existing->issued_at : now();

        $pdfBinary = $this->renderPdfBinary($payment, $receiptNumber, $issuedAt->format('Y-m-d H:i'));
        $fileAsset = $this->storePdfAsset($payment, $receiptNumber, $pdfBinary);

        return DB::transaction(function () use ($existing, $institutionId, $payment, $receiptNumber, $issuedAt, $fileAsset): Receipt {
            if ($existing !== null) {
                $existing->forceFill(['pdf_file_id' => $fileAsset->id])->save();
                $existing->setRelation('pdfFile', $fileAsset);
                $existing->setRelation('payment', $payment);

                return $existing;
            }

            $receipt = Receipt::create([
                'institution_id' => $institutionId,
                'payment_id' => $payment->id,
                'number' => $receiptNumber,
                'issued_at' => $issuedAt,
                'pdf_file_id' => $fileAsset->id,
            ]);

            audit(
                'receipt.issued',
                "Issued official receipt {$receipt->number} for Payment #{$payment->id}",
                $receipt,
                [
                    'payment_id' => $payment->id,
                    'student_id' => $payment->student_id,
                    'class_id' => $payment->class_id,
                    'receipt_number' => $receipt->number,
                    'amount' => (float) $payment->amount,
                    'pdf_file_id' => $fileAsset->id,
                ],
                $payment->reviewedBy,
            );

            $receipt->setRelation('pdfFile', $fileAsset);
            $receipt->setRelation('payment', $payment);

            return $receipt;
        });
    }

    /**
     * Render raw receipt PDF binary via DomPDF.
     */
    public function renderPdfBinary(Payment $payment, string $receiptNumber, string $issuedAtFormatted): string
    {
        $payment->loadMissing(['institution', 'student', 'schoolClass', 'reviewedBy']);

        $institution = $payment->institution;
        $student = $payment->student;
        $schoolClass = $payment->schoolClass;
        $reviewer = $payment->reviewedBy;

        $html = view('pdf.payment-receipt', [
            'institutionName' => $institution !== null ? $institution->name : (string) __('Learning Management System'),
            'institutionAddress' => $institution !== null ? ($institution->address ?? '') : '',
            'receiptNumber' => $receiptNumber,
            'issuedAt' => $issuedAtFormatted,
            'studentName' => $student !== null ? $student->full_name : (string) __('Student'),
            'studentCode' => $student !== null ? $student->student_code : (string) __('N/A'),
            'classTitle' => $schoolClass !== null ? $schoolClass->title : (string) __('Class'),
            'billingMonth' => $payment->month->format('F Y'),
            'referenceNo' => $payment->reference_no ?? '—',
            'verifiedBy' => $reviewer !== null ? $reviewer->name : (string) __('Finance Office'),
            'baseAmount' => (float) $payment->base_amount,
            'discountAmount' => (float) $payment->discount_amount,
            'paidAmount' => (float) $payment->amount,
            'notes' => $payment->notes ?? '',
            'paymentId' => $payment->id,
            'submittedAt' => $payment->submitted_at !== null ? $payment->submitted_at->format('Y-m-d H:i') : $issuedAtFormatted,
        ])->render();

        /** @var DomPdfInstance $pdf */
        $pdf = Pdf::loadHTML($html);
        $pdf->setPaper('a4', 'portrait');

        return $pdf->output();
    }

    /**
     * Serve the persisted receipt PDF for download or inline browser viewing (re-generating cleanly if file missing).
     */
    public function downloadResponse(Receipt $receipt, bool $inline = false): Response
    {
        $receipt->loadMissing(['pdfFile', 'payment.institution', 'payment.student', 'payment.schoolClass', 'payment.reviewedBy']);
        $pdfBinary = null;

        if ($receipt->pdfFile !== null && Storage::disk($receipt->pdfFile->disk)->exists($receipt->pdfFile->path)) {
            $pdfBinary = Storage::disk($receipt->pdfFile->disk)->get($receipt->pdfFile->path);
        }

        if (! is_string($pdfBinary) || $pdfBinary === '') {
            $payment = $receipt->payment;
            if ($payment === null) {
                abort(404, __('Payment record for this receipt is no longer available.'));
            }
            $pdfBinary = $this->renderPdfBinary($payment, $receipt->number, $receipt->issued_at->format('Y-m-d H:i'));
        }

        $filename = "Receipt-{$receipt->number}.pdf";
        $disposition = $inline ? 'inline' : 'attachment';

        return response($pdfBinary, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "{$disposition}; filename=\"{$filename}\"",
        ]);
    }

    private function storePdfAsset(Payment $payment, string $receiptNumber, string $pdfBinary): FileAsset
    {
        $tempPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.$receiptNumber.'-'.Str::uuid().'.pdf';
        file_put_contents($tempPath, $pdfBinary);

        $previousInstitution = $this->institutionContext->get();
        if ($previousInstitution === null || (int) $previousInstitution->id !== (int) $payment->institution_id) {
            if ($payment->institution !== null) {
                $this->institutionContext->set($payment->institution);
            }
        }

        try {
            return $this->fileService->store(
                file: $tempPath,
                purpose: 'receipt',
                allowedTypes: ['pdf'],
                uploader: $payment->reviewedBy,
            );
        } finally {
            if (file_exists($tempPath)) {
                @unlink($tempPath);
            }

            if ($previousInstitution !== null) {
                $this->institutionContext->set($previousInstitution);
            }
        }
    }
}
