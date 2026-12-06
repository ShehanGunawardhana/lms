<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\MaterialKind;
use App\Enums\MaterialVisibility;
use App\Enums\RoleName;
use App\Models\ClassSession;
use App\Models\LearningMaterial;
use App\Models\Quiz;
use App\Models\SchoolClass;
use App\Models\User;
use App\Support\Scopes\InstitutionScope;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class LearningMaterialService
{
    public function __construct(
        private FileService $fileService,
        private FeeCalculationService $feeCalculationService,
        private InstitutionContext $institutionContext,
    ) {}

    /**
     * Create a new lecture material item for a class, optional session, and canonical month (§7.6).
     *
     * @param  array{
     *     session_id?: int|null,
     *     title: string,
     *     description?: string|null,
     *     kind: string|MaterialKind,
     *     quiz_id?: int|null,
     *     url?: string|null,
     *     content?: string|null,
     *     visibility?: string|MaterialVisibility,
     *     is_printable?: bool,
     *     is_downloadable?: bool,
     *     month?: string|null,
     *     sort?: int|null
     * }  $data
     */
    public function create(
        User $actor,
        SchoolClass $schoolClass,
        array $data,
        UploadedFile|string|null $file = null,
    ): LearningMaterial {
        $this->guardClassActor($actor, $schoolClass);

        $institutionId = (int) $schoolClass->institution_id;
        $session = $this->resolveSessionForClass($schoolClass, isset($data['session_id']) && $data['session_id'] ? (int) $data['session_id'] : null);

        $title = trim((string) $data['title']);
        if ($title === '') {
            throw new InvalidArgumentException(__('Material title is required.'));
        }

        $kind = $data['kind'] instanceof MaterialKind
            ? $data['kind']
            : MaterialKind::from((string) $data['kind']);

        $visibility = isset($data['visibility'])
            ? ($data['visibility'] instanceof MaterialVisibility ? $data['visibility'] : MaterialVisibility::from((string) $data['visibility']))
            : MaterialVisibility::PaidOnly;

        $tz = $this->feeCalculationService->resolveInstitutionTimezone($institutionId);
        $rawMonth = isset($data['month']) && trim((string) $data['month']) !== ''
            ? trim((string) $data['month'])
            : ($session !== null ? $session->date->toDateString() : now($tz)->toDateString());
        $monthKey = $this->feeCalculationService->normalizeMonth($rawMonth, $tz)->toDateString();

        $url = isset($data['url']) && trim((string) $data['url']) !== '' ? trim((string) $data['url']) : null;
        $content = isset($data['content']) && trim((string) $data['content']) !== '' ? trim((string) $data['content']) : null;

        if ($kind === MaterialKind::File && $file === null) {
            throw new InvalidArgumentException(__('A file upload is required when material kind is File.'));
        }

        if ($kind === MaterialKind::Link && ($url === null || filter_var($url, FILTER_VALIDATE_URL) === false)) {
            throw new InvalidArgumentException(__('A valid URL is required when material kind is Link.'));
        }

        if ($kind === MaterialKind::Note && $content === null) {
            throw new InvalidArgumentException(__('Lecture note content is required when material kind is Note.'));
        }

        $quiz = $kind === MaterialKind::Paper
            ? $this->resolveQuizForClass($schoolClass, isset($data['quiz_id']) && $data['quiz_id'] ? (int) $data['quiz_id'] : null)
            : null;

        $isPrintable = (bool) ($data['is_printable'] ?? false);
        $isDownloadable = (bool) ($data['is_downloadable'] ?? true);

        $sort = isset($data['sort'])
            ? max(0, (int) $data['sort'])
            : ((int) LearningMaterial::withoutGlobalScope(InstitutionScope::class)
                ->where('institution_id', $institutionId)
                ->where('class_id', $schoolClass->id)
                ->whereDate('month', $monthKey)
                ->max('sort') + 1);

        $materialableType = $session !== null ? ClassSession::class : SchoolClass::class;
        $materialableId = $session !== null ? $session->id : $schoolClass->id;

        $previousInstitution = $this->institutionContext->get();
        if ($previousInstitution === null || (int) $previousInstitution->id !== $institutionId) {
            if ($schoolClass->institution !== null) {
                $this->institutionContext->set($schoolClass->institution);
            }
        }

        try {
            /** @var LearningMaterial $material */
            $material = DB::transaction(function () use (
                $institutionId,
                $schoolClass,
                $session,
                $materialableType,
                $materialableId,
                $title,
                $data,
                $kind,
                $file,
                $quiz,
                $url,
                $content,
                $visibility,
                $isPrintable,
                $isDownloadable,
                $monthKey,
                $sort,
                $actor,
            ): LearningMaterial {
                $fileId = null;
                if ($kind === MaterialKind::File) {
                    /** @var UploadedFile|string $upload */
                    $upload = $file;
                    $fileAsset = $this->fileService->store(
                        file: $upload,
                        purpose: 'material',
                        allowedTypes: ['pdf', 'mp4', 'mov', 'webm', 'mp3', 'wav', 'ogg', 'm4a', 'jpg', 'jpeg', 'png', 'zip'],
                        uploader: $actor,
                    );
                    $fileId = $fileAsset->id;
                }

                $created = LearningMaterial::create([
                    'institution_id' => $institutionId,
                    'class_id' => $schoolClass->id,
                    'session_id' => $session?->id,
                    'materialable_type' => $materialableType,
                    'materialable_id' => $materialableId,
                    'title' => $title,
                    'description' => isset($data['description']) && trim((string) $data['description']) !== ''
                        ? trim((string) $data['description'])
                        : null,
                    'kind' => $kind,
                    'file_id' => $fileId,
                    'quiz_id' => $quiz?->id,
                    'url' => $kind === MaterialKind::Link ? $url : null,
                    'content' => $kind === MaterialKind::Note ? $content : null,
                    'visibility' => $visibility,
                    'is_printable' => $isPrintable,
                    'is_downloadable' => $isDownloadable,
                    'month' => $monthKey,
                    'sort' => $sort,
                    'created_by' => $actor->id,
                ]);

                audit(
                    'material.created',
                    "Published lecture material '{$created->title}' ({$kind->shortLabel()}) for {$schoolClass->title} ({$monthKey})",
                    $created,
                    [
                        'class_id' => $schoolClass->id,
                        'session_id' => $session?->id,
                        'kind' => $kind->value,
                        'quiz_id' => $quiz?->id,
                        'visibility' => $visibility->value,
                        'is_printable' => $isPrintable,
                        'is_downloadable' => $isDownloadable,
                        'month' => $monthKey,
                    ],
                    $actor,
                );

                return $created;
            });
        } finally {
            if ($previousInstitution !== null) {
                $this->institutionContext->set($previousInstitution);
            }
        }

        $createdMaterial = $material->fresh(['schoolClass', 'session', 'file', 'quiz', 'createdBy']) ?? $material;

        try {
            app(NotificationService::class)->notifyClassRecipients(
                schoolClass: $schoolClass,
                eventType: 'activity_material',
                title: __('📚 New Lecture Material: :title', ['title' => $createdMaterial->title]),
                message: __('New :kind material ":title" was published for :class.', [
                    'kind' => $kind->shortLabel(),
                    'title' => $createdMaterial->title,
                    'class' => $schoolClass->title,
                ]),
                data: [
                    'material_id' => $createdMaterial->id,
                    'class_id' => $schoolClass->id,
                    'session_id' => $session?->id,
                    'kind' => $kind->value,
                ],
                url: route('student.materials.index', ['class_id' => $schoolClass->id]),
                includeStudents: true,
                includeGuardians: true,
                excludeUserId: $actor->id,
            );
        } catch (\Throwable) {
            // Do not fail material persistence if downstream notification delivery errors
        }

        return $createdMaterial;
    }

    /**
     * Update an existing lecture material item, its attachment/link/notes, or access flags (§7.6).
     *
     * @param  array{
     *     class_id?: int,
     *     session_id?: int|null,
     *     title?: string,
     *     description?: string|null,
     *     kind?: string|MaterialKind,
     *     quiz_id?: int|null,
     *     url?: string|null,
     *     content?: string|null,
     *     visibility?: string|MaterialVisibility,
     *     is_printable?: bool,
     *     is_downloadable?: bool,
     *     month?: string|null,
     *     sort?: int
     * }  $data
     */
    public function update(
        LearningMaterial $material,
        User $actor,
        array $data,
        UploadedFile|string|null $newFile = null,
    ): LearningMaterial {
        $material->loadMissing('schoolClass');
        $schoolClass = $material->schoolClass;
        if ($schoolClass === null) {
            throw new InvalidArgumentException(__('Material is missing its parent class.'));
        }

        if (isset($data['class_id']) && (int) $data['class_id'] !== (int) $schoolClass->id) {
            $schoolClass = SchoolClass::withoutGlobalScope(InstitutionScope::class)
                ->where('institution_id', $material->institution_id)
                ->findOrFail((int) $data['class_id']);
        }

        $this->guardClassActor($actor, $schoolClass);

        $institutionId = (int) $material->institution_id;
        $sessionId = array_key_exists('session_id', $data)
            ? ($data['session_id'] ? (int) $data['session_id'] : null)
            : $material->session_id;
        $session = $this->resolveSessionForClass($schoolClass, $sessionId);

        $title = isset($data['title']) ? trim((string) $data['title']) : $material->title;
        if ($title === '') {
            throw new InvalidArgumentException(__('Material title is required.'));
        }

        $kind = isset($data['kind'])
            ? ($data['kind'] instanceof MaterialKind ? $data['kind'] : MaterialKind::from((string) $data['kind']))
            : $material->kind;

        $visibility = isset($data['visibility'])
            ? ($data['visibility'] instanceof MaterialVisibility ? $data['visibility'] : MaterialVisibility::from((string) $data['visibility']))
            : $material->visibility;

        $tz = $this->feeCalculationService->resolveInstitutionTimezone($institutionId);
        $rawMonth = array_key_exists('month', $data) && $data['month'] !== null && trim((string) $data['month']) !== ''
            ? trim((string) $data['month'])
            : ($session !== null ? $session->date->toDateString() : $material->month->toDateString());
        $monthKey = $this->feeCalculationService->normalizeMonth($rawMonth, $tz)->toDateString();

        $url = array_key_exists('url', $data)
            ? ($data['url'] !== null && trim((string) $data['url']) !== '' ? trim((string) $data['url']) : null)
            : $material->url;
        $content = array_key_exists('content', $data)
            ? ($data['content'] !== null && trim((string) $data['content']) !== '' ? trim((string) $data['content']) : null)
            : $material->content;

        if ($kind === MaterialKind::File && $newFile === null && $material->file_id === null) {
            throw new InvalidArgumentException(__('A file upload is required when material kind is File.'));
        }

        if ($kind === MaterialKind::Link && ($url === null || filter_var($url, FILTER_VALIDATE_URL) === false)) {
            throw new InvalidArgumentException(__('A valid URL is required when material kind is Link.'));
        }

        if ($kind === MaterialKind::Note && $content === null) {
            throw new InvalidArgumentException(__('Lecture note content is required when material kind is Note.'));
        }

        $quizIdInput = array_key_exists('quiz_id', $data)
            ? ($data['quiz_id'] ? (int) $data['quiz_id'] : null)
            : $material->quiz_id;
        $quiz = $kind === MaterialKind::Paper
            ? $this->resolveQuizForClass($schoolClass, $quizIdInput)
            : null;

        $previousInstitution = $this->institutionContext->get();
        if ($previousInstitution === null || (int) $previousInstitution->id !== $institutionId) {
            if ($schoolClass->institution !== null) {
                $this->institutionContext->set($schoolClass->institution);
            }
        }

        try {
            DB::transaction(function () use (
                $material,
                $schoolClass,
                $session,
                $title,
                $data,
                $kind,
                $newFile,
                $quiz,
                $url,
                $content,
                $visibility,
                $monthKey,
                $actor,
            ): void {
                $fileId = $material->file_id;
                if ($kind === MaterialKind::File && $newFile !== null) {
                    $fileAsset = $this->fileService->store(
                        file: $newFile,
                        purpose: 'material',
                        allowedTypes: ['pdf', 'mp4', 'mov', 'webm', 'mp3', 'wav', 'ogg', 'm4a', 'jpg', 'jpeg', 'png', 'zip'],
                        uploader: $actor,
                    );
                    $fileId = $fileAsset->id;
                } elseif ($kind !== MaterialKind::File) {
                    $fileId = null;
                }

                $material->update([
                    'class_id' => $schoolClass->id,
                    'session_id' => $session?->id,
                    'materialable_type' => $session !== null ? ClassSession::class : SchoolClass::class,
                    'materialable_id' => $session !== null ? $session->id : $schoolClass->id,
                    'title' => $title,
                    'description' => array_key_exists('description', $data)
                        ? ($data['description'] !== null && trim((string) $data['description']) !== '' ? trim((string) $data['description']) : null)
                        : $material->description,
                    'kind' => $kind,
                    'file_id' => $fileId,
                    'quiz_id' => $quiz?->id,
                    'url' => $kind === MaterialKind::Link ? $url : null,
                    'content' => $kind === MaterialKind::Note ? $content : null,
                    'visibility' => array_key_exists('visibility', $data) ? $visibility : $material->visibility,
                    'is_printable' => array_key_exists('is_printable', $data) ? (bool) $data['is_printable'] : $material->is_printable,
                    'is_downloadable' => array_key_exists('is_downloadable', $data) ? (bool) $data['is_downloadable'] : $material->is_downloadable,
                    'month' => $monthKey,
                    'sort' => array_key_exists('sort', $data) ? max(0, (int) $data['sort']) : $material->sort,
                ]);

                audit(
                    'material.updated',
                    "Updated lecture material '{$material->title}' (#{$material->id})",
                    $material,
                    [
                        'class_id' => $schoolClass->id,
                        'session_id' => $session?->id,
                        'visibility' => $material->visibility->value,
                        'is_printable' => $material->is_printable,
                        'is_downloadable' => $material->is_downloadable,
                        'month' => $monthKey,
                    ],
                    $actor,
                );
            });
        } finally {
            if ($previousInstitution !== null) {
                $this->institutionContext->set($previousInstitution);
            }
        }

        $createdMaterial = $material->fresh(['schoolClass', 'session', 'file', 'quiz', 'createdBy']) ?? $material;

        try {
            app(NotificationService::class)->notifyClassRecipients(
                schoolClass: $schoolClass,
                eventType: 'activity_material',
                title: __('📚 New Lecture Material: :title', ['title' => $createdMaterial->title]),
                message: __('New :kind material ":title" was published for :class.', [
                    'kind' => $kind->shortLabel(),
                    'title' => $createdMaterial->title,
                    'class' => $schoolClass->title,
                ]),
                data: [
                    'material_id' => $createdMaterial->id,
                    'class_id' => $schoolClass->id,
                    'session_id' => $session?->id,
                    'kind' => $kind->value,
                ],
                url: route('student.materials.index', ['class_id' => $schoolClass->id]),
                includeStudents: true,
                includeGuardians: true,
                excludeUserId: $actor->id,
            );
        } catch (\Throwable) {
            // Do not fail material persistence if downstream notification delivery errors
        }

        return $createdMaterial;
    }

    public function toggleFlag(LearningMaterial $material, string $flag, User $actor): LearningMaterial
    {
        $material->loadMissing('schoolClass');
        $schoolClass = $material->schoolClass;
        if ($schoolClass === null) {
            throw new InvalidArgumentException(__('Material is missing its parent class.'));
        }
        $this->guardClassActor($actor, $schoolClass);

        if ($flag === 'visibility') {
            $newVisibility = $material->isPreview() ? MaterialVisibility::PaidOnly : MaterialVisibility::Preview;
            $material->update(['visibility' => $newVisibility]);
        } elseif ($flag === 'is_printable') {
            $material->update(['is_printable' => ! $material->is_printable]);
        } elseif ($flag === 'is_downloadable') {
            $material->update(['is_downloadable' => ! $material->is_downloadable]);
        } else {
            throw new InvalidArgumentException(__('Unsupported material flag ":flag".', ['flag' => $flag]));
        }

        audit(
            'material.updated',
            "Toggled {$flag} on material '{$material->title}' (#{$material->id})",
            $material,
            [
                'flag' => $flag,
                'visibility' => $material->visibility->value,
                'is_printable' => $material->is_printable,
                'is_downloadable' => $material->is_downloadable,
            ],
            $actor,
        );

        return $material->fresh(['schoolClass', 'session', 'file', 'createdBy']) ?? $material;
    }

    public function delete(LearningMaterial $material, User $actor): void
    {
        $material->loadMissing('schoolClass');
        $schoolClass = $material->schoolClass;
        if ($schoolClass !== null) {
            $this->guardClassActor($actor, $schoolClass);
        } elseif ($actor->institution_id !== null && (int) $actor->institution_id !== (int) $material->institution_id) {
            throw new InvalidArgumentException(__('Cannot delete materials outside your institution.'));
        }

        audit(
            'material.deleted',
            "Deleted lecture material '{$material->title}' (#{$material->id})",
            $material,
            [
                'class_id' => $material->class_id,
                'month' => $material->month->toDateString(),
            ],
            $actor,
        );

        $material->delete();
    }

    private function guardClassActor(User $actor, SchoolClass $schoolClass): void
    {
        if ($actor->institution_id !== null && (int) $actor->institution_id !== (int) $schoolClass->institution_id) {
            throw new InvalidArgumentException(__('Cannot manage materials for a class outside your institution.'));
        }

        if ($actor->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value])) {
            return;
        }

        if ($actor->hasRole(RoleName::Teacher->value) && (int) $schoolClass->teacher_id === (int) $actor->id) {
            return;
        }

        throw new InvalidArgumentException(__('You can only manage lecture materials for your own assigned classes.'));
    }

    private function resolveSessionForClass(SchoolClass $schoolClass, ?int $sessionId): ?ClassSession
    {
        if ($sessionId === null) {
            return null;
        }

        $session = ClassSession::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $schoolClass->institution_id)
            ->where('class_id', $schoolClass->id)
            ->find($sessionId);

        if ($session === null) {
            throw new InvalidArgumentException(__('Selected class session does not belong to this class or institution.'));
        }

        return $session;
    }

    private function resolveQuizForClass(SchoolClass $schoolClass, ?int $quizId): Quiz
    {
        if ($quizId === null) {
            throw new InvalidArgumentException(__('Please select an online paper / quiz when material kind is Paper.'));
        }

        $quiz = Quiz::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $schoolClass->institution_id)
            ->find($quizId);

        if ($quiz === null) {
            throw new InvalidArgumentException(__('Selected online paper was not found in this institution.'));
        }

        if ($quiz->class_id !== null && (int) $quiz->class_id !== (int) $schoolClass->id) {
            throw new InvalidArgumentException(__('Selected online paper belongs to a different class.'));
        }

        return $quiz;
    }
}
