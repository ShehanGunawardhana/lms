<?php

declare(strict_types=1);

namespace App\Livewire\Finance;

use App\Enums\RoleName;
use App\Models\Institution;
use App\Models\SchoolClass;
use App\Models\User;
use App\Services\FeeCalculationService;
use App\Services\FeeReminderService;
use App\Services\MonthlyCollectionReportService;
use App\Support\Scopes\InstitutionScope;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

#[Layout('layouts.app')]
class MonthlyCollectionReport extends Component
{
    use WithPagination;

    public string $reportMode = 'class_summary';

    public string $month = '';

    public ?int $classId = null;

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
            abort(403, __('Monthly collection reports are restricted to cashiers and administrators.'));
        }

        $institutionId = $this->resolveInstitutionId();
        $tz = $this->resolveTimezone($institutionId, $feeService);
        $this->month = $feeService->normalizeMonth(Carbon::now($tz), $tz)->format('Y-m');

        $mode = request()->query('mode');
        if (is_string($mode) && in_array($mode, ['class_summary', 'collections', 'unpaid'], true)) {
            $this->reportMode = $mode;
        }
    }

    public function setReportMode(string $mode): void
    {
        if (in_array($mode, ['class_summary', 'collections', 'unpaid'], true)) {
            $this->reportMode = $mode;
            $this->resetPage();
        }
    }

    public function updatedMonth(): void
    {
        $this->resetPage();
    }

    public function updatedClassId(): void
    {
        if ((int) $this->classId === 0) {
            $this->classId = null;
        }
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function inspectClassCollections(int $classId): void
    {
        $this->classId = $classId;
        $this->reportMode = 'collections';
        $this->resetPage();
    }

    public function resetFilters(FeeCalculationService $feeService): void
    {
        $institutionId = $this->resolveInstitutionId();
        $tz = $this->resolveTimezone($institutionId, $feeService);
        $this->month = $feeService->normalizeMonth(Carbon::now($tz), $tz)->format('Y-m');
        $this->classId = null;
        $this->search = '';
        $this->resetPage();
    }

    public function exportCsv(MonthlyCollectionReportService $reportService): StreamedResponse
    {
        return $reportService->exportCsv(
            reportMode: $this->reportMode,
            institutionId: $this->resolveInstitutionId(),
            month: $this->resolveNormalizedMonth(),
            classId: $this->classId,
            search: $this->search !== '' ? $this->search : null,
        );
    }

    public function exportXlsx(MonthlyCollectionReportService $reportService): BinaryFileResponse
    {
        return $reportService->exportXlsx(
            reportMode: $this->reportMode,
            institutionId: $this->resolveInstitutionId(),
            month: $this->resolveNormalizedMonth(),
            classId: $this->classId,
            search: $this->search !== '' ? $this->search : null,
        );
    }

    public function exportPdf(MonthlyCollectionReportService $reportService): StreamedResponse
    {
        return $reportService->exportPdf(
            reportMode: $this->reportMode,
            institutionId: $this->resolveInstitutionId(),
            month: $this->resolveNormalizedMonth(),
            classId: $this->classId,
            search: $this->search !== '' ? $this->search : null,
        );
    }

    public function render(
        MonthlyCollectionReportService $reportService,
        FeeReminderService $reminderService,
    ): View {
        $institutionId = $this->resolveInstitutionId();
        $targetMonth = $this->resolveNormalizedMonth();
        $cleanSearch = $this->search !== '' ? $this->search : null;

        $overview = $reportService->getMonthlyOverview(
            institutionId: $institutionId,
            month: $targetMonth,
            classId: $this->classId,
            search: $cleanSearch,
        );

        $collections = $this->reportMode === 'collections'
            ? $reportService->buildCollectionsQuery(
                institutionId: $institutionId,
                month: $targetMonth,
                classId: $this->classId,
                search: $cleanSearch,
                status: 'approved',
            )->paginate(20)
            : null;

        $unpaidReport = $this->reportMode === 'unpaid'
            ? $reminderService->getUnpaidSlots(
                institutionId: $institutionId,
                month: $targetMonth,
                classId: $this->classId,
                search: $cleanSearch,
                statusFilter: 'all_due',
            )
            : null;

        $classes = SchoolClass::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $institutionId)
            ->orderBy('title')
            ->get();

        return view('livewire.finance.monthly-collection-report', [
            'overview' => $overview,
            'summary' => $overview['summary'],
            'classRows' => $overview['classes'],
            'collections' => $collections,
            'unpaidSlots' => $unpaidReport !== null ? $unpaidReport['slots'] : collect(),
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

    private function resolveNormalizedMonth(): Carbon
    {
        $feeService = app(FeeCalculationService::class);
        $institutionId = $this->resolveInstitutionId();
        $tz = $this->resolveTimezone($institutionId, $feeService);

        try {
            $parsed = $feeService->normalizeMonth($this->month !== '' ? $this->month : Carbon::now($tz), $tz);
            $this->month = $parsed->format('Y-m');

            return $parsed;
        } catch (InvalidArgumentException) {
            $fallback = $feeService->normalizeMonth(Carbon::now($tz), $tz);
            $this->month = $fallback->format('Y-m');

            return $fallback;
        }
    }
}
