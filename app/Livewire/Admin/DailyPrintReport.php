<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Enums\RoleName;
use App\Models\Institution;
use App\Models\SchoolClass;
use App\Models\User;
use App\Services\DailyPrintReportService;
use App\Services\FeeCalculationService;
use App\Support\Scopes\InstitutionScope;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

#[Layout('layouts.app')]
class DailyPrintReport extends Component
{
    use WithPagination;

    #[Url]
    public string $reportMode = 'records';

    #[Url]
    public string $dateFrom = '';

    #[Url]
    public string $dateTo = '';

    #[Url]
    public ?int $classId = null;

    #[Url]
    public ?int $operatorId = null;

    #[Url]
    public string $printType = 'all';

    #[Url]
    public string $auditEvent = 'all';

    #[Url]
    public string $search = '';

    public function mount(FeeCalculationService $feeService): void
    {
        /** @var User|null $user */
        $user = auth()->user();
        if ($user === null || ! $user->hasAnyRole([
            RoleName::SuperAdmin->value,
            RoleName::Admin->value,
            RoleName::PrintingStaff->value,
        ])) {
            abort(403, __('Daily print reports are restricted to printing staff and administrators.'));
        }

        $institutionId = $this->resolveInstitutionId();
        $tz = $this->resolveTimezone($institutionId, $feeService);
        $today = Carbon::now($tz)->toDateString();

        if ($this->dateFrom === '') {
            $this->dateFrom = $today;
        }
        if ($this->dateTo === '') {
            $this->dateTo = $today;
        }

        $mode = request()->query('mode');
        if (is_string($mode) && in_array($mode, ['records', 'by_material', 'audit_trail'], true)) {
            $this->reportMode = $mode;
        } elseif (! in_array($this->reportMode, ['records', 'by_material', 'audit_trail'], true)) {
            $this->reportMode = 'records';
        }
    }

    public function setReportMode(string $mode): void
    {
        if (in_array($mode, ['records', 'by_material', 'audit_trail'], true)) {
            $this->reportMode = $mode;
            $this->resetPage();
        }
    }

    public function setToday(FeeCalculationService $feeService): void
    {
        $institutionId = $this->resolveInstitutionId();
        $tz = $this->resolveTimezone($institutionId, $feeService);
        $today = Carbon::now($tz)->toDateString();

        $this->dateFrom = $today;
        $this->dateTo = $today;
        $this->resetPage();
    }

    public function resetFilters(FeeCalculationService $feeService): void
    {
        $this->classId = null;
        $this->operatorId = null;
        $this->printType = 'all';
        $this->auditEvent = 'all';
        $this->search = '';
        $this->setToday($feeService);
    }

    public function updatedDateFrom(): void
    {
        $this->resetPage();
    }

    public function updatedDateTo(): void
    {
        $this->resetPage();
    }

    public function updatedClassId(): void
    {
        $this->resetPage();
    }

    public function updatedOperatorId(): void
    {
        $this->resetPage();
    }

    public function updatedPrintType(): void
    {
        $this->resetPage();
    }

