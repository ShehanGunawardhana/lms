<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Models\Payment;
use InvalidArgumentException;

class DuplicatePaymentSlipException extends InvalidArgumentException
{
    public function __construct(
        string $message,
        public readonly string $duplicateType = 'hash',
        public readonly ?Payment $matchedPayment = null,
    ) {
        parent::__construct($message);
    }
}
