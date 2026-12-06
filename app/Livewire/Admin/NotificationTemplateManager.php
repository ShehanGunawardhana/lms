<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Enums\RoleName;
use App\Models\Institution;
use App\Models\NotificationTemplate;
use App\Models\User;
use App\Services\NotificationTemplateService;
use App\Support\Scopes\InstitutionScope;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class NotificationTemplateManager extends Component
{
    public string $selectedLocale = 'en';

    public string $search = '';

    public bool $showEditModal = false;

    public string $editingEventType = '';

    public string $subjectTemplate = '';

    public string $bodyTemplate = '';

    public string $smsTemplate = '';

    public bool $isActive = true;

    public string $statusMessage = '';

    public string $errorMessage = '';

    public function mount(): void
    {
        $this->requireEditor();
    }

    public function editTemplate(string $eventType, NotificationTemplateService $service): void
    {
        $this->errorMessage = '';
        $this->statusMessage = '';

        $user = $this->requireEditor();
        $institutionId = $this->resolveInstitutionId($user);

        $definitions = $service->getDefaultDefinitions();
        if (! array_key_exists($eventType, $definitions)) {
            abort(404, __('Notification template not found.'));
        }

        $override = NotificationTemplate::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $institutionId)
            ->where('event_type', $eventType)
            ->where('locale', $this->selectedLocale)
            ->first();

        $default = $definitions[$eventType];

        $this->editingEventType = $eventType;
        $this->subjectTemplate = $override !== null ? $override->subject_template : $default['subject_template'];
        $this->bodyTemplate = $override !== null ? $override->body_template : $default['body_template'];
        $this->smsTemplate = $override !== null ? (string) ($override->sms_template ?? '') : $default['sms_template'];
        $this->isActive = $override !== null ? $override->is_active : true;
        $this->showEditModal = true;
    }

    public function closeEditModal(): void
    {
        $this->showEditModal = false;
        $this->editingEventType = '';
        $this->errorMessage = '';
    }

    public function saveTemplate(NotificationTemplateService $service): void
    {
        $this->errorMessage = '';
        $this->statusMessage = '';

        $user = $this->requireEditor();
        $institutionId = $this->resolveInstitutionId($user);

        $this->validate([
            'editingEventType' => ['required', 'string', 'max:64'],
            'selectedLocale' => ['required', 'in:en,si,ta'],
            'subjectTemplate' => ['required', 'string', 'max:255'],
            'bodyTemplate' => ['required', 'string', 'max:5000'],
            'smsTemplate' => ['nullable', 'string', 'max:320'],
        ]);

        try {
            $service->saveTemplate(
                actor: $user,
                institutionId: $institutionId,
                eventType: $this->editingEventType,
                locale: $this->selectedLocale,
                subjectTemplate: $this->subjectTemplate,
                bodyTemplate: $this->bodyTemplate,
                smsTemplate: $this->smsTemplate,
                isActive: $this->isActive,
            );
        } catch (AuthorizationException $e) {
            abort(403, $e->getMessage());
        } catch (InvalidArgumentException $e) {
            $this->errorMessage = $e->getMessage();

            return;
        }

        $this->showEditModal = false;
        $this->statusMessage = __('Notification template saved.');
    }

    public function resetToDefault(string $eventType, NotificationTemplateService $service): void
    {
        $this->errorMessage = '';
        $this->statusMessage = '';

        $user = $this->requireEditor();
        $institutionId = $this->resolveInstitutionId($user);

        try {
            $reset = $service->resetTemplate($user, $institutionId, $eventType, $this->selectedLocale);
        } catch (AuthorizationException $e) {
            abort(403, $e->getMessage());
        }

        $this->showEditModal = false;
        $this->statusMessage = $reset
            ? __('Template reset to system default.')
            : __('Template is already using the system default.');
    }

    public function render(NotificationTemplateService $service): View
    {
        $user = $this->requireEditor();
        $institutionId = $this->resolveInstitutionId($user);
        $institution = Institution::query()->find($institutionId);
        $institutionName = $institution !== null ? $institution->name : (string) config('app.name', 'EduPortal');

        $definitions = $service->getDefaultDefinitions();
        $overrides = NotificationTemplate::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $institutionId)
            ->where('locale', $this->selectedLocale)
            ->get()
            ->keyBy('event_type');

        $cleanSearch = strtolower(trim($this->search));
        $rows = [];

        foreach ($definitions as $eventKey => $def) {
            if ($cleanSearch !== ''
                && ! str_contains(strtolower($eventKey), $cleanSearch)
                && ! str_contains(strtolower($def['label']), $cleanSearch)) {
                continue;
            }

            /** @var NotificationTemplate|null $custom */
            $custom = $overrides->get($eventKey);
            $rows[] = [
                'event_type' => $eventKey,
                'label' => $def['label'],
                'subject_template' => $custom !== null ? $custom->subject_template : $def['subject_template'],
                'body_template' => $custom !== null ? $custom->body_template : $def['body_template'],
                'sms_template' => $custom !== null ? (string) ($custom->sms_template ?? '') : $def['sms_template'],
                'placeholders' => $def['placeholders'],
                'is_customized' => $custom !== null,
                'is_active' => $custom !== null ? $custom->is_active : true,
                'updated_at' => $custom?->updated_at,
            ];
        }

        $preview = $this->showEditModal
            ? $service->previewTemplate($this->subjectTemplate, $this->bodyTemplate, $this->smsTemplate, $institutionName)
            : null;

        $editingPlaceholders = $this->editingEventType !== '' && isset($definitions[$this->editingEventType])
            ? $definitions[$this->editingEventType]['placeholders']
            : [];

        return view('livewire.admin.notification-template-manager', [
            'rows' => $rows,
            'locales' => ['en' => 'English (en)', 'si' => 'Sinhala (si)', 'ta' => 'Tamil (ta)'],
            'preview' => $preview,
            'editingPlaceholders' => $editingPlaceholders,
            'editingLabel' => $definitions[$this->editingEventType]['label'] ?? $this->editingEventType,
        ])->layout('layouts.app', [
            'title' => __('Notification Templates'),
            'header' => __('Notification Templates (§13)'),
        ]);
    }

    private function requireEditor(): User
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
            abort(403, __('You do not have permission to manage notification templates.'));
        }

        return $user;
    }

    private function resolveInstitutionId(User $user): int
    {
        $resolved = current_institution_id() ?? $user->institution_id;
        if ($resolved === null) {
            abort(403, __('No active institution found.'));
        }

        return (int) $resolved;
    }
}
