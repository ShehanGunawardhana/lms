<?php

declare(strict_types=1);

namespace App\Livewire\Student;

use App\Enums\RoleName;
use App\Enums\StudentStatus;
use App\Models\Guardian;
use App\Models\Student;
use App\Models\User;
use App\Services\FeeCalculationService;
use App\Services\FileService;
use App\Services\QrService;
use App\Services\StudentStatusService;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Layout('layouts.app')]
class StudentProfile extends Component
{
    use AuthorizesRequests;
    use WithFileUploads;

    public Student $student;

    public string $tab = 'overview'; // 'overview', 'id-card', 'classes', 'academics', 'guardians', 'history'

    // Personal Details Edit Modal
    public bool $showEditModal = false;

    public string $first_name = '';

    public string $last_name = '';

    public string $dob = '';

    public string $gender = 'male';

    public string $blood_group = '';

    public string $medical_notes = '';

    public string $allergies = '';

    public string $emergency_notes = '';

    public string $student_email = '';

    public string $student_phone = '';

    // Photo Upload Modal
    public bool $showPhotoModal = false;

    /** @var UploadedFile|null */
    public $new_photo = null;

    // Emergency Contact Modal
    public bool $showEmergencyContactModal = false;

    public ?int $editingContactId = null;

    public string $contact_name = '';

    public string $contact_relationship = '';

    public string $contact_phone_primary = '';

    public string $contact_phone_secondary = '';

    public int $contact_priority = 1;

    // Card Reissuance / Revocation Modal
    public bool $showReissueModal = false;

    public string $reissueReason = 'Reported lost card';

    public string $reissueAction = 'reissue';

    // Status Transition Modal (§5.3, T-7.10)
    public bool $showStatusModal = false;

    public string $targetStatus = 'active';

    public string $statusReason = '';

    public function mount(?Student $student = null): void
    {
        /** @var User|null $currentUser */
        $currentUser = auth()->user();
        if ($currentUser === null) {
            abort(401);
        }

        $institutionId = current_institution_id() ?? 1;

        if ($student !== null && $student->exists) {
            $this->student = $student;
        } else {
            // Attempt to resolve student linked to current user
            $resolved = null;

            if ($currentUser->hasRole(RoleName::Student->value)) {
                $resolved = Student::where('institution_id', $institutionId)
                    ->where('user_id', $currentUser->id)
                    ->first();
            } elseif ($currentUser->hasRole(RoleName::Parent->value)) {
                $guardian = Guardian::where('institution_id', $institutionId)
                    ->where('user_id', $currentUser->id)
                    ->first();
                $resolved = $guardian?->students()->first();
            }

            if ($resolved === null) {
                abort(404, __('Student record not found.'));
            }

            $this->student = $resolved;
        }

        // Strict authorization check (§7.2)
        $this->authorize('view', $this->student);
    }

    public function setTab(string $tab): void
    {
        $validTabs = ['overview', 'id-card', 'classes', 'academics', 'guardians', 'history'];
        if (in_array($tab, $validTabs, true)) {
            $this->tab = $tab;
        }
    }

    public function openEditModal(): void
    {
        $this->authorize('updatePersonalInfo', $this->student);

        $this->first_name = $this->student->first_name;
        $this->last_name = $this->student->last_name;
        $this->dob = $this->student->dob->format('Y-m-d');
        $this->gender = (string) ($this->student->gender ?? 'male');
        $this->blood_group = (string) ($this->student->blood_group ?? '');
        $this->emergency_notes = (string) ($this->student->emergency_notes ?? '');

        // Medical and allergy notes (encrypted - only populated if authorized)
        /** @var User $currentUser */
        $currentUser = auth()->user();
        if ($currentUser->can('viewMedicalNotes', $this->student)) {
            $this->medical_notes = (string) ($this->student->medical_notes ?? '');
            $this->allergies = (string) ($this->student->allergies ?? '');
        } else {
            $this->medical_notes = '';
            $this->allergies = '';
        }

        $studentUser = $this->student->user;
        $this->student_email = $studentUser !== null ? (string) $studentUser->email : '';
        $this->student_phone = $studentUser !== null ? (string) ($studentUser->phone ?? '') : '';

        $this->showEditModal = true;
    }

