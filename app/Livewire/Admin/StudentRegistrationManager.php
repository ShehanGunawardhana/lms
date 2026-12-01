<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Contracts\SmsChannelInterface;
use App\Enums\ApplicationStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\RoleName;
use App\Enums\StudentKind;
use App\Enums\StudentStatus;
use App\Models\Application;
use App\Models\EmergencyContact;
use App\Models\Enrollment;
use App\Models\Guardian;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use App\Notifications\StudentRegisteredNotification;
use App\Services\FileService;
use App\Services\FreeCardService;
use App\Services\QrService;
use App\Services\StudentIdGeneratorService;
use App\Services\StudentStatusService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

#[Layout('layouts.app')]
class StudentRegistrationManager extends Component
{
    use AuthorizesRequests;
    use WithFileUploads;
    use WithPagination;

    public string $tab = 'queue'; // 'queue' (pending registration) or 'students' (registered students)

    public string $search = '';

    public string $statusFilter = 'all';

    public ?int $classFilter = null;

    // Registration Modal
    public bool $showRegistrationModal = false;

    public ?int $selectedApplicationId = null;

    public string $student_code = '';

    public string $first_name = '';

    public string $last_name = '';

    public string $dob = '';

    public string $gender = 'male';

    public string $student_email = '';

    public string $student_phone = '';

    public string $previous_school = '';

    /** @var UploadedFile|null */
    public $photo = null;

    /** @var array<int> */
    public array $selectedClasses = [];

    // Guardian details
    public string $guardian_name = '';

    public string $guardian_relationship = 'parent';

    public string $guardian_phone = '';

    public string $guardian_email = '';

    public string $guardian_address = '';

    // Emergency & Health
    public string $emergency_contact_name = '';

    public string $emergency_contact_phone = '';

    public string $medical_notes = '';

    public string $allergies = '';

    public string $emergency_notes = '';

    // Student Detail Inspection Modal
    public bool $showDetailModal = false;

    public ?int $viewingStudentId = null;

    // Card Reissuance / Revocation Modal (§7.3, T-7.6)
    public bool $showReissueModal = false;

    public ?int $reissueStudentId = null;

    public string $reissueReason = 'Reported lost card';

    public string $reissueAction = 'reissue'; // 'reissue' or 'revoke'

    // Student Login Provisioning Modal (§7.2, T-7.8)
    public bool $showProvisionModal = false;

    public ?int $provisionStudentId = null;

    public string $provisionEmail = '';

    public string $provisionPassword = '';

    // Free Card Direct Issuance on Registration (§5.4, T-7.9)
    public bool $grant_free_card = false;

    public string $free_card_type = 'full';

    public string $free_card_reason = 'Merit scholarship';

    public string $free_card_review_on = '';

    public string $free_card_expires_on = '';

    // Student Status Machine Transition Modal (§5.3, T-7.10)
    public bool $showStatusModal = false;

    public ?int $statusStudentId = null;

    public string $statusTarget = 'active';

    public string $statusReason = '';