    public function updatedAuditEvent(): void
    {
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function exportCsv(DailyPrintReportService $reportService, FeeCalculationService $feeService): StreamedResponse
    {
        $institutionId = $this->resolveInstitutionId();
        [$dateFrom, $dateTo] = $this->resolveDateBounds($institutionId, $feeService);

        return $reportService->exportCsv(
            reportMode: $this->reportMode,
            institutionId: $institutionId,
            dateFrom: $dateFrom,
            dateTo: $dateTo,
            classId: $this->classId,
            operatorId: $this->operatorId,
            printType: $this->printType,
            auditEvent: $this->auditEvent,
            search: $this->cleanSearch(),
        );
    }

    public function exportXlsx(DailyPrintReportService $reportService, FeeCalculationService $feeService): BinaryFileResponse
    {
        $institutionId = $this->resolveInstitutionId();
        [$dateFrom, $dateTo] = $this->resolveDateBounds($institutionId, $feeService);

        return $reportService->exportXlsx(
            reportMode: $this->reportMode,
            institutionId: $institutionId,
            dateFrom: $dateFrom,
            dateTo: $dateTo,
            classId: $this->classId,
            operatorId: $this->operatorId,
            printType: $this->printType,
            auditEvent: $this->auditEvent,
            search: $this->cleanSearch(),
        );
    }

    public function exportPdf(DailyPrintReportService $reportService, FeeCalculationService $feeService): StreamedResponse
    {
        $institutionId = $this->resolveInstitutionId();
        [$dateFrom, $dateTo] = $this->resolveDateBounds($institutionId, $feeService);

        return $reportService->exportPdf(
            reportMode: $this->reportMode,
            institutionId: $institutionId,
            dateFrom: $dateFrom,
            dateTo: $dateTo,
            classId: $this->classId,
            operatorId: $this->operatorId,
            printType: $this->printType,
            auditEvent: $this->auditEvent,
            search: $this->cleanSearch(),
        );
    }

    public function render(DailyPrintReportService $reportService, FeeCalculationService $feeService): View
    {
        $institutionId = $this->resolveInstitutionId();
        $tz = $this->resolveTimezone($institutionId, $feeService);
        [$dateFrom, $dateTo] = $this->resolveDateBounds($institutionId, $feeService);
        $cleanSearch = $this->cleanSearch();

        $overview = $reportService->getDailyOverview(
            institutionId: $institutionId,
            dateFrom: $dateFrom,
            dateTo: $dateTo,
            classId: $this->classId,
            operatorId: $this->operatorId,
            printType: $this->printType,
            search: $cleanSearch,
        );

        $records = $this->reportMode === 'records'
            ? $reportService->buildPrintRecordsQuery(
                institutionId: $institutionId,
                dateFrom: $dateFrom,
                dateTo: $dateTo,
                classId: $this->classId,
                operatorId: $this->operatorId,
                printType: $this->printType,
                search: $cleanSearch,
            )->paginate(25)
            : null;

        $auditLogs = $this->reportMode === 'audit_trail'
            ? $reportService->buildAuditTrailQuery(
                institutionId: $institutionId,
                dateFrom: $dateFrom,
                dateTo: $dateTo,
                eventFilter: $this->auditEvent,
                search: $cleanSearch,
            )->paginate(25)
            : null;

        $classes = SchoolClass::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $institutionId)
            ->orderBy('title')
            ->get(['id', 'title']);

        $operators = User::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $institutionId)
            ->whereHas('roles', fn ($q) => $q->whereIn('name', [
                RoleName::SuperAdmin->value,
                RoleName::Admin->value,
                RoleName::PrintingStaff->value,
            ]))
            ->orderBy('name')
            ->get(['id', 'name']);

        return view('livewire.admin.daily-print-report', [
            'overview' => $overview,
            'summary' => $overview['summary'],
            'byMaterial' => $overview['by_material'],
            'byStaff' => $overview['by_staff'],
            'records' => $records,
            'auditLogs' => $auditLogs,
            'classes' => $classes,
            'operators' => $operators,
            'timezone' => $tz,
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

    /**
     * @return array{0: string, 1: string}
     */
    private function resolveDateBounds(int $institutionId, FeeCalculationService $feeService): array
    {
        $tz = $this->resolveTimezone($institutionId, $feeService);
        $today = Carbon::now($tz)->toDateString();

        $from = trim($this->dateFrom) !== '' ? $this->dateFrom : $today;
        $to = trim($this->dateTo) !== '' ? $this->dateTo : $today;

        return [$from, $to];
    }

    private function cleanSearch(): ?string
    {
        $trimmed = trim($this->search);

        return $trimmed !== '' ? $trimmed : null;
    }
}
