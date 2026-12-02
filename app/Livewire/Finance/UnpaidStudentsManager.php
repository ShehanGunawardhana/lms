<?php

declare(strict_types=1);

namespace App\Livewire\Finance;

use App\Enums\RoleName;
use App\Models\Institution;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use App\Services\FeeCalculationService;
use App\Services\FeeReminderService;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class UnpaidStudentsManager extends Component
{
    public string $month = '';

    public ?int $classId = null;

    public string $statusFilter = 'all_due';

    public string $search = '';

    public function mount(FeeCalculationService $feeService): void
    {
        /** @var User|null $user */
        $user = auth()->user();
        if ($user === null || ! $user->hasAnyRole([
            RoleName::SuperAdmin->value,
            RoleName::Admin->value,
            RoleName::Cashier->value,
        ])) {
            abort(403, __('Access to the unpaid students ledger is restricted to cashiers and administrators.'));
        }

        $institutionId = $this->resolveInstitutionId();
        $tz = $this->resolveTimezone($institutionId, $feeService);
        $this->month = $feeService->normalizeMonth(Carbon::now($tz), $tz)->format('Y-m');
    }

    public function updatedClassId(): void
    {
        if ((int) $this->classId === 0) {
            $this->classId = null;
        }
    }

    public function resetFilters(FeeCalculationService $feeService): void
    {
        $institutionId = $this->resolveInstitutionId();
        $tz = $this->resolveTimezone($institutionId, $feeService);
        $this->month = $feeService->normalizeMonth(Carbon::now($tz), $tz)->format('Y-m');
        $this->classId = null;
        $this->statusFilter = 'all_due';
        $this->search = '';
    }

    public function sendBulkReminders(FeeReminderService $reminderService): void
    {
        /** @var User|null $user */
        $user = auth()->user();
        if ($user === null || ! $user->hasAnyRole([
            RoleName::SuperAdmin->value,
            RoleName::Admin->value,
            RoleName::Cashier->value,
        ])) {
            abort(403);
        }

        $institutionId = $this->resolveInstitutionId();

        $result = $reminderService->sendRemindersForInstitution(
            institutionId: $institutionId,
            month: $this->month,
            reminderType: 'due_reminder',
            respectWindow: false,
            actor: $user,
            force: false,
        );

        if ($result['slots_notified'] === 0) {
            session()->flash('info', __('All unpaid students for :month have already received their scheduled due reminder.', [
                'month' => $result['month_label'],
            ]));

            return;
        }

        session()->flash('success', __('Sent :recipients reminder notification(s) covering :slots unpaid enrollment(s) for :month.', [
            'recipients' => $result['recipients_notified'],
            'slots' => $result['slots_notified'],
            'month' => $result['month_label'],
        ]));
    }

    public function notifySlot(int $studentId, int $classId, FeeReminderService $reminderService): void
    {
        /** @var User|null $user */
        $user = auth()->user();
        if ($user === null || ! $user->hasAnyRole([
            RoleName::SuperAdmin->value,
            RoleName::Admin->value,
            RoleName::Cashier->value,
        ])) {
            abort(403);
        }

        $institutionId = $this->resolveInstitutionId();
        $student = Student::where('institution_id', $institutionId)->findOrFail($studentId);
        $schoolClass = SchoolClass::where('institution_id', $institutionId)->findOrFail($classId);

        $count = $reminderService->sendReminderForSlot(
            student: $student,
            schoolClass: $schoolClass,
            month: $this->month,
            reminderType: 'manual',
            actor: $user,
        );

        session()->flash('success', __('Dispatched immediate fee reminder for :student in :class to :count recipient(s).', [
            'student' => $student->full_name,
            'class' => $schoolClass->title,
            'count' => $count,
        ]));
    }

    public function render(FeeReminderService $reminderService, FeeCalculationService $feeService): View
    {
        $institutionId = $this->resolveInstitutionId();
        $tz = $this->resolveTimezone($institutionId, $feeService);

        $targetMonth = $this->month;
        try {
            $normalizedMonth = $feeService->normalizeMonth($targetMonth !== '' ? $targetMonth : Carbon::now($tz), $tz);
        } catch (InvalidArgumentException) {
            $normalizedMonth = $feeService->normalizeMonth(Carbon::now($tz), $tz);
            $this->month = $normalizedMonth->format('Y-m');
        }

        $report = $reminderService->getUnpaidSlots(
            institutionId: $institutionId,
            month: $normalizedMonth,
            classId: $this->classId,
            search: $this->search !== '' ? $this->search : null,
            statusFilter: $this->statusFilter,
        );

        $classes = SchoolClass::where('institution_id', $institutionId)
            ->where('fee_amount', '>', 0)
            ->orderBy('title')
            ->get();

        return view('livewire.finance.unpaid-students-manager', [
            'report' => $report,
            'summary' => $report['summary'],
            'slots' => $report['slots'],
            'classes' => $classes,
        ]);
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

    private function resolveTimezone(int $institutionId, FeeCalculationService $feeService): string
    {
        $inst = Institution::find($institutionId);

        return ($inst !== null && ! empty($inst->timezone))
            ? (string) $inst->timezone
            : $feeService->resolveInstitutionTimezone($institutionId);
    }
}