    public function mount(?int $application = null): void
    {
        $appId = $application ?? (request()->has('application') ? (int) request()->query('application') : null);
        if ($appId) {
            $this->openRegistrationModal($appId);
        }
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatingClassFilter(): void
    {
        $this->resetPage();
    }

    public function updatingTab(): void
    {
        $this->resetPage();
    }

    public function regenerateStudentId(): void
    {
        $institutionId = current_institution_id() ?? 1;
        $this->student_code = app(StudentIdGeneratorService::class)->generate($institutionId);
    }

    public function openRegistrationModal(?int $applicationId = null): void
    {
        $this->resetValidation();
        $this->photo = null;
        $institutionId = current_institution_id() ?? 1;

        if ($applicationId) {
            $app = Application::where('institution_id', $institutionId)
                ->where('id', $applicationId)
                ->firstOrFail();

            $this->selectedApplicationId = $app->id;
            $this->first_name = $app->student_first_name;
            $this->last_name = $app->student_last_name;
            $this->dob = $app->student_dob ? $app->student_dob->format('Y-m-d') : '';
            $this->gender = $app->student_gender ?: 'male';
            $this->student_email = $app->student_email ?: '';
            $this->student_phone = $app->student_phone ?: '';
            $this->previous_school = $app->previous_school ?: '';

            $this->guardian_name = $app->guardian_name;
            $this->guardian_relationship = $app->guardian_relationship ?: 'parent';
            $this->guardian_phone = $app->guardian_phone;
            $this->guardian_email = $app->guardian_email ?: '';
            $this->guardian_address = $app->guardian_address ?: '';

            $this->emergency_contact_name = $app->emergency_contact_name ?: '';
            $this->emergency_contact_phone = $app->emergency_contact_phone ?: '';
            $this->medical_notes = $app->medical_notes ?: '';
            $this->allergies = '';
            $this->emergency_notes = '';

            $this->selectedClasses = [$app->class_id];
        } else {
            $this->selectedApplicationId = null;
            $this->first_name = '';
            $this->last_name = '';
            $this->dob = '';
            $this->gender = 'male';
            $this->student_email = '';
            $this->student_phone = '';
            $this->previous_school = '';

            $this->guardian_name = '';
            $this->guardian_relationship = 'parent';
            $this->guardian_phone = '';
            $this->guardian_email = '';
            $this->guardian_address = '';

            $this->emergency_contact_name = '';
            $this->emergency_contact_phone = '';
            $this->medical_notes = '';
            $this->allergies = '';
            $this->emergency_notes = '';

            $this->selectedClasses = [];
        }

        $this->grant_free_card = false;
        $this->free_card_type = 'full';
        $this->free_card_reason = 'Merit scholarship';
        $this->free_card_review_on = '';
        $this->free_card_expires_on = '';

        $this->student_code = app(StudentIdGeneratorService::class)->generate($institutionId);
        $this->showRegistrationModal = true;
    }

    public function closeRegistrationModal(): void
    {
        $this->showRegistrationModal = false;
        $this->selectedApplicationId = null;
        $this->photo = null;
        $this->grant_free_card = false;
        $this->resetValidation();
    }

    public function viewStudent(int $studentId): void
    {
        $institutionId = current_institution_id() ?? 1;
        $student = Student::where('institution_id', $institutionId)
            ->where('id', $studentId)
            ->firstOrFail();

        $this->viewingStudentId = $student->id;
        $this->showDetailModal = true;
    }

    public function closeDetailModal(): void
    {
        $this->showDetailModal = false;
        $this->viewingStudentId = null;
    }

    public function registerStudent(): void
    {
        $institutionId = current_institution_id() ?? 1;

        $this->validate([
            'student_code' => [
                'required',
                'string',
                'max:50',
                function (string $attribute, mixed $value, \Closure $fail) use ($institutionId) {
                    if (! app(StudentIdGeneratorService::class)->isUnique((string) $value, $institutionId)) {
                        $fail(__('The student ID ":id" is already in use in this institution.', ['id' => $value]));
                    }
                },
            ],
            'first_name' => ['required', 'string', 'max:120'],
            'last_name' => ['required', 'string', 'max:120'],
            'dob' => ['required', 'date'],
            'gender' => ['nullable', 'string', 'in:male,female,other'],
            'student_email' => ['nullable', 'email', 'max:255'],
            'student_phone' => ['nullable', 'string', 'max:30'],
            'photo' => ['nullable', 'image', 'max:10240'],
            'selectedClasses' => ['required', 'array', 'min:1'],
            'selectedClasses.*' => ['integer', 'exists:school_classes,id'],
            'guardian_name' => ['required', 'string', 'max:150'],
            'guardian_relationship' => ['required', 'string', 'max:50'],
            'guardian_phone' => ['required', 'string', 'max:40'],
            'guardian_email' => ['nullable', 'email', 'max:255'],
        ]);

        $photoAssetId = null;
        if ($this->photo !== null) {
            try {
                $fileService = app(FileService::class);
                $fileAsset = $fileService->store(
                    $this->photo,
                    'student_photo',
                    ['jpg', 'jpeg', 'png', 'webp'],
                    auth()->user()
                );
                $photoAssetId = $fileAsset->id;
            } catch (\Throwable) {
                // If photo storage fails gracefully, continue without failing whole registration
            }
        }

        $application = null;
        if ($this->selectedApplicationId) {
            $application = Application::where('institution_id', $institutionId)
                ->where('id', $this->selectedApplicationId)
                ->first();
        }

        $student = DB::transaction(function () use ($institutionId, $photoAssetId, $application) {
            // 1. Create Student record (§5.3, §7.3)
            $student = Student::create([
                'institution_id' => $institutionId,
                'student_code' => trim($this->student_code),
                'user_id' => $application?->user_id,
                'first_name' => trim($this->first_name),
                'last_name' => trim($this->last_name),
                'dob' => $this->dob,
                'gender' => $this->gender ?: null,
                'photo_file_id' => $photoAssetId,
                'status' => StudentStatus::Registered,
                'kind' => StudentKind::Institute,
                'medical_notes' => ! empty($this->medical_notes) ? trim($this->medical_notes) : null,
                'allergies' => ! empty($this->allergies) ? trim($this->allergies) : null,
                'emergency_notes' => ! empty($this->emergency_notes) ? trim($this->emergency_notes) : null,
                'registered_by' => auth()->id(),
                'registered_at' => now(),
            ]);

            // 2. Create Guardian and link via pivot
            $guardian = Guardian::create([
                'institution_id' => $institutionId,
                'user_id' => $application?->user_id,
                'address' => $this->guardian_address ?: null,
                'relationship' => $this->guardian_relationship ?: 'parent',
            ]);

            $student->guardians()->attach($guardian->id, [
                'institution_id' => $institutionId,
                'relationship' => $this->guardian_relationship ?: 'parent',
                'is_primary' => true,
            ]);

            // 3. Create Emergency Contact if details given
            if (! empty($this->emergency_contact_name) && ! empty($this->emergency_contact_phone)) {
                EmergencyContact::create([
                    'institution_id' => $institutionId,
                    'student_id' => $student->id,
                    'name' => trim($this->emergency_contact_name),
                    'relationship' => 'Emergency Contact',
                    'phone_primary' => trim($this->emergency_contact_phone),
                    'priority' => 1,
                ]);
            }

            // 4. Enroll in selected classes
            foreach ($this->selectedClasses as $classId) {
                Enrollment::firstOrCreate([
                    'institution_id' => $institutionId,
                    'student_id' => $student->id,
                    'class_id' => (int) $classId,
                ], [
                    'status' => EnrollmentStatus::Active,
                    'source' => 'admin',
                    'enrolled_at' => now(),
                ]);
            }

            // 5. Generate active QR card token with hashed storage (§7.3, T-7.4)
            app(QrService::class)->generateToken($student, auth()->user());

            // 5b. Grant initial Free Card if selected (§5.4, T-7.9)
            if ($this->grant_free_card) {
                app(FreeCardService::class)->grant($student, [
                    'type' => $this->free_card_type,
                    'reason' => $this->free_card_reason,
                    'starts_on' => now(),
                    'review_on' => $this->free_card_review_on ?: null,
                    'expires_on' => $this->free_card_expires_on ?: null,
                ], auth()->user());
            }

            // 6. Update Application record if applicable (§5.3)
            if ($application) {
                $application->update([
                    'student_id' => $student->id,
                    'status' => ApplicationStatus::Registered,
                ]);
            }

            return $student;
        });

        // 7. Send Registration Notification
        $classes = SchoolClass::whereIn('id', $this->selectedClasses)->pluck('title')->all();
        $notification = new StudentRegisteredNotification($student, $classes);

        if ($student->user !== null) {
            $student->user->notify($notification);
        }

        $recipientEmail = $this->guardian_email ?: $this->student_email;
        if (! empty($recipientEmail)) {
            Notification::route('mail', $recipientEmail)->notify($notification);
        }

        $phone = $this->guardian_phone ?: $this->student_phone;
        if (! empty($phone)) {
            try {
                $sms = app(SmsChannelInterface::class);
                $inst = current_institution();
                $instName = $inst !== null ? $inst->name : 'EduPortal';
                $sms->send($phone, __(':inst: Student registration complete for :name! Student ID: :id. Your ID card is being prepared.', [
                    'inst' => $instName,
                    'name' => $student->full_name,
                    'id' => $student->student_code,
                ]));
            } catch (\Throwable) {
                // Graceful fallback
            }
        }

        // 7. Audit log (§14)
        audit(
            'student.registered',
            "Super Admin registered student {$student->student_code} ({$student->full_name}) for institution",
            $student,
            [
                'student_id' => $student->id,
                'student_code' => $student->student_code,
                'application_id' => $this->selectedApplicationId,
                'classes' => $this->selectedClasses,
                'registered_by' => auth()->id(),
            ]
        );

        $this->closeRegistrationModal();
        $this->tab = 'students';

        session()->flash('success', __('Student :name has been registered successfully with Student ID :id.', [
            'name' => $student->full_name,
            'id' => $student->student_code,
        ]));
    }

    public function openReissueModal(int $studentId, string $action = 'reissue'): void
    {
        $institutionId = current_institution_id() ?? 1;
        $student = Student::where('institution_id', $institutionId)->findOrFail($studentId);

        $this->authorize('manageCard', $student);

        $this->reissueStudentId = $student->id;
        $this->reissueAction = in_array($action, ['reissue', 'revoke'], true) ? $action : 'reissue';
        $this->reissueReason = $this->reissueAction === 'reissue'
            ? 'Reported lost card'
            : 'Deactivated by administration';
        $this->showReissueModal = true;
    }

    public function closeReissueModal(): void
    {
        $this->showReissueModal = false;
        $this->reissueStudentId = null;
        $this->reissueReason = 'Reported lost card';
        $this->reissueAction = 'reissue';
        $this->resetErrorBag();
    }

    public function confirmReissue(QrService $qrService): void
    {
        if (! $this->reissueStudentId) {
            return;
        }

        $institutionId = current_institution_id() ?? 1;
        $student = Student::where('institution_id', $institutionId)->findOrFail($this->reissueStudentId);

        $this->authorize('manageCard', $student);

        $this->validate([
            'reissueReason' => ['required', 'string', 'min:3', 'max:255'],
        ]);

        /** @var User|null $user */
        $user = auth()->user();

        if ($this->reissueAction === 'revoke') {
            $revoked = $qrService->revokeActiveToken($student, $this->reissueReason, $user);
            if ($revoked) {
                session()->flash('success', __('Card for :name has been permanently revoked. Attendance check-ins with this card will fail immediately.', ['name' => $student->full_name]));
            } else {
                session()->flash('error', __('Student :name does not have an active card to revoke.', ['name' => $student->full_name]));
            }
        } else {
            $result = $qrService->reissueToken($student, $this->reissueReason, $user);
            session()->flash('success', __('New ID card (v:version) has been reissued for :name. The previous card has been permanently revoked.', [
                'name' => $student->full_name,
                'version' => $result['token']->version,
            ]));
        }

        $this->closeReissueModal();
    }

    public function openProvisionModal(int $studentId): void
    {
        $institutionId = current_institution_id() ?? 1;
        $student = Student::where('institution_id', $institutionId)->findOrFail($studentId);

        $this->provisionStudentId = $student->id;
        $this->provisionEmail = strtolower($student->student_code).'@student.'.(config('app.domain') ?: 'institute.internal');
        $this->provisionPassword = 'Password#'.date('Y');
        $this->showProvisionModal = true;
    }

    public function closeProvisionModal(): void
    {
        $this->showProvisionModal = false;
        $this->provisionStudentId = null;
        $this->provisionEmail = '';
        $this->provisionPassword = '';
        $this->resetErrorBag();
    }

    public function confirmProvisionLogin(): void
    {
        if (! $this->provisionStudentId) {
            return;
        }

        $institutionId = current_institution_id() ?? 1;
        $student = Student::where('institution_id', $institutionId)->findOrFail($this->provisionStudentId);

        $this->validate([
            'provisionEmail' => ['required', 'email', 'max:255'],
            'provisionPassword' => ['required', 'string', 'min:8'],
        ]);

        $cleanEmail = strtolower(trim($this->provisionEmail));

        $existingUser = User::where('email', $cleanEmail)->first();
        if ($existingUser !== null && (int) $existingUser->id !== (int) $student->user_id) {
            $this->addError('provisionEmail', __('This email address is already associated with another user account.'));

            return;
        }

        DB::transaction(function () use ($student, $cleanEmail, $institutionId) {
            if ($student->user_id !== null) {
                /** @var User|null $user */
                $user = User::find($student->user_id);
                if ($user !== null) {
                    $user->update([
                        'email' => $cleanEmail,
                        'password' => Hash::make($this->provisionPassword),
                        'status' => 'active',
                    ]);
                    $user->assignRole(RoleName::Student->value);

                    return;
                }
            }

            /** @var User $user */
            $user = User::create([
                'institution_id' => $institutionId,
                'name' => $student->full_name,
                'email' => $cleanEmail,
                'password' => Hash::make($this->provisionPassword),
                'status' => 'active',
                'email_verified_at' => now(),
            ]);

            $user->assignRole(RoleName::Student->value);

            $student->update([
                'user_id' => $user->id,
            ]);
        });

        session()->flash('success', __('Student portal login provisioned for :name (:email).', [
            'name' => $student->full_name,
            'email' => $cleanEmail,
        ]));

        $this->closeProvisionModal();
    }

    public function openStatusModal(int $studentId, ?string $defaultTarget = null): void
    {
        $institutionId = current_institution_id() ?? 1;
        $student = Student::where('institution_id', $institutionId)->findOrFail($studentId);

        $this->authorize('changeStatus', $student);

        $allowed = $student->resolvedStatus()->allowedTransitions();
        if (empty($allowed)) {
            session()->flash('error', __('Student :name is in a terminal status (:status) and cannot transition further.', [
                'name' => $student->full_name,
                'status' => $student->resolvedStatus()->label(),
            ]));

            return;
        }

        $this->statusStudentId = $student->id;
        $this->statusTarget = $defaultTarget && in_array($defaultTarget, array_map(fn ($s) => $s->value, $allowed), true)
            ? $defaultTarget
            : $allowed[0]->value;
        $this->statusReason = '';
        $this->resetErrorBag();
        $this->showStatusModal = true;
    }

    public function closeStatusModal(): void
    {
        $this->showStatusModal = false;
        $this->statusStudentId = null;
        $this->statusTarget = 'active';
        $this->statusReason = '';
        $this->resetErrorBag();
    }

    public function confirmStatusChange(StudentStatusService $statusService): void
    {
        if (! $this->statusStudentId) {
            return;
        }

        $institutionId = current_institution_id() ?? 1;
        $student = Student::where('institution_id', $institutionId)->findOrFail($this->statusStudentId);

        $this->authorize('changeStatus', $student);

        $this->validate([
            'statusTarget' => ['required', 'string', 'in:active,suspended,left'],
            'statusReason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        try {
            $targetEnum = StudentStatus::from($this->statusTarget);
            /** @var User $actor */
            $actor = auth()->user();
            $statusService->transition($student, $targetEnum, $this->statusReason, $actor);

            session()->flash('success', __('Student :name transitioned to :status.', [
                'name' => $student->full_name,
                'status' => $targetEnum->label(),
            ]));

            $this->closeStatusModal();
        } catch (\InvalidArgumentException $e) {
            $this->addError('statusTarget', $e->getMessage());
        }
    }

    public function render(): View
    {
        $institutionId = current_institution_id() ?? 1;

        // 1. Applications awaiting registration queue (Lecturer Approved)
        $pendingApplicationsCount = Application::where('institution_id', $institutionId)
            ->where('status', ApplicationStatus::LecturerApproved->value)
            ->count();

        $pendingApplications = Application::where('institution_id', $institutionId)
            ->where('status', ApplicationStatus::LecturerApproved->value)
            ->with(['schoolClass', 'decidedBy'])
            ->latest('decided_at')
            ->paginate(10, ['*'], 'queuePage');

        // 2. Registered Students
        $studentsQuery = Student::where('institution_id', $institutionId)
            ->where('kind', StudentKind::Institute->value);

        if ($this->statusFilter !== 'all') {
            $studentsQuery->where('status', $this->statusFilter);
        }

        if ($this->classFilter) {
            $studentsQuery->whereHas('classes', function (Builder $q) {
                $q->where('school_classes.id', $this->classFilter);
            });
        }

        if (trim($this->search) !== '') {
            $term = '%'.trim($this->search).'%';
            $studentsQuery->where(function (Builder $q) use ($term) {
                $q->where('student_code', 'like', $term)
                    ->orWhere('first_name', 'like', $term)
                    ->orWhere('last_name', 'like', $term);
            });
        }

        $students = $studentsQuery
            ->with(['classes', 'photo', 'registeredBy'])
            ->latest('registered_at')
            ->paginate(15, ['*'], 'studentsPage');

        $totalRegisteredStudents = Student::where('institution_id', $institutionId)
            ->where('kind', StudentKind::Institute->value)
            ->count();

        // 3. Classes for enrollment & filtering
        $classes = SchoolClass::where('institution_id', $institutionId)
            ->where('status', 'active')
            ->orderBy('title')
            ->get(['id', 'title', 'capacity']);

        // 4. Student currently viewed in detail modal
        $viewingStudent = null;
        if ($this->viewingStudentId) {
            $viewingStudent = Student::where('institution_id', $institutionId)
                ->where('id', $this->viewingStudentId)
                ->with(['classes', 'guardians', 'emergencyContacts', 'photo', 'registeredBy', 'tokens.issuedBy', 'tokens.revokedBy', 'activeToken', 'statusLogs.changedBy'])
                ->first();
        }

        // 5. Student targeted by status transition modal
        $statusTargetStudent = null;
        if ($this->statusStudentId) {
            $statusTargetStudent = Student::where('institution_id', $institutionId)
                ->where('id', $this->statusStudentId)
                ->first();
        }

        return view('livewire.admin.student-registration-manager', [
            'pendingApplications' => $pendingApplications,
            'pendingApplicationsCount' => $pendingApplicationsCount,
            'students' => $students,
            'totalRegisteredStudents' => $totalRegisteredStudents,
            'classes' => $classes,
            'viewingStudent' => $viewingStudent,
            'statusTargetStudent' => $statusTargetStudent,
        ]);
    }
}
