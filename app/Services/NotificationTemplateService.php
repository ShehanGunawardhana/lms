<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\RoleName;
use App\Models\Institution;
use App\Models\NotificationTemplate;
use App\Models\User;
use App\Support\Scopes\InstitutionScope;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;

class NotificationTemplateService
{
    public const SUPPORTED_LOCALES = ['en', 'si', 'ta'];

    public static function templateCacheKey(int $institutionId, string $eventType, string $locale): string
    {
        return "portal:notification_template:{$institutionId}:{$eventType}:{$locale}";
    }

    public static function flushTemplateCache(int $institutionId, string $eventType, string $locale): void
    {
        Cache::forget(self::templateCacheKey($institutionId, $eventType, $locale));
    }

    /**
     * Return built-in default template metadata and placeholders for every §12 event.
     *
     * @return array<string, array{
     *     label: string,
     *     subject_template: string,
     *     body_template: string,
     *     sms_template: string,
     *     placeholders: list<string>
     * }>
     */
    public function getDefaultDefinitions(): array
    {
        $common = ['user_name', 'institution_name', 'title', 'message'];

        return [
            'account_approved' => [
                'label' => __('Account Approval Notice'),
                'subject_template' => '{{title}} — {{institution_name}}',
                'body_template' => "Hello {{user_name}},\n\n{{message}}",
                'sms_template' => '{{institution_name}}: {{title}} - {{message}}',
                'placeholders' => $common,
            ],
            'account_rejected' => [
                'label' => __('Account Rejection Notice'),
                'subject_template' => '{{title}} — {{institution_name}}',
                'body_template' => "Hello {{user_name}},\n\n{{message}}",
                'sms_template' => '{{institution_name}}: {{title}} - {{message}}',
                'placeholders' => $common,
            ],
            'activity_material' => [
                'label' => __('New Activity, Assignment, Quiz, or Material'),
                'subject_template' => '{{title}}',
                'body_template' => "Hello {{user_name}},\n\n{{message}}",
                'sms_template' => '{{institution_name}}: {{title}} - {{message}}',
                'placeholders' => array_merge($common, ['class_id', 'material_id', 'activity_id', 'assignment_id', 'quiz_id']),
            ],
            'activity_submission' => [
                'label' => __('Activity Submission Confirmation'),
                'subject_template' => '{{title}}',
                'body_template' => "Hello {{user_name}},\n\n{{message}}",
                'sms_template' => '{{title}}: {{message}}',
                'placeholders' => array_merge($common, ['activity_id', 'student_id']),
            ],
            'deadline_reminder' => [
                'label' => __('Approaching Deadline Reminder'),
                'subject_template' => '{{title}}',
                'body_template' => "Hello {{user_name}},\n\n{{message}}",
                'sms_template' => '{{institution_name}} Reminder: {{message}}',
                'placeholders' => array_merge($common, ['deadline', 'assignment_id', 'activity_id']),
            ],
            'deadline_extended' => [
                'label' => __('Deadline Extended Notice'),
                'subject_template' => '{{title}}',
                'body_template' => "Hello {{user_name}},\n\n{{message}}\nReason: {{reason}}",
                'sms_template' => '{{institution_name}}: {{title}} ({{extended_deadline}})',
                'placeholders' => array_merge($common, ['extended_deadline', 'reason']),
            ],
            'submission_reviewed' => [
                'label' => __('Submission Graded / Reviewed'),
                'subject_template' => '{{title}}',
                'body_template' => "Hello {{user_name}},\n\n{{message}}",
                'sms_template' => '{{institution_name}}: {{title}} - {{message}}',
                'placeholders' => array_merge($common, ['score', 'percentage']),
            ],
            'submission_returned' => [
                'label' => __('Submission Returned for Revision'),
                'subject_template' => '{{title}}',
                'body_template' => "Hello {{user_name}},\n\n{{message}}",
                'sms_template' => '{{institution_name}}: {{title}} - {{message}}',
                'placeholders' => $common,
            ],
            'payment_approved' => [
                'label' => __('Payment Slip Approved & Receipt'),
                'subject_template' => '{{title}}',
                'body_template' => "Hello {{user_name}},\n\n{{message}}",
                'sms_template' => '{{institution_name}}: {{message}}',
                'placeholders' => array_merge($common, ['payment_id', 'month']),
            ],
            'payment_rejected' => [
                'label' => __('Payment Slip Rejected'),
                'subject_template' => '{{title}}',
                'body_template' => "Hello {{user_name}},\n\n{{message}}",
                'sms_template' => '{{institution_name}}: {{message}}',
                'placeholders' => array_merge($common, ['payment_id', 'month']),
            ],
            'fee_due' => [
                'label' => __('Monthly Fee Due Reminder'),
                'subject_template' => '{{title}}',
                'body_template' => "Hello {{user_name}},\n\n{{message}}",
                'sms_template' => '{{institution_name}} Fee Notice: {{message}}',
                'placeholders' => array_merge($common, ['month']),
            ],
            'class_rescheduled' => [
                'label' => __('Class Cancelled or Rescheduled'),
                'subject_template' => '{{title}}',
                'body_template' => "Hello {{user_name}},\n\n{{message}}",
                'sms_template' => '{{institution_name}}: {{message}}',
                'placeholders' => array_merge($common, ['class_id', 'session_id']),
            ],
            'absence_alert' => [
                'label' => __('Student Absence Alert'),
                'subject_template' => '{{title}}',
                'body_template' => "Hello {{user_name}},\n\n{{message}}",
                'sms_template' => '{{institution_name}} Absence Alert: {{message}}',
                'placeholders' => array_merge($common, ['student_id', 'session_id']),
            ],
            'chat_message' => [
                'label' => __('New Private Chat Message'),
                'subject_template' => '{{title}}',
                'body_template' => '{{message}}',
                'sms_template' => '{{title}}: {{message}}',
                'placeholders' => array_merge($common, ['thread_id', 'sender_id']),
            ],
            'announcement' => [
                'label' => __('Institution / Class / Group Announcement'),
                'subject_template' => '{{title}}',
                'body_template' => '{{message}}',
                'sms_template' => '{{institution_name}}: {{title}} - {{message}}',
                'placeholders' => array_merge($common, ['announcement_id', 'scope']),
            ],
        ];
    }

