<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Enums\RoleName;
use App\Exceptions\FileUploadException;
use App\Models\Institution;
use App\Models\Setting;
use App\Models\User;
use App\Services\FileService;
use App\Services\InstitutionContext;
use App\Services\SettingsService;
use DateTimeZone;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Layout('layouts.app')]
class PortalSettingsManager extends Component
{
    use WithFileUploads;

    private const FORBIDDEN_EXTENSIONS = [
        'php', 'phtml', 'phar', 'exe', 'bat', 'cmd', 'sh', 'bash',
        'ps1', 'js', 'mjs', 'vbs', 'dll', 'so', 'svg', 'html', 'htm',
    ];

    public string $activeTab = 'general';

    // Institution branding & localization
    public string $institutionName = '';

    public string $institutionAddress = '';

    public string $institutionPhone = '';

    public mixed $logoUpload = null;

    public string $localeDefault = 'en';

    public string $timezone = 'UTC';

    // Modules
    public bool $modulesNursery = true;

    public bool $modulesInstitute = true;

    // Students & Submissions & Quizzes
    public string $studentIdFormat = 'INS-{YY}-{SEQ5}';

    public bool $submissionsAllowLate = true;

    public bool $submissionsLockAfterReview = true;

    public bool $quizLiveRequireCheckin = true;

    // Attendance
    public int $attendanceWindowBeforeMin = 30;

    public int $attendanceWindowAfterMin = 30;

    public int $attendanceLateAfterMin = 15;

    public bool $attendanceBlockIfUnpaid = false;

    public int $attendanceScanRateLimitPerMin = 120;

    // Fees & Printing
    public int $feesGraceDays = 7;

    public int $feesReminderDaysBefore = 3;

    public int $printingMaxPerMaterialPerMonth = 1;

    // Uploads (§10, §19)
    public int $uploadsMaxSizeMb = 50;

    public int $uploadsChunkSizeMb = 2;

    public string $uploadsAllowedTypesInput = 'mp4,mov,webm,pdf,jpg,png,zip';

    public int $uploadsZipMaxEntries = 200;

    public int $uploadsZipMaxUncompressedMb = 200;

    // Chat & Notifications (§11, §12, §19)
    public bool $chatEnabled = true;

    public string $chatHours = '';

    public int $chatRetentionDays = 365;

    /** @var list<string> */
    public array $notificationsChannels = ['mail', 'database'];

    public string $statusMessage = '';

    public string $errorMessage = '';

    public function mount(SettingsService $settingsService): void
    {
        $user = $this->requireManager();
        $institution = $this->resolveInstitution($user);
        $this->loadFromContext($institution, $settingsService);
    }

    public function switchTab(string $tab): void
    {
        if (in_array($tab, ['general', 'academics', 'attendance', 'finance', 'uploads', 'communication'], true)) {
            $this->activeTab = $tab;
        }
    }

