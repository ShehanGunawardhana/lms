<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\AnnouncementScope;
use App\Enums\ClassKind;
use App\Enums\EnrollmentStatus;
use App\Enums\RoleName;
use App\Models\Announcement;
use App\Models\Batch;
use App\Models\Enrollment;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use App\Support\Scopes\InstitutionScope;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use InvalidArgumentException;

class AnnouncementService
{
    public const VALID_TARGET_GROUPS = [
        'nursery',
        'institute',
        'teachers',
        'parents',
        'students',
    ];

    public function __construct(
        private NotificationService $notificationService,
    ) {}

    /**
     * Create an announcement and immediately dispatch notifications if published now (§12).
     *
     * @param  array{
     *     scope: string|AnnouncementScope,
     *     class_id?: int|null,
     *     batch_id?: int|null,
     *     target_group?: string|null,
     *     title: string,
     *     body: string,
     *     is_pinned?: bool,
     *     publish_at?: string|Carbon|null
     * }  $data
     *
     * @throws AuthorizationException
     */
    public function createAnnouncement(User $actor, array $data, ?int $institutionId = null): Announcement
    {
        $resolvedInstitutionId = $institutionId ?? ($actor->institution_id !== null ? (int) $actor->institution_id : null);
        if ($resolvedInstitutionId === null) {
            throw new AuthorizationException(__('No active institution found for your account.'));
        }

        $scope = $data['scope'] instanceof AnnouncementScope
            ? $data['scope']
            : AnnouncementScope::from((string) $data['scope']);

        $title = trim((string) $data['title']);
        $body = trim((string) $data['body']);

        if ($title === '' || $body === '') {
            throw new InvalidArgumentException(__('Announcement title and message body are required.'));
        }

        $schoolClass = null;
        $batch = null;
        $targetGroup = null;

        if ($scope === AnnouncementScope::ClassTarget) {
            $classId = isset($data['class_id']) ? (int) $data['class_id'] : 0;
            $schoolClass = SchoolClass::withoutGlobalScope(InstitutionScope::class)
                ->where('institution_id', $resolvedInstitutionId)
                ->find($classId);

            if ($schoolClass === null) {
                throw new InvalidArgumentException(__('Select a valid class in this institution.'));
            }
        } elseif ($scope === AnnouncementScope::Group) {
            $batchId = isset($data['batch_id']) && $data['batch_id'] ? (int) $data['batch_id'] : null;
            $rawGroup = isset($data['target_group']) && trim((string) $data['target_group']) !== ''
                ? trim((string) $data['target_group'])
                : null;

            if ($batchId !== null) {
                $batch = Batch::withoutGlobalScope(InstitutionScope::class)
                    ->where('institution_id', $resolvedInstitutionId)
                    ->find($batchId);

                if ($batch === null) {
                    throw new InvalidArgumentException(__('Select a valid group or batch in this institution.'));
                }
            } elseif ($rawGroup !== null && in_array($rawGroup, self::VALID_TARGET_GROUPS, true)) {
                $targetGroup = $rawGroup;
            } else {
                throw new InvalidArgumentException(__('Select a valid target group or batch for this announcement.'));
            }
        }

        if (! Gate::forUser($actor)->allows('create', [Announcement::class, $schoolClass, $scope])) {
            throw new AuthorizationException(__('You are not authorized to publish announcements for this audience.'));
        }

        $publishAt = isset($data['publish_at']) && $data['publish_at'] !== ''
            ? ($data['publish_at'] instanceof Carbon ? $data['publish_at'] : Carbon::parse((string) $data['publish_at']))
            : now();

        /** @var Announcement $announcement */
        $announcement = Announcement::create([
            'institution_id' => $resolvedInstitutionId,
            'scope' => $scope,
            'class_id' => $schoolClass?->id,
            'batch_id' => $batch?->id,
            'target_group' => $targetGroup,
            'title' => $title,
            'body' => $body,
            'is_pinned' => (bool) ($data['is_pinned'] ?? false),
            'publish_at' => $publishAt,
            'created_by' => $actor->id,
        ]);

        audit(
            'announcement.created',
            "Created {$scope->value} announcement '{$announcement->title}'",
            $announcement,
            [
                'institution_id' => $resolvedInstitutionId,
                'scope' => $scope->value,
                'class_id' => $schoolClass?->id,
                'batch_id' => $batch?->id,
                'target_group' => $targetGroup,
                'publish_at' => $publishAt->toIso8601String(),
            ],
            $actor,
        );

        if ($announcement->isPublished()) {
            $this->publishAndNotify($announcement, $actor);
        }

        return $announcement->fresh(['schoolClass', 'batch', 'creator']) ?? $announcement;
    }