    /**
     * Render title, body, and SMS strings using an active institution/locale override if configured.
     *
     * @param  array<string, mixed>  $data
     * @return array{title: string, message: string, sms: string, template_used: bool}
     */
    public function renderForUser(
        User $user,
        string $eventType,
        string $defaultTitle,
        string $defaultMessage,
        array $data = [],
    ): array {
        $institutionId = $user->institution_id ?? current_institution_id();
        $templateData = null;

        if ($institutionId !== null) {
            $preferredLocale = in_array($user->locale, self::SUPPORTED_LOCALES, true)
                ? $user->locale
                : (string) config('portal.locale.default', 'en');

            $templateData = $this->resolveCachedActiveTemplate((int) $institutionId, $eventType, $preferredLocale);

            if ($templateData === null && $preferredLocale !== 'en') {
                $templateData = $this->resolveCachedActiveTemplate((int) $institutionId, $eventType, 'en');
            }
        }

        if ($templateData === null) {
            return [
                'title' => $defaultTitle,
                'message' => $defaultMessage,
                'sms' => "{$defaultTitle}: {$defaultMessage}",
                'template_used' => false,
            ];
        }

        $institutionName = Cache::remember(
            Institution::nameCacheKey((int) $institutionId),
            3600,
            static fn (): string => (string) (Institution::query()->where('id', (int) $institutionId)->value('name') ?? config('app.name', 'EduPortal'))
        );

        $vars = $this->buildPlaceholderMap(
            userName: $user->name,
            institutionName: $institutionName !== '' ? $institutionName : (string) config('app.name', 'EduPortal'),
            title: $defaultTitle,
            message: $defaultMessage,
            data: $data,
        );

        $renderedTitle = trim($this->interpolate($templateData['subject_template'], $vars));
        $renderedMessage = trim($this->interpolate($templateData['body_template'], $vars));
        $renderedSms = trim($templateData['sms_template'] !== null && trim($templateData['sms_template']) !== ''
            ? $this->interpolate($templateData['sms_template'], $vars)
            : "{$renderedTitle}: {$renderedMessage}");

        return [
            'title' => $renderedTitle !== '' ? $renderedTitle : $defaultTitle,
            'message' => $renderedMessage !== '' ? $renderedMessage : $defaultMessage,
            'sms' => $renderedSms !== '' ? $renderedSms : "{$defaultTitle}: {$defaultMessage}",
            'template_used' => true,
        ];
    }

    /**
     * @return array{subject_template: string, body_template: string, sms_template: ?string}|null
     */
    private function resolveCachedActiveTemplate(int $institutionId, string $eventType, string $locale): ?array
    {
        /** @var array{found: bool, subject_template?: string, body_template?: string, sms_template?: ?string} $cached */
        $cached = Cache::remember(
            self::templateCacheKey($institutionId, $eventType, $locale),
            1800,
            static function () use ($institutionId, $eventType, $locale): array {
                $template = NotificationTemplate::withoutGlobalScope(InstitutionScope::class)
                    ->where('institution_id', $institutionId)
                    ->where('event_type', $eventType)
                    ->where('locale', $locale)
                    ->where('is_active', true)
                    ->first(['subject_template', 'body_template', 'sms_template']);

                if ($template === null) {
                    return ['found' => false];
                }

                return [
                    'found' => true,
                    'subject_template' => $template->subject_template,
                    'body_template' => $template->body_template,
                    'sms_template' => $template->sms_template,
                ];
            }
        );

        if (! $cached['found']) {
            return null;
        }

        return [
            'subject_template' => (string) ($cached['subject_template'] ?? ''),
            'body_template' => (string) ($cached['body_template'] ?? ''),
            'sms_template' => $cached['sms_template'] ?? null,
        ];
    }