    public function save(SettingsService $settingsService, FileService $fileService, InstitutionContext $context): void
    {
        $this->errorMessage = '';
        $this->statusMessage = '';

        $user = $this->requireManager();
        $institution = $this->resolveInstitution($user);
        $context->set($institution);

        $this->validate([
            'institutionName' => ['required', 'string', 'min:2', 'max:150'],
            'institutionAddress' => ['nullable', 'string', 'max:255'],
            'institutionPhone' => ['nullable', 'string', 'max:40'],
            'logoUpload' => ['nullable', 'file', 'max:5120'],
            'localeDefault' => ['required', 'string', 'in:en,si,ta'],
            'timezone' => ['required', 'string', 'timezone:all'],
            'modulesNursery' => ['boolean'],
            'modulesInstitute' => ['boolean'],
            'studentIdFormat' => ['required', 'string', 'max:64'],
            'submissionsAllowLate' => ['boolean'],
            'submissionsLockAfterReview' => ['boolean'],
            'quizLiveRequireCheckin' => ['boolean'],
            'attendanceWindowBeforeMin' => ['required', 'integer', 'min:0', 'max:240'],
            'attendanceWindowAfterMin' => ['required', 'integer', 'min:0', 'max:240'],
            'attendanceLateAfterMin' => ['required', 'integer', 'min:0', 'max:240'],
            'attendanceBlockIfUnpaid' => ['boolean'],
            'attendanceScanRateLimitPerMin' => ['required', 'integer', 'min:10', 'max:2000'],
            'feesGraceDays' => ['required', 'integer', 'min:0', 'max:31'],
            'feesReminderDaysBefore' => ['required', 'integer', 'min:0', 'max:31'],
            'printingMaxPerMaterialPerMonth' => ['required', 'integer', 'min:1', 'max:100'],
            'uploadsMaxSizeMb' => ['required', 'integer', 'min:1', 'max:50'],
            'uploadsChunkSizeMb' => ['required', 'integer', 'min:1', 'max:10', 'lte:uploadsMaxSizeMb'],
            'uploadsAllowedTypesInput' => ['required', 'string', 'max:255'],
            'uploadsZipMaxEntries' => ['required', 'integer', 'min:1', 'max:5000'],
            'uploadsZipMaxUncompressedMb' => ['required', 'integer', 'min:1', 'max:1024'],
            'chatEnabled' => ['boolean'],
            'chatHours' => ['nullable', 'string', 'max:64'],
            'chatRetentionDays' => ['required', 'integer', 'min:0', 'max:3650'],
            'notificationsChannels' => ['required', 'array', 'min:1'],
            'notificationsChannels.*' => ['string', 'in:mail,database,sms,whatsapp,push'],
        ]);

        if (! $this->modulesNursery && ! $this->modulesInstitute) {
            $this->addError('modulesNursery', __('At least one portal module (Nursery or Institute) must remain enabled.'));

            return;
        }

        $cleanIdFormat = trim($this->studentIdFormat);
        if (preg_match('/\{SEQ\d*\}/', $cleanIdFormat) !== 1) {
            $this->addError('studentIdFormat', __('Student ID pattern must include a sequence token such as {SEQ5}.'));

            return;
        }

        $parsedExtensions = array_values(array_unique(array_filter(
            array_map(static fn (string $ext): string => strtolower(ltrim(trim($ext), '.')), explode(',', $this->uploadsAllowedTypesInput)),
            static fn (string $ext): bool => $ext !== '',
        )));

        if ($parsedExtensions === []) {
            $this->addError('uploadsAllowedTypesInput', __('Specify at least one allowed file extension.'));

            return;
        }

        foreach ($parsedExtensions as $ext) {
            if (in_array($ext, self::FORBIDDEN_EXTENSIONS, true) || preg_match('/^[a-z0-9]{1,10}$/', $ext) !== 1) {
                $this->addError('uploadsAllowedTypesInput', __('Unsupported or unsafe file extension: :ext', ['ext' => $ext]));

                return;
            }
        }

        $cleanChatHours = trim($this->chatHours);
        if ($cleanChatHours !== '' && strtolower($cleanChatHours) !== 'null') {
            if (preg_match('/^([01]\d|2[0-3]):([0-5]\d)\s*[-–]\s*([01]\d|2[0-3]):([0-5]\d)$/', $cleanChatHours, $matches) !== 1) {
                $this->addError('chatHours', __('Chat hours must use 24-hour HH:MM-HH:MM format (for example, 08:00-17:00) or be left blank.'));

                return;
            }

            if ("{$matches[1]}:{$matches[2]}" === "{$matches[3]}:{$matches[4]}") {
                $this->addError('chatHours', __('Chat availability start and end times cannot be identical.'));

                return;
            }

            $cleanChatHours = "{$matches[1]}:{$matches[2]}-{$matches[3]}:{$matches[4]}";
        } else {
            $cleanChatHours = '';
        }

        $logoFileId = $institution->logo_file_id;
        if ($this->logoUpload !== null) {
            try {
                $asset = $fileService->store($this->logoUpload, 'branding', ['jpg', 'jpeg', 'png'], $user);
                $logoFileId = $asset->id;
            } catch (FileUploadException $e) {
                $this->addError('logoUpload', $e->getMessage());

                return;
            }
        }

        $institution->update([
            'name' => trim($this->institutionName),
            'timezone' => $this->timezone,
            'locale' => $this->localeDefault,
            'logo_file_id' => $logoFileId,
        ]);

        $settingsService->set('institution.address', trim($this->institutionAddress), 'string');
        $settingsService->set('institution.phone', trim($this->institutionPhone), 'string');

        $settingsService->set('modules.nursery', $this->modulesNursery, 'boolean');
        $settingsService->set('modules.institute', $this->modulesInstitute, 'boolean');
        $settingsService->set('student.id_format', $cleanIdFormat, 'string');
        $settingsService->set('attendance.window_before_min', $this->attendanceWindowBeforeMin, 'integer');
        $settingsService->set('attendance.window_after_min', $this->attendanceWindowAfterMin, 'integer');
        $settingsService->set('attendance.late_after_min', $this->attendanceLateAfterMin, 'integer');
        $settingsService->set('attendance.block_if_unpaid', $this->attendanceBlockIfUnpaid, 'boolean');
        $settingsService->set('attendance.scan_rate_limit_per_min', $this->attendanceScanRateLimitPerMin, 'integer');
        $settingsService->set('fees.grace_days', $this->feesGraceDays, 'integer');
        $settingsService->set('fees.reminder_days_before', $this->feesReminderDaysBefore, 'integer');
        $settingsService->set('printing.max_per_material_per_month', $this->printingMaxPerMaterialPerMonth, 'integer');
        $settingsService->set('uploads.max_size_mb', $this->uploadsMaxSizeMb, 'integer');
        $settingsService->set('uploads.chunk_size_mb', $this->uploadsChunkSizeMb, 'integer');
        $settingsService->set('uploads.allowed_types', $parsedExtensions, 'json');
        $settingsService->set('uploads.zip_max_entries', $this->uploadsZipMaxEntries, 'integer');
        $settingsService->set('uploads.zip_max_uncompressed_mb', $this->uploadsZipMaxUncompressedMb, 'integer');
        $settingsService->set('submissions.allow_late', $this->submissionsAllowLate, 'boolean');
        $settingsService->set('submissions.lock_after_review', $this->submissionsLockAfterReview, 'boolean');
        $settingsService->set('quiz.live.require_checkin', $this->quizLiveRequireCheckin, 'boolean');
        $settingsService->set('chat.enabled', $this->chatEnabled, 'boolean');

        if ($cleanChatHours === '') {
            Setting::query()
                ->where('institution_id', $institution->id)
                ->where('key', 'chat.hours')
                ->delete();
            SettingsService::flushCache((int) $institution->id);
        } else {
            $settingsService->set('chat.hours', $cleanChatHours, 'string');
        }

        $settingsService->set('chat.retention_days', $this->chatRetentionDays, 'integer');
        $settingsService->set('notifications.channels', $this->notificationsChannels, 'json');
        $settingsService->set('locale.default', $this->localeDefault, 'string');
        $settingsService->set('timezone', $this->timezone, 'string');

        $this->logoUpload = null;
        $this->uploadsAllowedTypesInput = implode(',', $parsedExtensions);
        $this->chatHours = $cleanChatHours;

        audit(
            'settings.updated',
            "Updated portal & institution settings for '{$institution->name}'",
            $institution,
            [
                'institution_id' => $institution->id,
                'timezone' => $this->timezone,
                'locale_default' => $this->localeDefault,
                'modules' => [
                    'nursery' => $this->modulesNursery,
                    'institute' => $this->modulesInstitute,
                ],
                'chat_enabled' => $this->chatEnabled,
            ],
            $user,
        );

        $this->statusMessage = __('Portal settings updated successfully.');
    }

