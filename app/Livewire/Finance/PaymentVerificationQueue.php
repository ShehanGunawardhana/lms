<?php

declare(strict_types=1);

namespace App\Livewire\Finance;

use App\Enums\PaymentStatus;
use App\Enums\RoleName;
use App\Models\Payment;
use App\Models\SchoolClass;
use App\Models\User;
use App\Services\FeeCalculationService;
use App\Services\PaymentVerificationService;
use App\Services\RoleDashboardAnalyticsService;
use App\Support\Scopes\InstitutionScope;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
class PaymentVerificationQueue extends Component
{
    use AuthorizesRequests;
    use WithPagination;

    public string $statusTab = 'pending';

    public ?int $classId = null;

    public string $monthFilter = '';

    public string $search = '';

    // Review / Reject Modal State
    public bool $showReviewModal = false;

    public ?int $reviewingPaymentId = null;

    public string $reviewNote = '';

    public string $rejectReason = '';

    public function mount(): void
    {
        /** @var User|null $user */
        $user = auth()->user();
        if ($user === null || ! $user->hasAnyRole([
            RoleName::SuperAdmin->value,
            RoleName::Admin->value,
            RoleName::Cashier->value,
        ])) {
            abort(403, __('Access to the payment verification queue is restricted to cashiers and administrators.'));
        }
    }

    public function setStatusTab(string $tab): void
    {
        if (in_array($tab, [PaymentStatus::Pending->value, PaymentStatus::Paid->value, PaymentStatus::Rejected->value, 'all'], true)) {
            $this->statusTab = $tab;
            $this->resetPage();
        }
    }

    public function updatedClassId(): void
    {
        if ((int) $this->classId === 0) {
            $this->classId = null;
        }
        $this->resetPage();
    }

    public function updatedMonthFilter(): void
    {
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function resetFilters(): void
    {
        $this->classId = null;
        $this->monthFilter = '';
        $this->search = '';
        $this->resetPage();
    }

    public function openReviewModal(int $paymentId): void
    {
        $payment = $this->findScopedPayment($paymentId);
        $this->authorize('view', $payment);

        $this->reviewingPaymentId = $payment->id;
        $this->reviewNote = '';
        $this->rejectReason = '';
        $this->resetValidation();
        $this->showReviewModal = true;
    }

    public function closeReviewModal(): void
    {
        $this->showReviewModal = false;
        $this->reviewingPaymentId = null;
        $this->reviewNote = '';
        $this->rejectReason = '';
        $this->resetValidation();
    }

    public function approvePayment(PaymentVerificationService $verificationService, ?int $paymentId = null): void
    {
        /** @var User|null $user */
        $user = auth()->user();
        if ($user === null) {
            abort(401);
        }

        $targetId = $paymentId ?? $this->reviewingPaymentId;
        if ($targetId === null) {
            return;
        }

        $payment = $this->findScopedPayment($targetId);
        $this->authorize('review', $payment);

        $this->validate([
            'reviewNote' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $approved = $verificationService->approve(
                payment: $payment,
                reviewer: $user,
                reviewNote: $paymentId === null && $this->reviewNote !== '' ? $this->reviewNote : null,
            );

            $this->closeReviewModal();

            $student = $approved->student;

            session()->flash('success', __('Payment #:id for :student (:month) has been approved and the student/parent has been notified.', [
                'id' => $approved->id,
                'student' => $student !== null ? $student->full_name : __('Student'),
                'month' => $approved->month->format('F Y'),
            ]));
        } catch (InvalidArgumentException $e) {
            $this->addError('reviewModal', $e->getMessage());
        }
    }

    public function rejectPayment(PaymentVerificationService $verificationService): void
    {
        /** @var User|null $user */
        $user = auth()->user();
        if ($user === null) {
            abort(401);
        }

        if ($this->reviewingPaymentId === null) {
            return;
        }

        $payment = $this->findScopedPayment($this->reviewingPaymentId);
        $this->authorize('review', $payment);

        $this->validate([
            'rejectReason' => ['required', 'string', 'min:3', 'max:500'],
        ], [
            'rejectReason.required' => __('A rejection reason is mandatory so the student knows why the slip was refused.'),
            'rejectReason.min' => __('Please provide at least 3 characters explaining the rejection.'),
        ]);

        try {
            $rejected = $verificationService->reject(
                payment: $payment,
                reviewer: $user,
                reason: $this->rejectReason,
            );

            $this->closeReviewModal();

            $student = $rejected->student;

            session()->flash('info', __('Payment #:id for :student was rejected and the payer has been notified.', [
                'id' => $rejected->id,
                'student' => $student !== null ? $student->full_name : __('Student'),
            ]));
        } catch (InvalidArgumentException $e) {
            $this->addError('rejectReason', $e->getMessage());
        }
    }

    public function render(
        PaymentVerificationService $verificationService,
        FeeCalculationService $feeService,
        RoleDashboardAnalyticsService $analyticsService,
    ): View {
        $institutionId = $this->resolveInstitutionId();

        $normalizedMonth = null;
        if ($this->monthFilter !== '') {
            try {
                $normalizedMonth = $feeService->normalizeMonth(
                    $this->monthFilter,
                    $feeService->resolveInstitutionTimezone($institutionId)
                )->toDateString();
            } catch (InvalidArgumentException) {
                $normalizedMonth = null;
            }
        }

        $metrics = $verificationService->getQueueMetrics($institutionId, $normalizedMonth);

        $payments = $verificationService->buildVerificationQueueQuery(
            institutionId: $institutionId,
            status: $this->statusTab,
            classId: $this->classId,
            monthKey: $normalizedMonth,
            search: $this->search !== '' ? $this->search : null,
        )->paginate(15);

        $classes = SchoolClass::where('institution_id', $institutionId)
            ->orderBy('title')
            ->get();

        $reviewingPayment = $this->reviewingPaymentId !== null
            ? Payment::withoutGlobalScope(InstitutionScope::class)
                ->with(['student.guardians.user', 'schoolClass', 'slipFile', 'receipt.pdfFile', 'submittedBy', 'reviewedBy'])
                ->where('institution_id', $institutionId)
                ->find($this->reviewingPaymentId)
            : null;

        return view('livewire.finance.payment-verification-queue', [
            'metrics' => $metrics,
            'payments' => $payments,
            'classes' => $classes,
            'reviewingPayment' => $reviewingPayment,
            'charts' => $analyticsService->getCashierAnalytics($institutionId, $normalizedMonth),
        ]);
    }

    private function findScopedPayment(int $paymentId): Payment
    {
        $institutionId = $this->resolveInstitutionId();

        return Payment::withoutGlobalScope(InstitutionScope::class)
            ->with(['student.guardians.user', 'student.user', 'schoolClass', 'slipFile', 'submittedBy'])
            ->where('institution_id', $institutionId)
            ->findOrFail($paymentId);
    }

    private function resolveInstitutionId(): int
    {
        /** @var User|null $user */
        $user = auth()->user();

        if ($user !== null && $user->institution_id !== null) {
            return (int) $user->institution_id;
        }

        return (int) (current_institution_id() ?? 1);
    }
}
