<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Models\Receipt;
use App\Services\ReceiptService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class ReceiptController extends Controller
{
    public function __construct(
        private ReceiptService $receiptService,
    ) {}

    /**
     * Download or stream an official fee payment receipt PDF (§7.5, T-9.4).
     */
    public function download(Request $request, Receipt $receipt): Response
    {
        Gate::authorize('download', $receipt);

        $inline = $request->boolean('stream') || $request->query('mode') === 'stream';

        return $this->receiptService->downloadResponse($receipt, $inline);
    }

    /**
     * Resolve or issue the receipt for an approved payment and download/stream it (§7.5, T-9.4).
     */
    public function forPayment(Request $request, Payment $payment): Response
    {
        Gate::authorize('view', $payment);

        if ($payment->status !== PaymentStatus::Paid) {
            abort(404, __('Receipts are only issued for verified and approved payments.'));
        }

        $receipt = $this->receiptService->generateForPayment($payment);
        Gate::authorize('download', $receipt);

        $inline = $request->boolean('stream') || $request->query('mode') === 'stream';

        return $this->receiptService->downloadResponse($receipt, $inline);
    }
}