    public function resetToDefaults(SettingsService $settingsService, InstitutionContext $context): void
    {
        $user = $this->requireManager();
        $institution = $this->resolveInstitution($user);
        $context->set($institution);

        $managedKeys = [
            'modules.nursery', 'modules.institute', 'student.id_format',
            'attendance.window_before_min', 'attendance.window_after_min', 'attendance.late_after_min',
            'attendance.block_if_unpaid', 'attendance.scan_rate_limit_per_min',
            'fees.grace_days', 'fees.reminder_days_before', 'printing.max_per_material_per_month',
            'uploads.max_size_mb', 'uploads.chunk_size_mb', 'uploads.allowed_types',
            'uploads.zip_max_entries', 'uploads.zip_max_uncompressed_mb',
            'submissions.allow_late', 'submissions.lock_after_review', 'quiz.live.require_checkin',
            'chat.enabled', 'chat.hours', 'chat.retention_days',
            'notifications.channels', 'locale.default', 'timezone',
        ];

        Setting::query()
            ->where('institution_id', $institution->id)
            ->whereIn('key', $managedKeys)
            ->delete();
        SettingsService::flushCache((int) $institution->id);

        $defaultTz = (string) config('portal.timezone', 'UTC');
        $defaultLocale = (string) config('portal.locale.default', 'en');
        $institution->update([
            'timezone' => $defaultTz,
            'locale' => $defaultLocale,
        ]);

        $this->loadFromContext($institution->fresh() ?? $institution, $settingsService);

        audit(
            'settings.reset',
            "Reset §19 portal settings to defaults for '{$institution->name}'",
            $institution,
            ['institution_id' => $institution->id],
            $user,
        );

        $this->statusMessage = __('All portal settings restored to defaults.');
    }

    public function render(): View
    {
        $user = $this->requireManager();
        $institution = $this->resolveInstitution($user);
        $institution->loadMissing('logo');

        return view('livewire.admin.portal-settings-manager', [
            'institution' => $institution,
            'timezones' => DateTimeZone::listIdentifiers(),
            'idPreview' => $this->previewStudentIdFormat($this->studentIdFormat),
        ])->layout('layouts.app', [
            'title' => __('Portal Settings'),
            'header' => __('Institution & Portal Settings (§19)'),
        ]);
    }

