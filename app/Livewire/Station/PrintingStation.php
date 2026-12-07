<?php

declare(strict_types=1);

namespace App\Livewire\Station;

use App\Enums\RoleName;
use App\Models\LearningMaterial;
use App\Models\PrintRecord;
use App\Models\ReprintRequest;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use App\Services\FeeCalculationService;
use App\Services\PrintService;
use App\Support\Scopes\InstitutionScope;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\RateLimiter;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.station')]
class PrintingStation extends Component
{
    use AuthorizesRequests;

    public string $qrPayload = '';

    public ?int $activeStudentId = null;

    public string $classFilter = 'all';

    public string $monthFilter = '';

    public string $statusFilter = 'all'; // 'all' | 'available' | 'printed' | 'unpaid'

    public bool $soundEnabled = true;

    public bool $cameraActive = false;

    /**
     * Latest scan banner feedback (error, revoked pass, blocked student, or ready summary).
     *
     * @var array<string, mixed>|null
     */
    public ?array $scanFeedback = null;

    public ?string $actionStatus = null;

    public ?string $actionError = null;

    public bool $showReprintModal = false;

    public ?int $reprintRecordId = null;

    public string $reprintMaterialTitle = '';

    public string $reprintStudentName = '';

    public string $reprintReason = '';

    public function mount(): void
    {
        $this->resolveOperator();
    }

    public function toggleSound(): void
    {
        $this->soundEnabled = ! $this->soundEnabled;
    }

    public function toggleCamera(): void
    {
        $this->cameraActive = ! $this->cameraActive;
        $this->dispatch('station-camera-toggle', active: $this->cameraActive);
    }

    public function clearCounter(): void
    {
        $this->activeStudentId = null;
        $this->scanFeedback = null;
        $this->actionStatus = null;
        $this->actionError = null;
        $this->classFilter = 'all';
        $this->monthFilter = '';
        $this->statusFilter = 'all';
        $this->dispatch('station-refocus');
    }

    public function submitScan(?string $payload = null, ?PrintService $printService = null): void
    {
        $operator = $this->resolveOperator();
        $institutionId = $this->resolveInstitutionId($operator);

        $rawCode = trim($payload ?? $this->qrPayload);
        $this->qrPayload = '';
        $this->actionStatus = null;
        $this->actionError = null;

        if ($rawCode === '') {
            return;
        }

        $rateLimitKey = 'printing-scan-livewire:'.$operator->id.'|'.request()->ip();
        $maxPerMinute = (int) portal_setting('attendance.scan_rate_limit_per_min', 120);

        if (RateLimiter::tooManyAttempts($rateLimitKey, max(1, $maxPerMinute))) {
            $retryAfter = RateLimiter::availableIn($rateLimitKey);
            $this->activeStudentId = null;
            $this->scanFeedback = [
                'ok' => false,
                'status' => 'rate_limited',
                'tone' => 'red',
                'message' => __('Too many scan attempts. Please wait :seconds seconds.', ['seconds' => $retryAfter]),
                'student' => null,
            ];
            $this->dispatch('station-scan-feedback', tone: 'red', playSound: $this->soundEnabled);

            return;
        }

        RateLimiter::hit($rateLimitKey, 60);

        $service = $printService ?? app(PrintService::class);
        $result = $service->resolveStudentCounterScan($rawCode, $institutionId);

        if (! $result['ok'] || $result['student'] === null) {
            $this->activeStudentId = null;
            $failedStudent = $result['student'];
            $this->scanFeedback = [
                'ok' => false,
                'status' => $result['status'],
                'tone' => 'red',
                'message' => $result['message'],
                'student' => $failedStudent !== null ? $this->formatStudentSummary($failedStudent) : null,
            ];
            $this->dispatch('station-scan-feedback', tone: 'red', playSound: $this->soundEnabled);

            return;
        }

        $student = $result['student'];
        $this->activeStudentId = $student->id;
        $this->classFilter = 'all';
        $this->monthFilter = '';
        $this->statusFilter = 'all';

        $eligibleCount = collect($result['evaluations'])->where('eligible', true)->count();
        $tone = $eligibleCount > 0 ? 'green' : 'amber';

        $this->scanFeedback = [
            'ok' => true,
            'status' => 'ready',
            'tone' => $tone,
            'message' => $eligibleCount > 0
                ? __('Verified pass for :name (:count printable item(s) available).', ['name' => $student->full_name, 'count' => $eligibleCount])
                : __('Verified pass for :name — no currently printable items.', ['name' => $student->full_name]),
            'student' => $this->formatStudentSummary($student),
        ];

        $this->dispatch('station-scan-feedback', tone: $tone, playSound: $this->soundEnabled);
    }

