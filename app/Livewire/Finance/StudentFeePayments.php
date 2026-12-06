<?php

declare(strict_types=1);

namespace App\Livewire\Finance;

use App\Enums\EnrollmentStatus;
use App\Enums\RoleName;
use App\Exceptions\DuplicatePaymentSlipException;
use App\Exceptions\FileUploadException;
use App\Models\Payment;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use App\Services\FeeCalculationService;
use App\Services\PaymentSlipService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

#[Layout('layouts.app')]
class StudentFeePayments extends Component
{
    use AuthorizesRequests;
    use WithFileUploads;

    public ?int $selectedStudentId = null;

    public ?int $selectedClassId = null;

    public string $selectedMonth = '';

    public mixed $slipFile = null;

    public string $referenceNo = '';

    public string $notes = '';

    public ?string $duplicateWarning = null;

    public function mount(?int $student = null): void
    {
        /** @var User|null $user */
        $user = auth()->user();
        if ($user === null) {
            abort(401);
        }

        if (! $user->hasAnyRole([
            RoleName::Student->value,
            RoleName::Parent->value,
            RoleName::SuperAdmin->value,
            RoleName::Admin->value,
            RoleName::Cashier->value,
        ])) {
            abort(403, __('Access to fee slip submission is restricted to students, parents, and finance staff.'));
        }

        $requestedStudentId = $student ?? (request()->filled('student_id') ? (int) request()->query('student_id') : null);
        $students = $this->resolveAccessibleStudents($user);

        if ($students->isNotEmpty()) {
            $matched = $requestedStudentId !== null ? $students->firstWhere('id', $requestedStudentId) : null;
            if ($requestedStudentId !== null && $matched === null) {
                abort(403, __('You are not authorized to access fee payments for this student.'));
            }
            $fallbackStudent = $students->first();
            $this->selectedStudentId = $matched !== null ? $matched->id : $fallbackStudent->id;
        } elseif ($requestedStudentId !== null) {
            abort(403, __('You are not authorized to access fee payments for this student.'));
        }

        $requestedClassId = request()->filled('class_id') ? (int) request()->query('class_id') : null;
        $this->syncDefaultClassAndMonth($requestedClassId);

        if (request()->filled('month')) {
            try {
                $normalized = app(FeeCalculationService::class)->normalizeMonth(
                    (string) request()->query('month'),
                    current_timezone()
                );
                $this->selectedMonth = $normalized->toDateString();
            } catch (InvalidArgumentException) {
                // Keep default current month
            }
        }
    }

    public function updatedSelectedStudentId(): void
    {
        /** @var User|null $user */
        $user = auth()->user();
        if ($user !== null && $this->selectedStudentId !== null) {
            $accessible = $this->resolveAccessibleStudents($user);
            if (! $accessible->contains('id', $this->selectedStudentId)) {
                abort(403, __('You are not authorized to access fee payments for this student.'));
            }
        }

        $this->duplicateWarning = null;
        $this->resetValidation();
        $this->syncDefaultClassAndMonth();
    }

    public function updatedSelectedClassId(): void
    {
        $this->duplicateWarning = null;
        $this->resetValidation();
        $this->syncDefaultMonthForClass();
    }

    public function updatedSelectedMonth(): void
    {
        $this->duplicateWarning = null;
        $this->resetValidation();
    }

    public function prepareReupload(int $classId, string $monthKey): void
    {
        $this->selectedClassId = $classId;
        $this->selectedMonth = $monthKey;
        $this->duplicateWarning = null;
        $this->slipFile = null;
        $this->resetValidation();
    }

