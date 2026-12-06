<?php

namespace App\Services;

use App\Contracts\SmsChannelInterface;
use App\Contracts\WebPushChannelInterface;
use App\Contracts\WhatsAppChannelInterface;
use App\Enums\EnrollmentStatus;
use App\Models\Enrollment;
use App\Models\SchoolClass;
use App\Models\User;
use App\Notifications\GenericPortalNotification;
use App\Support\Scopes\InstitutionScope;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

class NotificationService
{
    /**
     * Standard portal event types and their default allowed channels.
     *
     * @var array<string, list<string>>
     */
    protected array $eventChannelMap = [
        'account_approved' => ['mail', 'database', 'sms'],
        'account_rejected' => ['mail', 'database'],
        'activity_material' => ['database', 'mail'],
        'activity_submission' => ['database', 'mail'],
        'deadline_reminder' => ['database', 'mail', 'sms'],
        'deadline_extended' => ['database', 'mail', 'sms'],
        'submission_reviewed' => ['database', 'mail'],
        'submission_returned' => ['database', 'mail', 'sms'],
        'payment_approved' => ['mail', 'database', 'sms'],
        'payment_rejected' => ['mail', 'database', 'sms'],
        'fee_due' => ['mail', 'database', 'sms'],
        'class_rescheduled' => ['database', 'mail', 'sms'],
        'absence_alert' => ['sms', 'database', 'mail', 'whatsapp'],
        'chat_message' => ['database'],
        'announcement' => ['database', 'mail'],
    ];

    public function __construct(
        protected SmsChannelInterface $smsChannel,
        protected WhatsAppChannelInterface $whatsAppChannel,
    ) {}

    /**
     * Dispatch a notification to a specific user across eligible channels.
     *
     * @param  array<string, mixed>  $data
     * @param  list<string>|null  $overrideChannels
     * @return list<string> The channels through which the notification was dispatched
     */
    public function send(
        User $user,
        string $eventType,
        string $title,
        string $message,
        array $data = [],
        ?string $url = null,
        ?array $overrideChannels = null
    ): array {
        // 1. Determine candidate channels based on explicit override or institution policy
        if ($overrideChannels !== null) {
            $candidateChannels = $overrideChannels;
        } else {
            $defaultChannels = $this->eventChannelMap[$eventType] ?? ['database', 'mail'];
            $rawSetting = portal_setting('notifications.channels', ['mail', 'database']);
            $institutionChannels = is_string($rawSetting)
                ? array_values(array_filter(array_map('trim', explode(',', $rawSetting))))
                : array_values(array_filter(array_map('strval', (array) $rawSetting)));
            $candidateChannels = array_values(array_intersect($defaultChannels, $institutionChannels));
        }

        // 2. Filter by user preference
        $activeChannels = [];
        foreach ($candidateChannels as $channel) {
            if ($user->wantsNotification($eventType, $channel)) {
                $activeChannels[] = $channel;
            }
        }

        $shouldAttemptPush = (bool) config('portal.web_push.enabled', true)
            && $user->wantsNotification($eventType, 'push')
            && (
                ($overrideChannels !== null && in_array('push', $overrideChannels, true))
                || ($overrideChannels === null && $user->pushSubscriptions()->exists())
            );

        if (empty($activeChannels) && ! $shouldAttemptPush) {
            return [];
        }

        // 3. Apply institution/locale custom template override if configured (§13)
        $rendered = app(NotificationTemplateService::class)->renderForUser(
            user: $user,
            eventType: $eventType,
            defaultTitle: $title,
            defaultMessage: $message,
            data: $data,
        );
        $resolvedTitle = $rendered['title'];
        $resolvedMessage = $rendered['message'];
        $resolvedSms = $rendered['sms'];

        $dispatched = [];

        // 4. Handle Laravel native channels (database & mail)
        $laravelChannels = array_values(array_intersect($activeChannels, ['database', 'mail']));
        if (! empty($laravelChannels)) {
            $user->notify(new GenericPortalNotification(
                title: $resolvedTitle,
                message: $resolvedMessage,
                eventType: $eventType,
                data: $data,
                url: $url,
                channels: $laravelChannels,
            ));
            foreach ($laravelChannels as $ch) {
                $dispatched[] = $ch;
            }
        }

        // 5. Handle SMS channel
        if (in_array('sms', $activeChannels, true) && ! empty($user->phone)) {
            if ($this->smsChannel->send($user->phone, $resolvedSms)) {
                $dispatched[] = 'sms';
            }
        }

        // 6. Handle WhatsApp channel
        if (in_array('whatsapp', $activeChannels, true) && ! empty($user->phone)) {
            $waContent = "*{$resolvedTitle}*\n{$resolvedMessage}";
            if ($this->whatsAppChannel->send($user->phone, $waContent, $data)) {
                $dispatched[] = 'whatsapp';
            }
        }

        // 7. Handle PWA Web Push channel for registered service-worker devices (§12)
        if ($shouldAttemptPush) {
            $pushSent = app(WebPushChannelInterface::class)->sendToUser(
                user: $user,
                title: $resolvedTitle,
                message: $resolvedMessage,
                url: $url,
                data: array_merge($data, ['event_type' => $eventType]),
            );
            if ($pushSent > 0) {
                $dispatched[] = 'push';
            }
        }

        Log::info('[NotificationService] Dispatched notification', [
            'user_id' => $user->id,
            'event_type' => $eventType,
            'dispatched_channels' => $dispatched,
        ]);

        return $dispatched;
    }

