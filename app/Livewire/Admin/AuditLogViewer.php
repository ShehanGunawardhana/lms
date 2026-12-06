<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Models\Institution;
use App\Models\User;
use App\Services\FeeCalculationService;
use App\Services\PortalReportsService;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Spatie\Activitylog\Models\Activity;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AuditLogViewer extends Component
{
    use WithPagination;

    /**
     * @var array<string, list<string>>
     */
    private const CATEGORY_PREFIXES = [
        'approvals' => ['parent.', 'teacher.', 'portfolio.', 'printing.reprint_', 'free_card.'],
        'attendance' => ['attendance.'],
        'finance' => ['payment.', 'receipt.', 'discount.', 'fee'],
        'printing' => ['printing.'],
        'academics' => ['class', 'assignment', 'quiz', 'material', 'activity', 'enrollment', 'extension'],
        'chat' => ['chat.'],
        'users' => ['user.', 'student.', 'role.'],
        'system' => ['settings.', 'notification', 'announcement', 'bulk_csv.'],
    ];

    #[Url]
    public string $search = '';

    #[Url]
    public string $eventFilter = '';

    #[Url]
    public string $categoryFilter = '';

    #[Url]
    public string $actorFilter = '';

    #[Url]
    public string $subjectTypeFilter = '';

    #[Url]
    public string $fromDate = '';

    #[Url]
    public string $toDate = '';

    public ?int $selectedLogId = null;

    public bool $showInspectorModal = false;

    public function mount(): void
    {
        /** @var User|null $user */
        $user = auth()->user();
        if ($user === null || ! $user->can('audit.view')) {
            abort(403, __('You do not have permission to view system audit logs.'));
        }
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedEventFilter(): void
    {
        $this->resetPage();
    }

    public function updatedCategoryFilter(): void
    {
        $this->resetPage();
    }

    public function updatedActorFilter(): void
    {
        $this->resetPage();
    }

    public function updatedSubjectTypeFilter(): void
    {
        $this->resetPage();
    }

    public function updatedFromDate(): void
    {
        $this->resetPage();
    }

    public function updatedToDate(): void
    {
        $this->resetPage();
    }

    public function resetFilters(): void
    {
        $this->search = '';
        $this->eventFilter = '';
        $this->categoryFilter = '';
        $this->actorFilter = '';
        $this->subjectTypeFilter = '';
        $this->fromDate = '';
        $this->toDate = '';
        $this->resetPage();
    }

    public function inspectLog(int $logId): void
    {
        $institutionId = $this->resolveInstitutionId();
        $log = $this->applyInstitutionScope(Activity::query(), $institutionId)
            ->with(['causer', 'subject'])
            ->find($logId);

        if ($log === null) {
            abort(404);
        }

        $this->selectedLogId = $log->id;
        $this->showInspectorModal = true;
    }

    public function closeInspector(): void
    {
        $this->showInspectorModal = false;
        $this->selectedLogId = null;
    }

    public function exportCsv(PortalReportsService $reports, FeeCalculationService $feeService): StreamedResponse
    {
        return $reports->streamCsv(
            $this->buildExportPayload($feeService),
            'system-audit-log',
        );
    }

    public function exportXlsx(PortalReportsService $reports, FeeCalculationService $feeService): BinaryFileResponse
    {
        return $reports->downloadXlsx(
            $this->buildExportPayload($feeService),
            'system-audit-log',
        );
    }

    public function exportPdf(PortalReportsService $reports, FeeCalculationService $feeService): StreamedResponse
    {
        $institutionId = $this->resolveInstitutionId() ?? 1;

        return $reports->streamPdf(
            $this->buildExportPayload($feeService),
            $institutionId,
            'system-audit-log',
        );
    }

    public function render(FeeCalculationService $feeService): View
    {
        $institutionId = $this->resolveInstitutionId();
        $tz = $this->resolveTimezone($institutionId, $feeService);

        $filteredQuery = $this->buildFilteredQuery($institutionId, $tz);

        $totalMatching = (clone $filteredQuery)->count();
        $distinctActorsCount = (clone $filteredQuery)->whereNotNull('causer_id')->distinct('causer_id')->count('causer_id');
        $last24HoursCount = (clone $filteredQuery)->where('created_at', '>=', now()->subDay())->count();

        $logs = (clone $filteredQuery)
            ->with(['causer', 'subject'])
            ->latest('created_at')
            ->latest('id')
            ->paginate(20);

        $baseTenantQuery = $this->applyInstitutionScope(Activity::query(), $institutionId);

        $events = (clone $baseTenantQuery)
            ->whereNotNull('event')
            ->distinct()
            ->orderBy('event')
            ->pluck('event')
            ->filter()
            ->values()
            ->all();

        $subjectTypes = (clone $baseTenantQuery)
            ->whereNotNull('subject_type')
            ->distinct()
            ->pluck('subject_type')
            ->filter()
            ->mapWithKeys(static fn (string $class): array => [$class => class_basename($class)])
            ->sort()
            ->all();

        $actorIds = (clone $baseTenantQuery)
            ->where('causer_type', User::class)
            ->whereNotNull('causer_id')
            ->distinct()
            ->pluck('causer_id')
            ->all();

        $actors = $actorIds !== []
            ? User::query()
                ->whereIn('id', $actorIds)
                ->when($institutionId !== null, static fn (Builder $q) => $q->where('institution_id', $institutionId))
                ->orderBy('name')
                ->get(['id', 'name', 'email'])
            : collect();

        $selectedLog = null;
        if ($this->showInspectorModal && $this->selectedLogId !== null) {
            $selectedLog = $this->applyInstitutionScope(Activity::query(), $institutionId)
                ->with(['causer', 'subject'])
                ->find($this->selectedLogId);
        }

        return view('livewire.admin.audit-log-viewer', [
            'logs' => $logs,
            'events' => $events,
            'subjectTypes' => $subjectTypes,
            'actors' => $actors,
            'categories' => array_keys(self::CATEGORY_PREFIXES),
            'timezone' => $tz,
            'totalMatching' => $totalMatching,
            'distinctActorsCount' => $distinctActorsCount,
            'last24HoursCount' => $last24HoursCount,
            'selectedLog' => $selectedLog,
        ])->layout('layouts.app', [
            'title' => __('Audit Log'),
            'header' => __('System Audit Log'),
        ]);
    }

    /**
     * @return Builder<Activity>
     */
    private function buildFilteredQuery(?int $institutionId, string $tz): Builder
    {
        $query = $this->applyInstitutionScope(Activity::query(), $institutionId);

        $cleanSearch = trim($this->search);
        if ($cleanSearch !== '') {
            $term = '%'.$cleanSearch.'%';
            $query->where(function (Builder $q) use ($term): void {
                $q->where('description', 'like', $term)
                    ->orWhere('event', 'like', $term)
                    ->orWhere('subject_type', 'like', $term)
                    ->orWhere('subject_id', 'like', $term)
                    ->orWhere('properties', 'like', $term)
                    ->orWhereHasMorph('causer', [User::class], static function (Builder $uq) use ($term): void {
                        $uq->where('name', 'like', $term)
                            ->orWhere('email', 'like', $term);
                    });
            });
        }

        if ($this->eventFilter !== '') {
            $query->where('event', $this->eventFilter);
        }

        if ($this->categoryFilter !== '' && isset(self::CATEGORY_PREFIXES[$this->categoryFilter])) {
            $prefixes = self::CATEGORY_PREFIXES[$this->categoryFilter];
            $query->where(function (Builder $cq) use ($prefixes): void {
                foreach ($prefixes as $prefix) {
                    $cq->orWhere('event', 'like', $prefix.'%');
                }
            });
        }

        if ($this->actorFilter === 'system') {
            $query->whereNull('causer_id');
        } elseif ($this->actorFilter !== '' && ctype_digit($this->actorFilter)) {
            $query->where('causer_type', User::class)
                ->where('causer_id', (int) $this->actorFilter);
        }

        if ($this->subjectTypeFilter !== '') {
            $query->where('subject_type', $this->subjectTypeFilter);
        }

        if ($this->fromDate !== '') {
            $utcStart = Carbon::parse($this->fromDate, $tz)->startOfDay()->setTimezone('UTC');
            $query->where('created_at', '>=', $utcStart);
        }

        if ($this->toDate !== '') {
            $utcEnd = Carbon::parse($this->toDate, $tz)->endOfDay()->setTimezone('UTC');
            $query->where('created_at', '<=', $utcEnd);
        }

        return $query;
    }

    /**
     * Scope activity logs cleanly to the active institution while allowing global/system entries without foreign tags.
     *
     * @param  Builder<Activity>  $query
     * @return Builder<Activity>
     */
    private function applyInstitutionScope(Builder $query, ?int $institutionId): Builder
    {
        if ($institutionId === null) {
            return $query;
        }

        return $query->where(function (Builder $tenant) use ($institutionId): void {
            $tenant->where('properties->institution_id', $institutionId)
                ->orWhere(function (Builder $causerScope) use ($institutionId): void {
                    $causerScope->whereNull('properties->institution_id')
                        ->whereHasMorph('causer', [User::class], static fn (Builder $uq) => $uq->where('institution_id', $institutionId));
                })
                ->orWhere(function (Builder $systemScope): void {
                    $systemScope->whereNull('properties->institution_id')
                        ->whereNull('causer_id');
                });
        });
    }

    /**
     * @return array{
     *     title: string,
     *     headings: list<string>,
     *     rows: list<list<string|int|float>>,
     *     kpis: list<array{label: string, value: string|int, color?: string}>,
     *     filters: list<string>
     * }
     */
    private function buildExportPayload(FeeCalculationService $feeService): array
    {
        $institutionId = $this->resolveInstitutionId();
        $tz = $this->resolveTimezone($institutionId, $feeService);

        $logs = $this->buildFilteredQuery($institutionId, $tz)
            ->with(['causer', 'subject'])
            ->latest('created_at')
            ->latest('id')
            ->limit(2000)
            ->get();

        $rows = [];
        foreach ($logs as $log) {
            $causer = $log->causer;
            $actorName = $causer instanceof User ? $causer->name : (string) __('System');
            $subjectLabel = $log->subject_type !== null
                ? class_basename($log->subject_type).' #'.(string) ($log->subject_id ?? '')
                : '—';

            $timestamp = $log->created_at !== null
                ? $log->created_at->copy()->setTimezone($tz)->format('Y-m-d H:i:s')
                : '—';

            $properties = $log->properties !== null ? $log->properties->toArray() : [];
            $propertiesText = $properties !== []
                ? (string) json_encode($properties, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
                : '—';

            $rows[] = [
                $timestamp,
                (string) ($log->event ?? 'action'),
                $actorName,
                $log->description,
                $subjectLabel,
                mb_strimwidth($propertiesText, 0, 180, '...'),
            ];
        }

        $filters = [];
        if ($this->categoryFilter !== '') {
            $filters[] = __('Category: :c', ['c' => ucfirst($this->categoryFilter)]);
        }
        if ($this->eventFilter !== '') {
            $filters[] = __('Event: :e', ['e' => $this->eventFilter]);
        }
        if ($this->fromDate !== '') {
            $filters[] = __('From: :d', ['d' => $this->fromDate]);
        }
        if ($this->toDate !== '') {
            $filters[] = __('To: :d', ['d' => $this->toDate]);
        }
        if (trim($this->search) !== '') {
            $filters[] = __('Search: :q', ['q' => trim($this->search)]);
        }

        return [
            'title' => (string) __('System Audit Log'),
            'headings' => [
                (string) __('Timestamp (:tz)', ['tz' => $tz]),
                (string) __('Event'),
                (string) __('Actor'),
                (string) __('Description'),
                (string) __('Target'),
                (string) __('Properties'),
            ],
            'rows' => $rows,
            'kpis' => [
                ['label' => (string) __('Exported Entries'), 'value' => count($rows)],
            ],
            'filters' => $filters,
        ];
    }

    private function resolveInstitutionId(): ?int
    {
        /** @var User|null $user */
        $user = auth()->user();
        if ($user !== null && $user->institution_id !== null) {
            return (int) $user->institution_id;
        }

        return current_institution_id();
    }

    private function resolveTimezone(?int $institutionId, FeeCalculationService $feeService): string
    {
        if ($institutionId === null) {
            return (string) config('portal.timezone', config('app.timezone', 'UTC'));
        }

        $inst = Institution::find($institutionId);

        return ($inst !== null && ! empty($inst->timezone))
            ? (string) $inst->timezone
            : $feeService->resolveInstitutionTimezone($institutionId);
    }
}