    public function closeEditModal(): void
    {
        $this->showEditModal = false;
        $this->resetErrorBag();
    }

    public function savePersonalInfo(): void
    {
        $this->authorize('updatePersonalInfo', $this->student);

        /** @var User $currentUser */
        $currentUser = auth()->user();
        $isAdmin = $currentUser->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value]);

        $rules = [
            'gender' => ['nullable', 'string', 'in:male,female,other'],
            'blood_group' => ['nullable', 'string', 'max:10'],
            'emergency_notes' => ['nullable', 'string', 'max:1000'],
            'medical_notes' => ['nullable', 'string', 'max:2000'],
            'allergies' => ['nullable', 'string', 'max:2000'],
            'student_phone' => ['nullable', 'string', 'max:30'],
        ];

        if ($isAdmin) {
            $rules['first_name'] = ['required', 'string', 'max:100'];
            $rules['last_name'] = ['required', 'string', 'max:100'];
            $rules['dob'] = ['required', 'date', 'before:today'];
        }

        $this->validate($rules);

        DB::transaction(function () use ($isAdmin, $currentUser) {
            $updateData = [
                'gender' => $this->gender ?: null,
                'blood_group' => $this->blood_group ?: null,
                'emergency_notes' => $this->emergency_notes ?: null,
            ];

            if ($isAdmin) {
                $updateData['first_name'] = trim($this->first_name);
                $updateData['last_name'] = trim($this->last_name);
                $updateData['dob'] = $this->dob;
            }

            // Encrypted health notes
            if ($currentUser->can('viewMedicalNotes', $this->student)) {
                $updateData['medical_notes'] = $this->medical_notes ?: null;
                $updateData['allergies'] = $this->allergies ?: null;
            }

            $this->student->update($updateData);

            // Update linked student user account contact if exists
            if ($this->student->user !== null && ! empty($this->student_phone)) {
                $this->student->user->update([
                    'phone' => trim($this->student_phone),
                ]);
            }

            audit(
                'student.profile_updated',
                "Updated student profile details for {$this->student->student_code} ({$this->student->full_name})",
                $this->student,
                [
                    'updated_by' => $currentUser->id,
                    'is_admin' => $isAdmin,
                ],
                $currentUser
            );
        });

        $this->student->refresh();
        $this->closeEditModal();
        session()->flash('success', __('Student profile details updated successfully.'));
    }

    public function openPhotoModal(): void
    {
        $this->authorize('updatePersonalInfo', $this->student);
        $this->new_photo = null;
        $this->showPhotoModal = true;
    }

    public function closePhotoModal(): void
    {
        $this->showPhotoModal = false;
        $this->new_photo = null;
        $this->resetErrorBag();
    }

    public function savePhoto(FileService $fileService): void
    {
        $this->authorize('updatePersonalInfo', $this->student);

        $this->validate([
            'new_photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        if ($this->new_photo !== null) {
            /** @var User $currentUser */
            $currentUser = auth()->user();

            $fileAsset = $fileService->store(
                $this->new_photo,
                'profile_photo',
                ['jpg', 'jpeg', 'png', 'webp'],
                $currentUser
            );

            $this->student->update(['photo_file_id' => $fileAsset->id]);

            audit(
                'student.photo_updated',
                "Updated ID portrait photo for student {$this->student->student_code} ({$this->student->full_name})",
                $this->student,
                ['file_asset_id' => $fileAsset->id],
                $currentUser
            );
        }

        $this->student->refresh();
        $this->closePhotoModal();
        session()->flash('success', __('Student profile photo updated successfully.'));
    }

    public function openEmergencyContactModal(?int $contactId = null): void
    {
        $this->authorize('updatePersonalInfo', $this->student);

        if ($contactId !== null) {
            $contact = $this->student->emergencyContacts()->findOrFail($contactId);
            $this->editingContactId = $contact->id;
            $this->contact_name = $contact->name;
            $this->contact_relationship = $contact->relationship;
            $this->contact_phone_primary = $contact->phone_primary;
            $this->contact_phone_secondary = (string) ($contact->phone_secondary ?? '');
            $this->contact_priority = $contact->priority;
        } else {
            $this->editingContactId = null;
            $this->contact_name = '';
            $this->contact_relationship = 'Parent';
            $this->contact_phone_primary = '';
            $this->contact_phone_secondary = '';
            $this->contact_priority = (int) ($this->student->emergencyContacts()->max('priority') ?? 0) + 1;
        }

        $this->showEmergencyContactModal = true;
    }

    public function closeEmergencyContactModal(): void
    {
        $this->showEmergencyContactModal = false;
        $this->editingContactId = null;
        $this->resetErrorBag();
    }

    public function saveEmergencyContact(): void
    {
        $this->authorize('updatePersonalInfo', $this->student);

        $this->validate([
            'contact_name' => ['required', 'string', 'max:100'],
            'contact_relationship' => ['required', 'string', 'max:50'],
            'contact_phone_primary' => ['required', 'string', 'max:30'],
            'contact_phone_secondary' => ['nullable', 'string', 'max:30'],
            'contact_priority' => ['required', 'integer', 'min:1', 'max:10'],
        ]);

        $data = [
            'institution_id' => $this->student->institution_id,
            'name' => trim($this->contact_name),
            'relationship' => trim($this->contact_relationship),
            'phone_primary' => trim($this->contact_phone_primary),
            'phone_secondary' => ! empty($this->contact_phone_secondary) ? trim($this->contact_phone_secondary) : null,
            'priority' => $this->contact_priority,
        ];

        if ($this->editingContactId !== null) {
            $contact = $this->student->emergencyContacts()->findOrFail($this->editingContactId);
            $contact->update($data);
            $message = __('Emergency contact updated successfully.');
        } else {
            $this->student->emergencyContacts()->create($data);
            $message = __('Emergency contact added successfully.');
        }

        $this->student->refresh();
        $this->closeEmergencyContactModal();
        session()->flash('success', $message);
    }

    public function deleteEmergencyContact(int $contactId): void
    {
        $this->authorize('updatePersonalInfo', $this->student);

        $contact = $this->student->emergencyContacts()->findOrFail($contactId);
        $contact->delete();

        $this->student->refresh();
        session()->flash('success', __('Emergency contact removed successfully.'));
    }

    public function openReissueModal(string $action = 'reissue'): void
    {
        $this->authorize('manageCard', $this->student);

        $this->reissueAction = in_array($action, ['reissue', 'revoke'], true) ? $action : 'reissue';
        $this->reissueReason = $this->reissueAction === 'reissue'
            ? 'Reported lost card'
            : 'Deactivated by administration';
        $this->showReissueModal = true;
    }

    public function closeReissueModal(): void
    {
        $this->showReissueModal = false;
        $this->reissueReason = 'Reported lost card';
        $this->reissueAction = 'reissue';
        $this->resetErrorBag();
    }

    public function confirmReissue(QrService $qrService): void
    {
        $this->authorize('manageCard', $this->student);

        $this->validate([
            'reissueReason' => ['required', 'string', 'min:3', 'max:255'],
        ]);

        /** @var User|null $user */
        $user = auth()->user();

        if ($this->reissueAction === 'revoke') {
            $revoked = $qrService->revokeActiveToken($this->student, $this->reissueReason, $user);
            if ($revoked) {
                session()->flash('success', __('Card for :name has been permanently revoked.', ['name' => $this->student->full_name]));
            } else {
                session()->flash('error', __('No active card found to revoke.'));
            }
        } else {
            $result = $qrService->reissueToken($this->student, $this->reissueReason, $user);
            session()->flash('success', __('New ID card (v:version) has been reissued for :name. The previous card has been permanently revoked.', [
                'name' => $this->student->full_name,
                'version' => $result['token']->version,
            ]));
        }

        $this->student->refresh();
        $this->closeReissueModal();
    }

    public function openStatusModal(?string $defaultTarget = null): void
    {
        $this->authorize('changeStatus', $this->student);

        $allowed = $this->student->resolvedStatus()->allowedTransitions();
        if (empty($allowed)) {
            session()->flash('error', __('Student is in a terminal status (:status) and cannot transition further.', [
                'status' => $this->student->resolvedStatus()->label(),
            ]));

            return;
        }

        $this->targetStatus = $defaultTarget && in_array($defaultTarget, array_map(fn ($s) => $s->value, $allowed), true)
            ? $defaultTarget
            : $allowed[0]->value;
        $this->statusReason = '';
        $this->resetErrorBag();
        $this->showStatusModal = true;
    }

    public function closeStatusModal(): void
    {
        $this->showStatusModal = false;
        $this->statusReason = '';
        $this->resetErrorBag();
    }

    public function confirmStatusChange(StudentStatusService $statusService): void
    {
        $this->authorize('changeStatus', $this->student);

        $this->validate([
            'targetStatus' => ['required', 'string', 'in:active,suspended,left'],
            'statusReason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        try {
            $targetEnum = StudentStatus::from($this->targetStatus);
            /** @var User $actor */
            $actor = auth()->user();
            $statusService->transition($this->student, $targetEnum, $this->statusReason, $actor);

            session()->flash('success', __('Student status transitioned to :status.', [
                'status' => $targetEnum->label(),
            ]));

            $this->student->refresh();
            $this->closeStatusModal();
        } catch (\InvalidArgumentException $e) {
            $this->addError('targetStatus', $e->getMessage());
        }
    }

    public function render(): View
    {
        // Eager load all relations required for the profile (§7.2)
        $this->student->loadMissing([
            'institution',
            'photo',
            'user',
            'registeredBy',
            'classes.teacher',
            'guardians.user',
            'emergencyContacts',
            'authorizedPickups',
            'tokens.issuedBy',
            'tokens.revokedBy',
            'activeToken',
            'freeCards.schoolClass',
            'freeCards.grantedBy',
            'discounts.schoolClass',
            'discounts.grantedBy',
            'statusLogs.changedBy',
            'attendanceRecords.session.schoolClass',
            'attendanceRecords.scannedBy',
            'payments.schoolClass',
            'payments.receipt',
            'payments.slipFile',
            'payments.reviewedBy',
            'assignmentSubmissions.assignment.schoolClass',
            'quizAttempts.quiz.schoolClass',
            'activitySubmissions.activity',
        ]);

        /** @var User $currentUser */
        $currentUser = auth()->user();

        // Calculate summary metrics
        $enrolledClassesCount = $this->student->classes->count();
        $assignmentSubmissionsCount = $this->student->assignmentSubmissions->count();
        $quizAttempts = $this->student->quizAttempts;
        $averageQuizScore = $quizAttempts->isNotEmpty()
            ? round((float) $quizAttempts->avg('percentage'), 1)
            : null;

        // Permissions flags
        $canEdit = $currentUser->can('updatePersonalInfo', $this->student);
        $canManageCard = $currentUser->can('manageCard', $this->student);
        $canChangeStatus = $currentUser->can('changeStatus', $this->student);
        $canViewMedical = $currentUser->can('viewMedicalNotes', $this->student);
        $canPrintCard = $currentUser->can('printIdCard', $this->student);
        $isTeacher = $currentUser->hasRole(RoleName::Teacher->value);

        $feeService = app(FeeCalculationService::class);
        $currentMonthFeeSummary = $feeService->calculateStudentMonthlyFees($this->student, now());

        return view('livewire.student.student-profile', [
            'enrolledClassesCount' => $enrolledClassesCount,
            'assignmentSubmissionsCount' => $assignmentSubmissionsCount,
            'averageQuizScore' => $averageQuizScore,
            'canEdit' => $canEdit,
            'canManageCard' => $canManageCard,
            'canChangeStatus' => $canChangeStatus,
            'canViewMedical' => $canViewMedical,
            'canPrintCard' => $canPrintCard,
            'isTeacher' => $isTeacher,
            'currentMonthFeeSummary' => $currentMonthFeeSummary,
        ]);
    }
}