    /**
     * Save or update a notification template override for an institution & locale (§13).
     *
     * @throws AuthorizationException
     * @throws InvalidArgumentException
     */
    public function saveTemplate(
        User $actor,
        int $institutionId,
        string $eventType,
        string $locale,
        string $subjectTemplate,
        string $bodyTemplate,
        ?string $smsTemplate = null,
        bool $isActive = true,
    ): NotificationTemplate {
        $this->authorizeEditor($actor, $institutionId);

        $definitions = $this->getDefaultDefinitions();
        if (! array_key_exists($eventType, $definitions)) {
            throw new InvalidArgumentException(__('Unknown notification event type.'));
        }

        if (! in_array($locale, self::SUPPORTED_LOCALES, true)) {
            throw new InvalidArgumentException(__('Unsupported template locale.'));
        }

        $cleanSubject = trim($subjectTemplate);
        $cleanBody = trim($bodyTemplate);
        $cleanSms = $smsTemplate !== null && trim($smsTemplate) !== '' ? trim($smsTemplate) : null;

        if ($cleanSubject === '' || $cleanBody === '') {
            throw new InvalidArgumentException(__('Subject and body templates cannot be empty.'));
        }

        /** @var NotificationTemplate $template */
        $template = NotificationTemplate::withoutGlobalScope(InstitutionScope::class)->updateOrCreate(
            [
                'institution_id' => $institutionId,
                'event_type' => $eventType,
                'locale' => $locale,
            ],
            [
                'subject_template' => $cleanSubject,
                'body_template' => $cleanBody,
                'sms_template' => $cleanSms,
                'is_active' => $isActive,
                'updated_by' => $actor->id,
            ],
        );

        audit(
            'notification_template.updated',
            "Updated notification template '{$eventType}' ({$locale})",
            $template,
            [
                'institution_id' => $institutionId,
                'event_type' => $eventType,
                'locale' => $locale,
                'is_active' => $isActive,
            ],
            $actor,
        );

        return $template;
    }

    /**
     * Remove a custom override so the institution reverts to system defaults.
     *
     * @throws AuthorizationException
     */
    public function resetTemplate(User $actor, int $institutionId, string $eventType, string $locale): bool
    {
        $this->authorizeEditor($actor, $institutionId);

        $existing = NotificationTemplate::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $institutionId)
            ->where('event_type', $eventType)
            ->where('locale', $locale)
            ->first();

        if ($existing === null) {
            return false;
        }

        $existing->delete();

        audit(
            'notification_template.reset',
            "Reset notification template '{$eventType}' ({$locale}) to system default",
            $actor,
            [
                'institution_id' => $institutionId,
                'event_type' => $eventType,
                'locale' => $locale,
            ],
            $actor,
        );

        return true;
    }

    /**
     * Render a live preview for the admin template editor using sample data.
     *
     * @return array{subject: string, body: string, sms: string}
     */
    public function previewTemplate(
        string $subjectTemplate,
        string $bodyTemplate,
        ?string $smsTemplate,
        string $institutionName,
    ): array {
        $vars = $this->buildPlaceholderMap(
            userName: 'Ada Lovelace',
            institutionName: $institutionName,
            title: 'Sample Portal Update',
            message: 'Your physics practical starts at 09:00 AM in Lab B.',
            data: [
                'class_id' => 12,
                'month' => '2026-12-01',
                'extended_deadline' => 'Friday, Dec 11 at 5:00 PM',
                'reason' => 'School holiday adjustment',
                'score' => '9.0',
                'percentage' => '90.0',
                'scope' => 'class',
            ],
        );

        $subject = $this->interpolate($subjectTemplate, $vars);
        $body = $this->interpolate($bodyTemplate, $vars);
        $sms = $smsTemplate !== null && trim($smsTemplate) !== ''
            ? $this->interpolate($smsTemplate, $vars)
            : "{$subject}: {$body}";

        return [
            'subject' => $subject,
            'body' => $body,
            'sms' => $sms,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, string>
     */
    private function buildPlaceholderMap(
        string $userName,
        string $institutionName,
        string $title,
        string $message,
        array $data,
    ): array {
        $map = [
            '{{user_name}}' => $userName,
            '{{institution_name}}' => $institutionName,
            '{{title}}' => $title,
            '{{message}}' => $message,
        ];

        foreach ($data as $key => $value) {
            if (is_scalar($value)) {
                $map['{{'.$key.'}}'] = (string) $value;
            }
        }

        return $map;
    }

    /**
     * @param  array<string, string>  $vars
     */
    private function interpolate(string $template, array $vars): string
    {
        return strtr($template, $vars);
    }

    /**
     * @throws AuthorizationException
     */
    private function authorizeEditor(User $actor, int $institutionId): void
    {
        if ($actor->isSuspended() || $actor->isDeactivated()) {
            throw new AuthorizationException(__('Your account is not active.'));
        }

        $isSuperAdmin = $actor->hasRole(RoleName::SuperAdmin->value);
        $sameInstitution = (int) $actor->institution_id === $institutionId;
        $hasAccess = $isSuperAdmin || ($sameInstitution && ($actor->hasRole(RoleName::Admin->value) || $actor->can('settings.manage')));

        if (! $hasAccess) {
            throw new AuthorizationException(__('You do not have permission to edit notification templates.'));
        }
    }
}