    /**
     * Dispatch notification to a collection of users.
     *
     * @param  iterable<User>  $users
     * @param  array<string, mixed>  $data
     * @param  list<string>|null  $overrideChannels
     */
    public function sendToUsers(
        iterable $users,
        string $eventType,
        string $title,
        string $message,
        array $data = [],
        ?string $url = null,
        ?array $overrideChannels = null
    ): void {
        foreach ($users as $user) {
            $this->send($user, $eventType, $title, $message, $data, $url, $overrideChannels);
        }
    }

    /**
     * Resolve distinct active users (students and/or linked guardians) enrolled in a class.
     *
     * @return Collection<int, User>
     */
    public function resolveClassRecipients(
        SchoolClass $schoolClass,
        bool $includeStudents = true,
        bool $includeGuardians = true,
        ?int $excludeUserId = null,
    ): Collection {
        $enrollments = Enrollment::withoutGlobalScope(InstitutionScope::class)
            ->with([
                'student' => static fn ($q) => $q->withoutGlobalScope(InstitutionScope::class),
                'student.user' => static fn ($q) => $q->withoutGlobalScope(InstitutionScope::class),
                'student.guardians.user' => static fn ($q) => $q->withoutGlobalScope(InstitutionScope::class),
            ])
            ->where('institution_id', $schoolClass->institution_id)
            ->where('class_id', $schoolClass->id)
            ->where('status', EnrollmentStatus::Active->value)
            ->get();

        /** @var Collection<int, User> $recipients */
        $recipients = collect();

        foreach ($enrollments as $enrollment) {
            $student = $enrollment->student;
            if ($student === null || $student->isSuspended() || $student->hasLeft()) {
                continue;
            }

            if ($includeStudents && $student->user !== null) {
                $user = $student->user;
                if (! $user->isSuspended() && ! $user->isDeactivated() && ($excludeUserId === null || (int) $user->id !== $excludeUserId)) {
                    $recipients->push($user);
                }
            }

            if ($includeGuardians) {
                foreach ($student->guardians as $guardian) {
                    $guardianUser = $guardian->user;
                    if ($guardianUser !== null && ! $guardianUser->isSuspended() && ! $guardianUser->isDeactivated()) {
                        if ($excludeUserId === null || (int) $guardianUser->id !== $excludeUserId) {
                            $recipients->push($guardianUser);
                        }
                    }
                }
            }
        }

        return $recipients->unique('id')->values();
    }

    /**
     * Notify active students and/or linked guardians in a class about a portal event (§12).
     *
     * @param  array<string, mixed>  $data
     */
    public function notifyClassRecipients(
        SchoolClass $schoolClass,
        string $eventType,
        string $title,
        string $message,
        array $data = [],
        ?string $url = null,
        bool $includeStudents = true,
        bool $includeGuardians = true,
        ?int $excludeUserId = null,
    ): int {
        $recipients = $this->resolveClassRecipients(
            schoolClass: $schoolClass,
            includeStudents: $includeStudents,
            includeGuardians: $includeGuardians,
            excludeUserId: $excludeUserId,
        );

        if ($recipients->isEmpty()) {
            return 0;
        }

        $this->sendToUsers(
            users: $recipients,
            eventType: $eventType,
            title: $title,
            message: $message,
            data: $data,
            url: $url,
        );

        return $recipients->count();
    }

    /**
     * Get list of standard event types supported by the portal.
     *
     * @return array<string, string>
     */
    public function getAvailableEventTypes(): array
    {
        return [
            'account_approved' => __('Account approval status'),
            'account_rejected' => __('Account rejection notice'),
            'activity_material' => __('New learning activity or material'),
            'deadline_reminder' => __('Approaching or extended deadlines'),
            'submission_reviewed' => __('Submission feedback & grades'),
            'payment_approved' => __('Fee payment approval & receipt'),
            'payment_rejected' => __('Fee payment rejection notice'),
            'fee_due' => __('Monthly fee due reminders'),
            'class_rescheduled' => __('Class reschedule or cancellation'),
            'absence_alert' => __('Immediate student absence alerts'),
            'chat_message' => __('Direct chat messages'),
            'announcement' => __('Institution & class announcements'),
        ];
    }
}