    /**
     * Dispatch notifications for a published announcement idempotently (§12).
     */
    public function publishAndNotify(Announcement $announcement, ?User $actor = null, bool $force = false): int
    {
        if (! $announcement->isPublished()) {
            return 0;
        }

        $shouldDispatch = DB::transaction(function () use ($announcement, $force): bool {
            /** @var Announcement|null $locked */
            $locked = Announcement::withoutGlobalScope(InstitutionScope::class)
                ->lockForUpdate()
                ->find($announcement->id);

            if ($locked === null || ($locked->sent_at !== null && ! $force)) {
                return false;
            }

            $locked->update(['sent_at' => now()]);

            return true;
        });

        if (! $shouldDispatch) {
            return 0;
        }

        $recipients = $this->resolveAudience($announcement, excludeCreator: true);
        $count = $recipients->count();

        if ($count > 0) {
            $this->notificationService->sendToUsers(
                users: $recipients,
                eventType: 'announcement',
                title: __('📢 :title', ['title' => $announcement->title]),
                message: Str::limit(trim(strip_tags($announcement->body)), 200),
                data: [
                    'institution_id' => $announcement->institution_id,
                    'announcement_id' => $announcement->id,
                    'scope' => $announcement->scope->value,
                    'class_id' => $announcement->class_id,
                    'batch_id' => $announcement->batch_id,
                    'target_group' => $announcement->target_group,
                ],
                url: route('announcements.index'),
            );
        }

        $announcement->update(['recipients_count' => $count]);

        audit(
            'announcement.dispatched',
            "Dispatched announcement '{$announcement->title}' to {$count} recipient(s)",
            $announcement,
            [
                'institution_id' => $announcement->institution_id,
                'announcement_id' => $announcement->id,
                'recipients_count' => $count,
                'scope' => $announcement->scope->value,
            ],
            $actor,
        );

        return $count;
    }

    /**
     * Dispatch all due scheduled announcements whose publish_at has arrived.
     *
     * @return array{scanned: int, dispatched: int, recipients: int}
     */
    public function dispatchDueAnnouncements(?int $institutionId = null): array
    {
        $due = Announcement::withoutGlobalScope(InstitutionScope::class)
            ->when($institutionId !== null, fn ($q) => $q->where('institution_id', $institutionId))
            ->whereNull('sent_at')
            ->whereNotNull('publish_at')
            ->where('publish_at', '<=', now())
            ->orderBy('id')
            ->get();

        $dispatched = 0;
        $recipients = 0;

        foreach ($due as $announcement) {
            $sentCount = $this->publishAndNotify($announcement);
            $dispatched++;
            $recipients += $sentCount;
        }

        return [
            'scanned' => $due->count(),
            'dispatched' => $dispatched,
            'recipients' => $recipients,
        ];
    }

    /**
     * Soft-delete an announcement (§14 evidence retention).
     *
     * @throws AuthorizationException
     */
    public function deleteAnnouncement(User $actor, Announcement $announcement): void
    {
        if (! Gate::forUser($actor)->allows('delete', $announcement)) {
            throw new AuthorizationException(__('You are not authorized to delete this announcement.'));
        }

        $announcement->delete();

        audit(
            'announcement.deleted',
            "Deleted announcement '{$announcement->title}'",
            $announcement,
            [
                'institution_id' => $announcement->institution_id,
                'announcement_id' => $announcement->id,
            ],
            $actor,
        );
    }

    /**
     * Resolve distinct active users matching the announcement's scope within its institution.
     *
     * @return Collection<int, User>
     */
    public function resolveAudience(Announcement $announcement, bool $excludeCreator = false): Collection
    {
        $institutionId = (int) $announcement->institution_id;

        /** @var Collection<int, User> $users */
        $users = collect();

        if ($announcement->scope === AnnouncementScope::Everyone) {
            $users = User::query()
                ->where('institution_id', $institutionId)
                ->where('status', 'active')
                ->get();
        } elseif ($announcement->scope === AnnouncementScope::ClassTarget) {
            $announcement->loadMissing('schoolClass.teacher');
            if ($announcement->schoolClass !== null) {
                $users = $this->collectUsersForClasses(collect([$announcement->schoolClass]));
            }
        } elseif ($announcement->scope === AnnouncementScope::Group) {
            if ($announcement->batch_id !== null) {
                $classes = SchoolClass::withoutGlobalScope(InstitutionScope::class)
                    ->with('teacher')
                    ->where('institution_id', $institutionId)
                    ->where('batch_id', $announcement->batch_id)
                    ->get();

                $users = $this->collectUsersForClasses($classes);
            } elseif ($announcement->target_group !== null) {
                $users = $this->resolveNamedGroupAudience($institutionId, $announcement->target_group);
            }
        }

        return $users
            ->filter(static function (User $user) use ($announcement, $excludeCreator): bool {
                if ($user->isSuspended() || $user->isDeactivated() || $user->isPending() || $user->isRejected()) {
                    return false;
                }

                if ($excludeCreator && (int) $user->id === (int) $announcement->created_by) {
                    return false;
                }

                return true;
            })
            ->unique('id')
            ->values();
    }

