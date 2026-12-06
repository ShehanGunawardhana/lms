<?php

declare(strict_types=1);

namespace App\Livewire\Attendance;

use App\Enums\AttendanceStatus;
use App\Enums\RoleName;
use App\Enums\ScanResult;
use App\Models\AttendanceRecord;
use App\Models\ClassSession;
use App\Models\Institution;
use App\Models\ScanLog;
use App\Models\User;
use App\Services\RoleDashboardAnalyticsService;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
class AttendanceDashboard extends Component
{
    use AuthorizesRequests;
    use WithPagination;

    public string $search = '';

    public string $resultFilter = 'all';

    public string $dateFilter = '';

    public ?int $sessionFilter = null;

    public function mount(): void
    {
        /** @var User|null $user */
        $user = auth()->user();
        if ($user === null || ! $user->hasAnyRole([
            RoleName::SuperAdmin->value,
            RoleName::Admin->value,
            RoleName::AttendanceMarshal->value,
        ])) {
            abort(403, __('Unauthorized access to Attendance & Scan Logs.'));
        }

        $institutionId = current_institution_id() ?? ($user->institution_id ?? 1);
        $this->dateFilter = Carbon::now($this->resolveTimezone((int) $institutionId))->toDateString();
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingResultFilter(): void
    {
        $this->resetPage();
    }

    public function updatingDateFilter(): void
    {
        $this->resetPage();
    }

    public function updatingSessionFilter(): void
    {
        $this->resetPage();
    }

    public function resetFilters(): void
    {
        /** @var User|null $user */
        $user = auth()->user();
        $institutionId = current_institution_id() ?? ($user !== null ? $user->institution_id : 1) ?? 1;

        $this->search = '';
        $this->resultFilter = 'all';
        $this->sessionFilter = null;
        $this->dateFilter = Carbon::now($this->resolveTimezone((int) $institutionId))->toDateString();
        $this->resetPage();
    }

    public function render(): View
    {
        /** @var User|null $user */
        $user = auth()->user();
        $institutionId = current_institution_id() ?? ($user !== null ? $user->institution_id : 1) ?? 1;
        $timezone = $this->resolveTimezone((int) $institutionId);

        $todayLocal = Carbon::now($timezone);
        $todayStartUtc = $todayLocal->copy()->startOfDay()->setTimezone('UTC');
        $todayEndUtc = $todayLocal->copy()->endOfDay()->setTimezone('UTC');

        // Daily Overview Metrics (§7.4)
        $presentTodayCount = AttendanceRecord::where('institution_id', $institutionId)
            ->where('status', AttendanceStatus::Present->value)
            ->whereBetween('scanned_at', [$todayStartUtc, $todayEndUtc])
            ->count();

        $lateTodayCount = AttendanceRecord::where('institution_id', $institutionId)
            ->where('status', AttendanceStatus::Late->value)
            ->whereBetween('scanned_at', [$todayStartUtc, $todayEndUtc])
            ->count();

        $activeSessionsTodayCount = ClassSession::where('institution_id', $institutionId)
            ->whereDate('date', $todayLocal->toDateString())
            ->where('status', '!=', 'cancelled')
            ->count();

        $blockedTodayCount = ScanLog::where('institution_id', $institutionId)
            ->whereIn('result', [
                ScanResult::BlockedUnpaid->value,
                ScanResult::Revoked->value,
                ScanResult::Unknown->value,
                ScanResult::OutsideWindow->value,
                ScanResult::NotEnrolled->value,
            ])
            ->whereBetween('created_at', [$todayStartUtc, $todayEndUtc])
            ->count();

        // Filterable ScanLogs Telemetry Feed (§14, T-8.3)
        $query = ScanLog::where('institution_id', $institutionId)
            ->with(['student.photo', 'session.schoolClass', 'token', 'scannedBy']);

        if ($this->resultFilter !== 'all') {
            $query->where('result', $this->resultFilter);
        }

        if ($this->sessionFilter) {
            $query->where('session_id', $this->sessionFilter);
        }

        if ($this->dateFilter !== '') {
            $targetLocal = Carbon::parse($this->dateFilter, $timezone);
            $startUtc = $targetLocal->copy()->startOfDay()->setTimezone('UTC');
            $endUtc = $targetLocal->copy()->endOfDay()->setTimezone('UTC');
            $query->whereBetween('created_at', [$startUtc, $endUtc]);
        }

        if (trim($this->search) !== '') {
            $term = '%'.trim($this->search).'%';
            $query->where(function (Builder $q) use ($term) {
                $q->where('notes', 'like', $term)
                    ->orWhere('station', 'like', $term)
                    ->orWhere('ip_address', 'like', $term)
                    ->orWhereHas('student', function (Builder $sq) use ($term) {
                        $sq->where('first_name', 'like', $term)
                            ->orWhere('last_name', 'like', $term)
                            ->orWhere('student_code', 'like', $term);
                    });
            });
        }

        $scanLogs = $query->latest('created_at')
            ->latest('id')
            ->paginate(20);

        $todaySessions = ClassSession::where('institution_id', $institutionId)
            ->whereDate('date', $todayLocal->toDateString())
            ->where('status', '!=', 'cancelled')
            ->with('schoolClass')
            ->orderBy('starts_at')
            ->get();

        return view('livewire.attendance.attendance-dashboard', [
            'presentTodayCount' => $presentTodayCount,
            'lateTodayCount' => $lateTodayCount,
            'activeSessionsTodayCount' => $activeSessionsTodayCount,
            'blockedTodayCount' => $blockedTodayCount,
            'scanLogs' => $scanLogs,
            'todaySessions' => $todaySessions,
            'timezone' => $timezone,
            'scanResultCases' => ScanResult::cases(),
            'charts' => app(RoleDashboardAnalyticsService::class)->getAttendanceAnalytics($institutionId, $this->dateFilter),
        ]);
    }

    private function resolveTimezone(int $institutionId): string
    {
        $institution = Institution::find($institutionId);
        if ($institution !== null && ! empty($institution->timezone)) {
            return (string) $institution->timezone;
        }

        return (string) config('portal.timezone', config('app.timezone', 'UTC'));
    }
}
