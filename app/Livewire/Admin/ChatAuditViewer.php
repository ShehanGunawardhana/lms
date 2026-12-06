<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Enums\ChatReportStatus;
use App\Enums\ChatThreadStatus;
use App\Enums\RoleName;
use App\Models\ChatMessage;
use App\Models\ChatReport;
use App\Models\ChatThread;
use App\Models\User;
use App\Services\ChatThreadService;
use App\Support\Scopes\InstitutionScope;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;
use Spatie\Activitylog\Models\Activity;

#[Layout('layouts.app')]
class ChatAuditViewer extends Component
{
    use WithPagination;

    public string $activeTab = 'reports';

    public string $reportStatusFilter = 'open';

    public string $threadStatusFilter = 'all';

    public bool $includeDeleted = true;

    public string $search = '';

    public ?int $selectedThreadId = null;

    public bool $showReviewModal = false;

    public ?int $reviewingReportId = null;

    public string $reviewDecision = 'reviewed';

    public string $reviewNotes = '';

    public bool $reviewClearFlag = false;

    public bool $reviewCloseThread = false;

    public string $statusMessage = '';

    public string $errorMessage = '';

    public function mount(?int $thread = null, ?ChatThreadService $chatService = null): void
    {
        $auditor = $this->requireAuditor();
        $service = $chatService ?? app(ChatThreadService::class);
        $scopeId = $this->resolveInstitutionScopeId($auditor);

        try {
            $service->recordAuditDirectoryView($auditor, $scopeId);
        } catch (AuthorizationException $e) {
            abort(403, $e->getMessage());
        }

        if ($thread !== null) {
            /** @var ChatThread $requested */
            $requested = ChatThread::withoutGlobalScope(InstitutionScope::class)
                ->withTrashed()
                ->findOrFail($thread);

            if (! Gate::forUser($auditor)->allows('audit', $requested)) {
                abort(403, __('You are not authorized to audit this chat thread.'));
            }

            try {
                $service->viewThreadAudit($requested, $auditor, 'direct_url');
            } catch (AuthorizationException $e) {
                abort(403, $e->getMessage());
            }

            $this->selectedThreadId = $requested->id;
            $this->activeTab = 'threads';
        }
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedReportStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatedThreadStatusFilter(): void
    {
        $this->resetPage();
    }

    public function switchTab(string $tab): void
    {
        if (! in_array($tab, ['reports', 'threads', 'logs'], true)) {
            return;
        }

        $this->activeTab = $tab;
        $this->resetPage();
    }

    public function inspectThread(int $threadId, ChatThreadService $service): void
    {
        $this->errorMessage = '';
        $this->statusMessage = '';

        $auditor = $this->requireAuditor();

        /** @var ChatThread $thread */
        $thread = ChatThread::withoutGlobalScope(InstitutionScope::class)
            ->withTrashed()
            ->findOrFail($threadId);

        if (! Gate::forUser($auditor)->allows('audit', $thread)) {
            abort(403, __('You are not authorized to audit this chat thread.'));
        }

        try {
            $service->viewThreadAudit($thread, $auditor, 'console_select');
        } catch (AuthorizationException $e) {
            abort(403, $e->getMessage());
        }

        $this->selectedThreadId = $thread->id;
    }

    public function closeInspection(): void
    {
        $this->selectedThreadId = null;
    }

    public function closeInspectedThread(ChatThreadService $service): void
    {
        $this->errorMessage = '';
        $this->statusMessage = '';

        $auditor = $this->requireAuditor();
        if ($this->selectedThreadId === null) {
            return;
        }

        /** @var ChatThread $thread */
        $thread = ChatThread::withoutGlobalScope(InstitutionScope::class)
            ->withTrashed()
            ->findOrFail($this->selectedThreadId);

        if (! Gate::forUser($auditor)->allows('audit', $thread)) {
            abort(403, __('You are not authorized to manage this chat thread.'));
        }

        try {
            $service->closeThread($thread, $auditor);
            $this->statusMessage = __('Thread closed and recorded in the audit log.');
        } catch (AuthorizationException $e) {
            abort(403, $e->getMessage());
        }
    }

    public function openReviewModal(int $reportId): void
    {
        $this->errorMessage = '';
        $this->statusMessage = '';

        $auditor = $this->requireAuditor();

        /** @var ChatReport $report */
        $report = ChatReport::withoutGlobalScope(InstitutionScope::class)->findOrFail($reportId);
        if (! Gate::forUser($auditor)->allows('review', $report)) {
            abort(403, __('You are not authorized to review this report.'));
        }

        $this->reviewingReportId = $report->id;
        $this->reviewDecision = ChatReportStatus::Reviewed->value;
        $this->reviewNotes = (string) ($report->resolution_notes ?? '');
        $this->reviewClearFlag = false;
        $this->reviewCloseThread = false;
        $this->showReviewModal = true;
    }

    public function closeReviewModal(): void
    {
        $this->showReviewModal = false;
        $this->reviewingReportId = null;
        $this->reviewNotes = '';
        $this->reviewClearFlag = false;
        $this->reviewCloseThread = false;
    }

    public function submitReview(ChatThreadService $service): void
    {
        $this->errorMessage = '';
        $this->statusMessage = '';

        $auditor = $this->requireAuditor();
        if ($this->reviewingReportId === null) {
            $this->closeReviewModal();

            return;
        }

        /** @var ChatReport $report */
        $report = ChatReport::withoutGlobalScope(InstitutionScope::class)->findOrFail($this->reviewingReportId);

        $decision = ChatReportStatus::tryFrom($this->reviewDecision);
        if ($decision === null) {
            $this->errorMessage = __('Select a valid review decision.');

            return;
        }

        try {
            $service->reviewChatReport(
                report: $report,
                reviewer: $auditor,
                decision: $decision,
                notes: $this->reviewNotes,
                clearMessageFlag: $this->reviewClearFlag,
                closeThread: $this->reviewCloseThread,
            );
        } catch (AuthorizationException $e) {
            abort(403, $e->getMessage());
        } catch (InvalidArgumentException $e) {
            $this->errorMessage = $e->getMessage();

            return;
        }

        $this->closeReviewModal();
        $this->statusMessage = __('Chat report reviewed and audit logged.');
    }

    public function render(): View
    {
        $auditor = $this->requireAuditor();
        $scopeId = $this->resolveInstitutionScopeId($auditor);
        $cleanSearch = trim($this->search);

        // KPI metrics
        $totalThreads = ChatThread::withoutGlobalScope(InstitutionScope::class)
            ->when($scopeId !== null, fn ($q) => $q->where('institution_id', $scopeId))
            ->count();

        $flaggedMessages = ChatMessage::withoutGlobalScope(InstitutionScope::class)
            ->withTrashed()
            ->when($scopeId !== null, fn ($q) => $q->where('institution_id', $scopeId))
            ->whereNotNull('flagged_at')
            ->count();

        $openReportsCount = ChatReport::withoutGlobalScope(InstitutionScope::class)
            ->when($scopeId !== null, fn ($q) => $q->where('institution_id', $scopeId))
            ->where('status', ChatReportStatus::Open->value)
            ->count();

        $reviewedReportsCount = ChatReport::withoutGlobalScope(InstitutionScope::class)
            ->when($scopeId !== null, fn ($q) => $q->where('institution_id', $scopeId))
            ->whereIn('status', [ChatReportStatus::Reviewed->value, ChatReportStatus::Dismissed->value])
            ->count();

        // Tab 1: Reports
        $reportsQuery = ChatReport::withoutGlobalScope(InstitutionScope::class)
            ->with([
                'reporter',
                'reviewer',
                'message' => static fn ($q) => $q->withTrashed()->with([
                    'sender',
                    'fileAsset',
                    'thread' => static fn ($tq) => $tq->withoutGlobalScope(InstitutionScope::class)
                        ->withTrashed()
                        ->with(['schoolClass', 'student', 'teacher', 'guardian']),
                ]),
            ])
            ->when($scopeId !== null, fn ($q) => $q->where('institution_id', $scopeId))
            ->when($this->reportStatusFilter !== 'all', fn ($q) => $q->where('status', $this->reportStatusFilter))
            ->when($cleanSearch !== '', function ($q) use ($cleanSearch): void {
                $like = "%{$cleanSearch}%";
                $q->where(function ($sq) use ($like): void {
                    $sq->where('reason', 'like', $like)
                        ->orWhereHas('reporter', static fn ($rq) => $rq->where('name', 'like', $like))
                        ->orWhereHas('message', static function ($mq) use ($like): void {
                            $mq->withTrashed()
                                ->where('body', 'like', $like)
                                ->orWhereHas('sender', static fn ($uq) => $uq->where('name', 'like', $like));
                        });
                });
            })
            ->latest('id');

        $reports = $reportsQuery->paginate(10, ['*'], 'reportsPage');

        // Tab 2: Threads
        $threadsQuery = ChatThread::withoutGlobalScope(InstitutionScope::class)
            ->when($this->includeDeleted, static fn ($q) => $q->withTrashed())
            ->with(['schoolClass', 'student', 'teacher', 'guardian', 'latestMessage'])
            ->withCount([
                'messages as total_messages_count' => static fn ($q) => $q->withTrashed(),
                'messages as flagged_messages_count' => static fn ($q) => $q->withTrashed()->whereNotNull('flagged_at'),
            ])
            ->when($scopeId !== null, fn ($q) => $q->where('institution_id', $scopeId))
            ->when($this->threadStatusFilter === 'flagged', static function ($q): void {
                $q->whereHas('messages', static fn ($mq) => $mq->withTrashed()->whereNotNull('flagged_at'));
            })
            ->when(in_array($this->threadStatusFilter, [
                ChatThreadStatus::Active->value,
                ChatThreadStatus::Closed->value,
                ChatThreadStatus::Archived->value,
            ], true), fn ($q) => $q->where('status', $this->threadStatusFilter))
            ->when($cleanSearch !== '', function ($q) use ($cleanSearch): void {
                $like = "%{$cleanSearch}%";
                $q->where(function ($sq) use ($like): void {
                    $sq->whereHas('teacher', static fn ($tq) => $tq->where('name', 'like', $like))
                        ->orWhereHas('guardian', static fn ($gq) => $gq->where('name', 'like', $like))
                        ->orWhereHas('schoolClass', static fn ($cq) => $cq->where('title', 'like', $like))
                        ->orWhereHas('student', static function ($stq) use ($like): void {
                            $stq->where('first_name', 'like', $like)
                                ->orWhere('last_name', 'like', $like);
                        });
                });
            })
            ->orderByDesc('last_message_at')
            ->orderByDesc('id');

        $threads = $threadsQuery->paginate(12, ['*'], 'threadsPage');

        // Tab 3: Chat Audit Logs
        $auditLogsQuery = Activity::query()
            ->with(['causer'])
            ->where('event', 'like', 'chat.%')
            ->when($scopeId !== null, static function ($q) use ($scopeId): void {
                $q->where(function ($iq) use ($scopeId): void {
                    $iq->whereJsonContains('properties->institution_id', $scopeId)
                        ->orWhereNull('properties->institution_id');
                });
            })
            ->when($cleanSearch !== '', static function ($q) use ($cleanSearch): void {
                $like = "%{$cleanSearch}%";
                $q->where(function ($sq) use ($like): void {
                    $sq->where('description', 'like', $like)
                        ->orWhere('event', 'like', $like);
                });
            })
            ->latest('id');

        $auditLogs = $auditLogsQuery->paginate(15, ['*'], 'logsPage');

        // Active Thread Inspector
        $selectedThread = null;
        /** @var EloquentCollection<int, ChatMessage> $selectedMessages */
        $selectedMessages = new EloquentCollection;

        if ($this->selectedThreadId !== null) {
            $candidate = ChatThread::withoutGlobalScope(InstitutionScope::class)
                ->withTrashed()
                ->with(['schoolClass', 'student', 'teacher', 'guardian'])
                ->find($this->selectedThreadId);

            if ($candidate !== null && Gate::forUser($auditor)->allows('audit', $candidate)) {
                $selectedThread = $candidate;
                $selectedMessages = ChatMessage::withoutGlobalScope(InstitutionScope::class)
                    ->withTrashed()
                    ->with(['sender', 'fileAsset', 'flaggedBy', 'reports.reporter', 'reports.reviewer'])
                    ->where('thread_id', $selectedThread->id)
                    ->orderBy('id')
                    ->get();
            }
        }

        $reviewingReport = $this->reviewingReportId !== null
            ? ChatReport::withoutGlobalScope(InstitutionScope::class)
                ->with(['reporter', 'message' => static fn ($q) => $q->withTrashed()->with('sender')])
                ->find($this->reviewingReportId)
            : null;

        return view('livewire.admin.chat-audit-viewer', [
            'kpis' => [
                'threads' => $totalThreads,
                'flagged' => $flaggedMessages,
                'open_reports' => $openReportsCount,
                'reviewed_reports' => $reviewedReportsCount,
            ],
            'reports' => $reports,
            'threads' => $threads,
            'auditLogs' => $auditLogs,
            'selectedThread' => $selectedThread,
            'selectedMessages' => $selectedMessages,
            'reviewingReport' => $reviewingReport,
        ])->layout('layouts.app', [
            'title' => __('Chat Audit & Reports'),
            'header' => __('Private Chat Audit & Child-Safety Console'),
        ]);
    }

    private function requireAuditor(): User
    {
        /** @var User|null $user */
        $user = auth()->user();

        if ($user === null || $user->isSuspended() || $user->isDeactivated()) {
            abort(403, __('You are not authorized to access chat audits.'));
        }

        if (! $user->hasRole(RoleName::SuperAdmin->value) && ! $user->can('chat.audit')) {
            abort(403, __('Missing chat.audit permission required for conversation audits.'));
        }

        return $user;
    }

    private function resolveInstitutionScopeId(User $auditor): ?int
    {
        if ($auditor->hasRole(RoleName::SuperAdmin->value)) {
            return current_institution_id();
        }

        if ($auditor->institution_id === null) {
            abort(403, __('No institution scope assigned to your account.'));
        }

        return (int) $auditor->institution_id;
    }
}