    public function submitPaymentSlip(PaymentSlipService $paymentSlipService): void
    {
        $this->duplicateWarning = null;

        /** @var User|null $user */
        $user = auth()->user();
        if ($user === null) {
            abort(401);
        }

        $this->validate([
            'selectedStudentId' => ['required', 'integer'],
            'selectedClassId' => ['required', 'integer'],
            'selectedMonth' => ['required', 'date'],
            'slipFile' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:51200'],
            'referenceNo' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [
            'slipFile.required' => __('Please attach your bank deposit slip or transfer receipt (PDF, JPG, or PNG).'),
            'slipFile.mimes' => __('Only PDF, JPG, and PNG payment slips are accepted.'),
            'slipFile.max' => __('The payment slip exceeds the 50 MB limit.'),
        ]);

        $students = $this->resolveAccessibleStudents($user);
        $student = $students->firstWhere('id', $this->selectedStudentId);
        if ($student === null) {
            abort(403, __('You are not authorized to submit payment slips for this student.'));
        }

        $this->authorize('submitSlip', [Payment::class, $student]);

        $schoolClass = SchoolClass::where('institution_id', $student->institution_id)
            ->findOrFail($this->selectedClassId);

        if (! ($this->slipFile instanceof TemporaryUploadedFile)) {
            $this->addError('slipFile', __('Invalid upload state. Please select the file again.'));

            return;
        }

        try {
            $payment = $paymentSlipService->submitSlip(
                student: $student,
                schoolClass: $schoolClass,
                month: $this->selectedMonth,
                file: $this->slipFile,
                referenceNo: $this->referenceNo !== '' ? $this->referenceNo : null,
                notes: $this->notes !== '' ? $this->notes : null,
                actor: $user,
            );

            $this->slipFile = null;
            $this->referenceNo = '';
            $this->notes = '';
            $this->duplicateWarning = null;

            session()->flash('success', __('Payment slip submitted for :class (:month) and is now pending verification (Ref #:id).', [
                'class' => $schoolClass->title,
                'month' => $payment->month->format('F Y'),
                'id' => $payment->id,
            ]));
        } catch (DuplicatePaymentSlipException $e) {
            $this->duplicateWarning = $e->getMessage();
            $field = $e->duplicateType === 'reference_no' ? 'referenceNo' : 'slipFile';
            $this->addError($field, $e->getMessage());
        } catch (FileUploadException|InvalidArgumentException $e) {
            $this->addError('slipFile', $e->getMessage());
        }
    }

    public function render(FeeCalculationService $feeService, PaymentSlipService $paymentSlipService): View
    {
        /** @var User|null $user */
        $user = auth()->user();
        $students = $user !== null ? $this->resolveAccessibleStudents($user) : new Collection;
        $student = $this->selectedStudentId !== null
            ? $students->firstWhere('id', $this->selectedStudentId)
            : null;

        /** @var Collection<int, SchoolClass> $enrolledClasses */
        $enrolledClasses = new Collection;
        /** @var SchoolClass|null $selectedClass */
        $selectedClass = null;
        $billingMonths = collect();
        $slotStatus = null;
        /** @var Collection<int, Payment> $paymentHistory */
        $paymentHistory = new Collection;

        if ($student !== null) {
            $enrolledClasses = $student->classes()
                ->wherePivot('status', EnrollmentStatus::Active->value)
                ->with('academicYear')
                ->orderBy('title')
                ->get();

            if ($enrolledClasses->isNotEmpty()) {
                $selectedClass = $this->selectedClassId !== null
                    ? $enrolledClasses->firstWhere('id', $this->selectedClassId)
                    : null;

                if ($selectedClass === null) {
                    $selectedClass = $enrolledClasses->first();
                    $this->selectedClassId = $selectedClass->id;
                }
            } else {
                $this->selectedClassId = null;
            }

            if ($selectedClass !== null) {
                $billingMonths = $feeService->getBillingMonths($selectedClass, 2, 3);
                if ($this->selectedMonth === '' || ! $billingMonths->contains('month_key', $this->selectedMonth)) {
                    $current = $billingMonths->firstWhere('is_current_month', true) ?? $billingMonths->first();
                    $this->selectedMonth = $current !== null
                        ? (string) $current['month_key']
                        : $feeService->normalizeMonth(now(), $feeService->resolveInstitutionTimezone((int) $student->institution_id))->toDateString();
                }

                $slotStatus = $paymentSlipService->getStudentSlotStatus($student, $selectedClass, $this->selectedMonth);
            }

            $paymentHistory = Payment::query()
                ->with(['schoolClass', 'slipFile', 'receipt.pdfFile', 'reviewedBy'])
                ->where('institution_id', $student->institution_id)
                ->where('student_id', $student->id)
                ->orderByDesc('month')
                ->orderByDesc('submitted_at')
                ->orderByDesc('id')
                ->get();
        }

        return view('livewire.finance.student-fee-payments', [
            'students' => $students,
            'student' => $student,
            'enrolledClasses' => $enrolledClasses,
            'selectedClass' => $selectedClass,
            'billingMonths' => $billingMonths,
            'slotStatus' => $slotStatus,
            'paymentHistory' => $paymentHistory,
        ]);
    }

    /**
     * @return Collection<int, Student>
     */
    private function resolveAccessibleStudents(User $user): Collection
    {
        $institutionId = current_institution_id() ?? ($user->institution_id ?? 1);

        if ($user->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value, RoleName::Cashier->value])) {
            return Student::query()
                ->where('institution_id', $institutionId)
                ->orderBy('first_name')
                ->orderBy('last_name')
                ->get();
        }

        if ($user->hasRole(RoleName::Student->value)) {
            return Student::query()
                ->where('institution_id', $institutionId)
                ->where('user_id', $user->id)
                ->get();
        }

        if ($user->hasRole(RoleName::Parent->value)) {
            return Student::query()
                ->where('institution_id', $institutionId)
                ->whereHas('guardians', fn ($q) => $q->where('guardians.user_id', $user->id))
                ->orderBy('first_name')
                ->orderBy('last_name')
                ->get();
        }

        return new Collection;
    }

    private function syncDefaultClassAndMonth(?int $preferredClassId = null): void
    {
        $this->selectedClassId = null;
        if ($this->selectedStudentId === null) {
            $this->selectedMonth = '';

            return;
        }

        $student = Student::find($this->selectedStudentId);
        if ($student === null) {
            $this->selectedMonth = '';

            return;
        }

        $enrolled = $student->classes()
            ->wherePivot('status', EnrollmentStatus::Active->value)
            ->orderBy('title')
            ->get();

        if ($enrolled->isEmpty()) {
            $this->selectedMonth = '';

            return;
        }

        $chosen = $preferredClassId !== null ? $enrolled->firstWhere('id', $preferredClassId) : null;
        if ($chosen === null) {
            $chosen = $enrolled->first();
        }
        $this->selectedClassId = $chosen->id;

        $this->syncDefaultMonthForClass($chosen);
    }

    private function syncDefaultMonthForClass(?SchoolClass $schoolClass = null): void
    {
        $class = $schoolClass ?? ($this->selectedClassId !== null ? SchoolClass::find($this->selectedClassId) : null);
        if ($class === null) {
            $this->selectedMonth = '';

            return;
        }

        $feeService = app(FeeCalculationService::class);
        $months = $feeService->getBillingMonths($class, 2, 3);
        $current = $months->firstWhere('is_current_month', true) ?? $months->first();

        $this->selectedMonth = $current !== null
            ? (string) $current['month_key']
            : $feeService->normalizeMonth(now(), $feeService->resolveInstitutionTimezone((int) $class->institution_id))->toDateString();
    }
}