    /**
     * Determine whether an individual user belongs to the announcement's target audience.
     */
    public function isUserInAudience(User $user, Announcement $announcement): bool
    {
        if ((int) $user->institution_id !== (int) $announcement->institution_id) {
            return false;
        }

        if ($user->isSuspended() || $user->isDeactivated()) {
            return false;
        }

        if ($announcement->scope === AnnouncementScope::Everyone) {
            return true;
        }

        if ($announcement->scope === AnnouncementScope::ClassTarget && $announcement->class_id !== null) {
            return in_array((int) $announcement->class_id, $this->userClassIds($user), true);
        }

        if ($announcement->scope === AnnouncementScope::Group) {
            if ($announcement->batch_id !== null) {
                $batchClassIds = SchoolClass::withoutGlobalScope(InstitutionScope::class)
                    ->where('institution_id', $announcement->institution_id)
                    ->where('batch_id', $announcement->batch_id)
                    ->pluck('id')
                    ->map(static fn (mixed $id): int => (int) $id)
                    ->all();

                return array_intersect($batchClassIds, $this->userClassIds($user)) !== [];
            }

            if ($announcement->target_group !== null) {
                return in_array($announcement->target_group, $this->userGroupKeys($user), true);
            }
        }

        return false;
    }

    /**
     * Build the SQL query for published announcements visible to a user.
     *
     * @return Builder<Announcement>
     */
    public function queryVisibleForUser(User $user): Builder
    {
        $institutionId = (int) $user->institution_id;

        $query = Announcement::withoutGlobalScope(InstitutionScope::class)
            ->with(['schoolClass', 'batch', 'creator'])
            ->where('institution_id', $institutionId)
            ->where(function (Builder $q): void {
                $q->whereNull('publish_at')
                    ->orWhere('publish_at', '<=', now());
            });

        if (! $user->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value])) {
            $classIds = $this->userClassIds($user);
            $batchIds = $classIds !== []
                ? SchoolClass::withoutGlobalScope(InstitutionScope::class)
                    ->where('institution_id', $institutionId)
                    ->whereIn('id', $classIds)
                    ->whereNotNull('batch_id')
                    ->pluck('batch_id')
                    ->map(static fn (mixed $id): int => (int) $id)
                    ->unique()
                    ->values()
                    ->all()
                : [];
            $groupKeys = $this->userGroupKeys($user);

            $query->where(function (Builder $q) use ($classIds, $batchIds, $groupKeys, $user): void {
                $q->where('scope', AnnouncementScope::Everyone->value)
                    ->orWhere('created_by', $user->id);

                if ($classIds !== []) {
                    $q->orWhere(function (Builder $cq) use ($classIds): void {
                        $cq->where('scope', AnnouncementScope::ClassTarget->value)
                            ->whereIn('class_id', $classIds);
                    });
                }

                if ($batchIds !== [] || $groupKeys !== []) {
                    $q->orWhere(function (Builder $gq) use ($batchIds, $groupKeys): void {
                        $gq->where('scope', AnnouncementScope::Group->value)
                            ->where(function (Builder $inner) use ($batchIds, $groupKeys): void {
                                if ($batchIds !== []) {
                                    $inner->whereIn('batch_id', $batchIds);
                                }
                                if ($groupKeys !== []) {
                                    $method = $batchIds !== [] ? 'orWhereIn' : 'whereIn';
                                    $inner->{$method}('target_group', $groupKeys);
                                }
                            });
                    });
                }
            });
        }

        return $query
            ->orderByDesc('is_pinned')
            ->orderByDesc('publish_at')
            ->orderByDesc('id');
    }

    /**
     * @return array<string, string>
     */
    public function availableTargetGroups(): array
    {
        return [
            'nursery' => __('Nursery Families & Teachers'),
            'institute' => __('Institute Classes (Students, Parents & Lecturers)'),
            'teachers' => __('All Teachers & Lecturers'),
            'parents' => __('All Parents & Guardians'),
            'students' => __('All Students'),
        ];
    }

    /**
     * @param  Collection<int, SchoolClass>  $classes
     * @return Collection<int, User>
     */
    private function collectUsersForClasses(Collection $classes): Collection
    {
        /** @var Collection<int, User> $users */
        $users = collect();

        foreach ($classes as $schoolClass) {
            if ($schoolClass->teacher !== null) {
                $users->push($schoolClass->teacher);
            }

            $classUsers = $this->notificationService->resolveClassRecipients(
                schoolClass: $schoolClass,
                includeStudents: true,
                includeGuardians: true,
            );

            $users = $users->concat($classUsers);
        }

        return $users->unique('id')->values();
    }

    /**
     * @return Collection<int, User>
     */
    private function resolveNamedGroupAudience(int $institutionId, string $targetGroup): Collection
    {
        if ($targetGroup === 'nursery') {
            $classes = SchoolClass::withoutGlobalScope(InstitutionScope::class)
                ->with('teacher')
                ->where('institution_id', $institutionId)
                ->where('kind', ClassKind::NurseryGroup->value)
                ->get();

            return $this->collectUsersForClasses($classes);
        }

        if ($targetGroup === 'institute') {
            $classes = SchoolClass::withoutGlobalScope(InstitutionScope::class)
                ->with('teacher')
                ->where('institution_id', $institutionId)
                ->where('kind', ClassKind::InstituteClass->value)
                ->get();

            return $this->collectUsersForClasses($classes);
        }

        $role = match ($targetGroup) {
            'teachers' => RoleName::Teacher->value,
            'parents' => RoleName::Parent->value,
            'students' => RoleName::Student->value,
            default => null,
        };

        if ($role === null) {
            return collect();
        }

        return User::role($role)
            ->where('institution_id', $institutionId)
            ->where('status', 'active')
            ->get();
    }

    /**
     * Return all class IDs a user teaches, is actively enrolled in, or has an enrolled child in.
     *
     * @return list<int>
     */
    private function userClassIds(User $user): array
    {
        if ($user->institution_id === null) {
            return [];
        }

        $institutionId = (int) $user->institution_id;
        $classIds = [];

        if ($user->hasRole(RoleName::Teacher->value)) {
            $taught = SchoolClass::withoutGlobalScope(InstitutionScope::class)
                ->where('institution_id', $institutionId)
                ->where('teacher_id', $user->id)
                ->pluck('id')
                ->all();
            $classIds = array_merge($classIds, $taught);
        }

        $studentIds = [];
        if ($user->hasRole(RoleName::Student->value)) {
            $ownStudentIds = Student::withoutGlobalScope(InstitutionScope::class)
                ->where('institution_id', $institutionId)
                ->where('user_id', $user->id)
                ->pluck('id')
                ->all();
            $studentIds = array_merge($studentIds, $ownStudentIds);
        }

        if ($user->hasRole(RoleName::Parent->value)) {
            $childIds = Student::withoutGlobalScope(InstitutionScope::class)
                ->where('institution_id', $institutionId)
                ->whereHas('guardians', static fn ($q) => $q->where('guardians.user_id', $user->id))
                ->pluck('id')
                ->all();
            $studentIds = array_merge($studentIds, $childIds);
        }

        if ($studentIds !== []) {
            $enrolledClassIds = Enrollment::withoutGlobalScope(InstitutionScope::class)
                ->where('institution_id', $institutionId)
                ->whereIn('student_id', array_unique($studentIds))
                ->where('status', EnrollmentStatus::Active->value)
                ->pluck('class_id')
                ->all();
            $classIds = array_merge($classIds, $enrolledClassIds);
        }

        return array_values(array_unique(array_map(static fn (mixed $id): int => (int) $id, $classIds)));
    }

    /**
     * Return target_group keys applicable to the given user.
     *
     * @return list<string>
     */
    private function userGroupKeys(User $user): array
    {
        if ($user->institution_id === null) {
            return [];
        }

        $keys = [];

        if ($user->hasRole(RoleName::Teacher->value)) {
            $keys[] = 'teachers';
        }
        if ($user->hasRole(RoleName::Parent->value)) {
            $keys[] = 'parents';
        }
        if ($user->hasRole(RoleName::Student->value)) {
            $keys[] = 'students';
        }

        $classIds = $this->userClassIds($user);
        if ($classIds !== []) {
            $kinds = SchoolClass::withoutGlobalScope(InstitutionScope::class)
                ->where('institution_id', (int) $user->institution_id)
                ->whereIn('id', $classIds)
                ->pluck('kind')
                ->map(static fn (mixed $k): string => $k instanceof ClassKind ? $k->value : (string) $k)
                ->all();

            if (in_array(ClassKind::NurseryGroup->value, $kinds, true)) {
                $keys[] = 'nursery';
            }
            if (in_array(ClassKind::InstituteClass->value, $kinds, true)) {
                $keys[] = 'institute';
            }
        }

        return array_values(array_unique($keys));
    }
}