    public function markPrinted(int $materialId, PrintService $printService): void
    {
        $operator = $this->resolveOperator();
        $institutionId = $this->resolveInstitutionId($operator);

        $this->actionStatus = null;
        $this->actionError = null;

        if ($this->activeStudentId === null) {
            $this->actionError = __('Scan a student QR pass first before marking materials as printed.');

            return;
        }

        /** @var Student|null $student */
        $student = Student::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $institutionId)
            ->find($this->activeStudentId);

        /** @var LearningMaterial|null $material */
        $material = LearningMaterial::withoutGlobalScope(InstitutionScope::class)
            ->with('schoolClass')
            ->where('institution_id', $institutionId)
            ->find($materialId);

        if ($student === null || $material === null) {
            abort(404);
        }

        try {
            $record = $printService->markPrinted($student, $material, $operator);
            $this->actionStatus = __('Marked printed: ":title" for :student (:date).', [
                'title' => $material->title,
                'student' => $student->full_name,
                'date' => $record->printed_at->format('M j, Y H:i'),
            ]);
            $this->dispatch('station-scan-feedback', tone: 'green', playSound: $this->soundEnabled);
        } catch (InvalidArgumentException $e) {
            $this->actionError = $e->getMessage();
            $this->dispatch('station-scan-feedback', tone: 'red', playSound: $this->soundEnabled);
        }
    }

    public function openReprintModal(int $printRecordId): void
    {
        $operator = $this->resolveOperator();
        $institutionId = $this->resolveInstitutionId($operator);
        $this->authorize('create', ReprintRequest::class);

        $record = PrintRecord::withoutGlobalScope(InstitutionScope::class)
            ->with(['material', 'student'])
            ->where('institution_id', $institutionId)
            ->find($printRecordId);

        abort_if($record === null, 404);

        $this->reprintRecordId = $record->id;
        $this->reprintMaterialTitle = $record->material !== null ? $record->material->title : (string) __('Material');
        $this->reprintStudentName = $record->student !== null ? $record->student->full_name : (string) __('Student');
        $this->reprintReason = '';
        $this->resetValidation();
        $this->showReprintModal = true;
    }

    public function closeReprintModal(): void
    {
        $this->showReprintModal = false;
        $this->reprintRecordId = null;
        $this->reprintMaterialTitle = '';
        $this->reprintStudentName = '';
        $this->reprintReason = '';
        $this->resetValidation();
    }

    public function submitReprintRequest(PrintService $printService): void
    {
        $operator = $this->resolveOperator();
        $institutionId = $this->resolveInstitutionId($operator);
        $this->authorize('create', ReprintRequest::class);

        $this->validate([
            'reprintReason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        if ($this->reprintRecordId === null) {
            return;
        }

        $record = PrintRecord::withoutGlobalScope(InstitutionScope::class)
            ->with('material')
            ->where('institution_id', $institutionId)
            ->find($this->reprintRecordId);

        abort_if($record === null, 404);

        try {
            $printService->requestReprint($record, $operator, $this->reprintReason);
            $this->actionStatus = __('Reprint request submitted for admin approval.');
            $this->actionError = null;
            $this->closeReprintModal();
            $this->dispatch('station-scan-feedback', tone: 'amber', playSound: $this->soundEnabled);
        } catch (InvalidArgumentException $e) {
            $this->addError('reprintReason', $e->getMessage());
        }
    }

    public function render(PrintService $printService, FeeCalculationService $feeCalculationService): View
    {
        $operator = $this->resolveOperator();
        $institutionId = $this->resolveInstitutionId($operator);
        $tz = $feeCalculationService->resolveInstitutionTimezone($institutionId);
        $todayStart = now($tz)->startOfDay()->utc();
        $todayEnd = now($tz)->endOfDay()->utc();

        $studentSummary = null;
        /** @var Collection<int, SchoolClass> $enrolledClasses */
        $enrolledClasses = collect();
        /** @var list<array<string, mixed>> $monthlyStatuses */
        $monthlyStatuses = [];
        /** @var Collection<int, array<string, mixed>> $materialRows */
        $materialRows = collect();

        if ($this->activeStudentId !== null) {
            /** @var Student|null $activeStudent */
            $activeStudent = Student::withoutGlobalScope(InstitutionScope::class)
                ->with('photo')
                ->where('institution_id', $institutionId)
                ->find($this->activeStudentId);

            if ($activeStudent !== null) {
                $counterData = $printService->loadStudentCounterData($activeStudent);
                $studentSummary = $this->formatStudentSummary($activeStudent);
                $enrolledClasses = $counterData['classes'];
                $monthlyStatuses = $counterData['monthly_statuses'];
                $evaluations = $counterData['evaluations'];

                $materialRows = $counterData['materials']
                    ->map(function (LearningMaterial $material) use ($evaluations, $tz): array {
                        $eval = $evaluations[$material->id];

                        return [
                            'material' => $material,
                            'eval' => $eval,
                            'local_printed_at' => $eval['latest_print_record']?->printed_at?->copy()->setTimezone($tz),
                        ];
                    })
                    ->filter(function (array $row): bool {
                        /** @var LearningMaterial $mat */
                        $mat = $row['material'];
                        $eval = $row['eval'];

                        if ($this->classFilter !== 'all' && is_numeric($this->classFilter)) {
                            if ((int) $mat->class_id !== (int) $this->classFilter) {
                                return false;
                            }
                        }

                        if ($this->monthFilter !== '' && preg_match('/^\d{4}-\d{2}$/', $this->monthFilter) === 1) {
                            if ($mat->month->format('Y-m') !== $this->monthFilter) {
                                return false;
                            }
                        }

                        return match ($this->statusFilter) {
                            'available' => (bool) $eval['eligible'],
                            'printed' => $eval['reason'] === 'limit_reached',
                            'unpaid' => ! $eval['financially_eligible'],
                            default => true,
                        };
                    })
                    ->values();
            }
        }

        $todayAggregate = PrintRecord::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $institutionId)
            ->whereBetween('printed_at', [$todayStart, $todayEnd])
            ->selectRaw('COUNT(*) as prints_count, COALESCE(SUM(copies), 0) as copies_count, COUNT(DISTINCT student_id) as students_count')
            ->first();

        $todayPrintsCount = (int) ($todayAggregate?->getAttribute('prints_count') ?? 0);
        $todayCopiesCount = (int) ($todayAggregate?->getAttribute('copies_count') ?? 0);
        $todayStudentsCount = (int) ($todayAggregate?->getAttribute('students_count') ?? 0);

        $recentPrints = PrintRecord::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $institutionId)
            ->whereBetween('printed_at', [$todayStart, $todayEnd])
            ->with(['student', 'material', 'schoolClass', 'printedBy'])
            ->orderByDesc('printed_at')
            ->limit(12)
            ->get();

        return view('livewire.station.printing-station', [
            'studentSummary' => $studentSummary,
            'enrolledClasses' => $enrolledClasses,
            'monthlyStatuses' => $monthlyStatuses,
            'materialRows' => $materialRows,
            'todayPrintsCount' => $todayPrintsCount,
            'todayCopiesCount' => $todayCopiesCount,
            'todayStudentsCount' => $todayStudentsCount,
            'recentPrints' => $recentPrints,
            'stationTimezone' => $tz,
        ])->layoutData([
            'title' => __('Printing Counter Station'),
            'stationTitle' => __('Printing Counter (§7.7)'),
            'stationSubtitle' => __('Verify Photo, Fee Clearance & Per-Month Print Quota'),
            'stationName' => __('Printing Counter'),
        ]);
    }

    /**
     * @return array{id: int, student_code: string, full_name: string, initials: string, photo_url: string|null, status_label: string, status_badge: string}
     */
    private function formatStudentSummary(Student $student): array
    {
        return [
            'id' => $student->id,
            'student_code' => $student->student_code,
            'full_name' => $student->full_name,
            'initials' => strtoupper(substr($student->first_name, 0, 1).substr($student->last_name, 0, 1)),
            'photo_url' => $student->photo_file_id && $student->photo
                ? $student->photo->getInlineUrl()
                : null,
            'status_label' => $student->resolvedStatus()->label(),
            'status_badge' => $student->resolvedStatus()->badgeClasses(),
        ];
    }

    private function resolveOperator(): User
    {
        $user = auth()->user();
        abort_unless(
            $user instanceof User && $user->hasAnyRole([
                RoleName::SuperAdmin->value,
                RoleName::Admin->value,
                RoleName::PrintingStaff->value,
            ]),
            403,
            __('Access restricted to printing counter operators and administrators.')
        );

        return $user;
    }

    private function resolveInstitutionId(User $operator): int
    {
        return $operator->institution_id !== null
            ? (int) $operator->institution_id
            : (int) (current_institution_id() ?? 1);
    }
}