    private function loadFromContext(Institution $institution, SettingsService $settingsService): void
    {
        $this->institutionName = $institution->name;
        $this->institutionAddress = (string) $settingsService->get('institution.address', '');
        $this->institutionPhone = (string) $settingsService->get('institution.phone', '');

        $this->modulesNursery = (bool) $settingsService->get('modules.nursery', true);
        $this->modulesInstitute = (bool) $settingsService->get('modules.institute', true);
        $this->studentIdFormat = (string) $settingsService->get('student.id_format', 'INS-{YY}-{SEQ5}');

        $this->attendanceWindowBeforeMin = (int) $settingsService->get('attendance.window_before_min', 30);
        $this->attendanceWindowAfterMin = (int) $settingsService->get('attendance.window_after_min', 30);
        $this->attendanceLateAfterMin = (int) $settingsService->get('attendance.late_after_min', 15);
        $this->attendanceBlockIfUnpaid = (bool) $settingsService->get('attendance.block_if_unpaid', false);
        $this->attendanceScanRateLimitPerMin = (int) $settingsService->get('attendance.scan_rate_limit_per_min', 120);

        $this->feesGraceDays = (int) $settingsService->get('fees.grace_days', 7);
        $this->feesReminderDaysBefore = (int) $settingsService->get('fees.reminder_days_before', 3);
        $this->printingMaxPerMaterialPerMonth = (int) $settingsService->get('printing.max_per_material_per_month', 1);

        $this->uploadsMaxSizeMb = (int) $settingsService->get('uploads.max_size_mb', 50);
        $this->uploadsChunkSizeMb = (int) $settingsService->get('uploads.chunk_size_mb', 2);

        $rawAllowed = $settingsService->get('uploads.allowed_types', ['mp4', 'mov', 'webm', 'pdf', 'jpg', 'png', 'zip']);
        $allowedList = is_string($rawAllowed)
            ? array_filter(array_map('trim', explode(',', $rawAllowed)))
            : array_filter(array_map('strval', (array) $rawAllowed));
        $this->uploadsAllowedTypesInput = implode(',', $allowedList);

        $this->uploadsZipMaxEntries = (int) $settingsService->get('uploads.zip_max_entries', 200);
        $this->uploadsZipMaxUncompressedMb = (int) $settingsService->get('uploads.zip_max_uncompressed_mb', 200);

        $this->submissionsAllowLate = (bool) $settingsService->get('submissions.allow_late', true);
        $this->submissionsLockAfterReview = (bool) $settingsService->get('submissions.lock_after_review', true);
        $this->quizLiveRequireCheckin = (bool) $settingsService->get('quiz.live.require_checkin', true);

        $this->chatEnabled = (bool) $settingsService->get('chat.enabled', true);
        $rawHours = $settingsService->get('chat.hours');
        $this->chatHours = is_string($rawHours) ? $rawHours : '';
        $this->chatRetentionDays = (int) $settingsService->get('chat.retention_days', 365);

        $rawChannels = $settingsService->get('notifications.channels', ['mail', 'database']);
        $this->notificationsChannels = array_values(array_filter(
            is_string($rawChannels)
                ? array_map('trim', explode(',', $rawChannels))
                : array_map('strval', (array) $rawChannels),
        ));

        $this->localeDefault = (string) $settingsService->get('locale.default', $institution->locale ?: 'en');
        $this->timezone = (string) $settingsService->get('timezone', $institution->timezone ?: 'UTC');
    }

    private function previewStudentIdFormat(string $pattern): string
    {
        $year2 = now()->format('y');
        $year4 = now()->format('Y');

        $out = str_replace(['{YYYY}', '{YY}'], [$year4, $year2], $pattern);

        return (string) preg_replace_callback('/\{SEQ(\d*)\}/', static function (array $m): string {
            $pad = $m[1] !== '' ? max(1, min(10, (int) $m[1])) : 5;

            return str_pad('1', $pad, '0', STR_PAD_LEFT);
        }, $out);
    }

    private function requireManager(): User
    {
        /** @var User|null $user */
        $user = auth()->user();

        if ($user === null || $user->isSuspended() || $user->isDeactivated()) {
            abort(403, __('Unauthorized.'));
        }

        $allowed = $user->hasRole(RoleName::SuperAdmin->value)
            || $user->hasRole(RoleName::Admin->value)
            || $user->can('settings.manage');

        if (! $allowed) {
            abort(403, __('You do not have permission to manage portal settings.'));
        }

        return $user;
    }

    private function resolveInstitution(User $user): Institution
    {
        $institutionId = $user->hasRole(RoleName::SuperAdmin->value)
            ? (current_institution_id() ?? $user->institution_id)
            : $user->institution_id;

        if ($institutionId === null) {
            abort(403, __('No active institution found.'));
        }

        return Institution::query()->findOrFail((int) $institutionId);
    }
}
