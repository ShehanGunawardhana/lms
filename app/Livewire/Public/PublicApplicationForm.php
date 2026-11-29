<?php

declare(strict_types=1);

namespace App\Livewire\Public;

use App\Enums\ApplicationStatus;
use App\Models\Application;
use App\Models\SchoolClass;
use App\Models\User;
use App\Notifications\NewApplicationReceivedNotification;
use App\Services\InstitutionContext;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.public')]
class PublicApplicationForm extends Component
{
    public ?int $selectedClassId = null;

    // Student Information
    public string $student_first_name = '';

    public string $student_last_name = '';

    public string $student_email = '';

    public string $student_phone = '';

    public string $student_dob = '';

    public string $student_gender = '';

    public string $student_address = '';

    public string $previous_school = '';

    // Guardian Information
    public string $guardian_name = '';

    public string $guardian_relationship = 'parent';

    public string $guardian_phone = '';

    public string $guardian_email = '';

    public string $guardian_address = '';

    // Emergency & Medical
    public string $emergency_contact_name = '';

    public string $emergency_contact_phone = '';

    public string $medical_notes = '';

    // Additional Notes
    public string $notes = '';

    // Submission confirmation state
    public bool $submitted = false;

    public ?int $submittedApplicationId = null;

    /**
     * @return array<string, array<int, string>>
     */
    protected function rules(): array
    {
        return [
            'selectedClassId' => ['required', 'integer', 'exists:school_classes,id'],
            'student_first_name' => ['required', 'string', 'min:2', 'max:100'],
            'student_last_name' => ['required', 'string', 'min:2', 'max:100'],
            'student_email' => ['nullable', 'email', 'max:255'],
            'student_phone' => ['nullable', 'string', 'min:7', 'max:30'],
            'student_dob' => ['nullable', 'date', 'before:today'],
            'student_gender' => ['nullable', 'string', 'in:male,female,other'],
            'student_address' => ['nullable', 'string', 'max:500'],
            'previous_school' => ['nullable', 'string', 'max:255'],
            'guardian_name' => ['required', 'string', 'min:2', 'max:255'],
            'guardian_relationship' => ['required', 'string', 'max:50'],
            'guardian_phone' => ['required', 'string', 'min:7', 'max:30'],
            'guardian_email' => ['nullable', 'email', 'max:255'],
            'guardian_address' => ['nullable', 'string', 'max:500'],
            'emergency_contact_name' => ['nullable', 'string', 'max:255'],
            'emergency_contact_phone' => ['nullable', 'string', 'max:30'],
            'medical_notes' => ['nullable', 'string', 'max:1000'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function mount(?int $classId = null): void
    {
        $institutionId = app(InstitutionContext::class)->id() ?? 1;

        if ($classId !== null) {
            $class = SchoolClass::where('institution_id', $institutionId)
                ->where('status', 'active')
                ->find($classId);

            if ($class) {
                $this->selectedClassId = $class->id;
            }
        }

        // Pre-fill user data if authenticated
        if (auth()->check()) {
            /** @var User $user */
            $user = auth()->user();

            if ($user->hasRole('parent') || $user->hasRole('guardian')) {
                $this->guardian_name = $user->name;
                $this->guardian_email = $user->email;
                $this->guardian_phone = (string) ($user->phone ?? '');
            } else {
                $names = explode(' ', $user->name, 2);
                $this->student_first_name = $names[0];
                $this->student_last_name = $names[1] ?? '';
                $this->student_email = $user->email;
                $this->student_phone = (string) ($user->phone ?? '');
            }
        }
    }

    public function selectClass(int $classId): void
    {
        $institutionId = app(InstitutionContext::class)->id() ?? 1;

        $class = SchoolClass::where('institution_id', $institutionId)
            ->where('status', 'active')
            ->find($classId);

        if ($class) {
            $this->selectedClassId = $class->id;
        }
    }

    public function submit(): void
    {
        $this->validate();

        $institutionId = app(InstitutionContext::class)->id() ?? 1;

        /** @var SchoolClass|null $class */
        $class = SchoolClass::where('institution_id', $institutionId)
            ->where('status', 'active')
            ->with('teacher')
            ->find($this->selectedClassId);

        if (! $class) {
            abort(404);
        }

        $application = Application::create([
            'institution_id' => $class->institution_id,
            'class_id' => $class->id,
            'user_id' => auth()->id(),
            'application_number' => Application::generateApplicationNumber($class->institution_id),
            'status' => ApplicationStatus::Applied,
            'student_first_name' => trim($this->student_first_name),
            'student_last_name' => trim($this->student_last_name),
            'student_email' => $this->student_email ? trim($this->student_email) : null,
            'student_phone' => $this->student_phone ? trim($this->student_phone) : null,
            'student_dob' => $this->student_dob ? Carbon::parse($this->student_dob) : null,
            'student_gender' => $this->student_gender ?: null,
            'student_address' => $this->student_address ? trim($this->student_address) : null,
            'previous_school' => $this->previous_school ? trim($this->previous_school) : null,
            'guardian_name' => trim($this->guardian_name),
            'guardian_relationship' => trim($this->guardian_relationship),
            'guardian_phone' => trim($this->guardian_phone),
            'guardian_email' => $this->guardian_email ? trim($this->guardian_email) : null,
            'guardian_address' => $this->guardian_address ? trim($this->guardian_address) : null,
            'emergency_contact_name' => $this->emergency_contact_name ? trim($this->emergency_contact_name) : null,
            'emergency_contact_phone' => $this->emergency_contact_phone ? trim($this->emergency_contact_phone) : null,
            'medical_notes' => $this->medical_notes ? trim($this->medical_notes) : null,
            'notes' => $this->notes ? trim($this->notes) : null,
        ]);

        // Notify the lecturer if assigned
        if ($class->teacher) {
            $class->teacher->notify(new NewApplicationReceivedNotification($application));
        }

        // Audit log
        audit(
            'application.submitted',
            "Applicant {$application->student_full_name} submitted application {$application->application_number} for class {$class->title}",
            $application,
            [
                'application_id' => $application->id,
                'application_number' => $application->application_number,
                'class_id' => $class->id,
                'class_title' => $class->title,
                'lecturer_id' => $class->teacher_id,
            ]
        );

        $this->submitted = true;
        $this->submittedApplicationId = $application->id;

        session()->flash('success', __('Your admission application has been successfully submitted!'));
    }

    public function startNewApplication(): void
    {
        $this->reset([
            'submitted',
            'submittedApplicationId',
            'student_first_name',
            'student_last_name',
            'student_email',
            'student_phone',
            'student_dob',
            'student_gender',
            'student_address',
            'previous_school',
            'medical_notes',
            'notes',
        ]);
    }

    public function render(): View
    {
        $institutionId = app(InstitutionContext::class)->id() ?? 1;

        $availableClasses = SchoolClass::where('institution_id', $institutionId)
            ->where('status', 'active')
            ->with(['teacher.teacherProfile.photo'])
            ->orderBy('title')
            ->get();

        $selectedClass = null;
        if ($this->selectedClassId !== null) {
            $selectedClass = $availableClasses->firstWhere('id', $this->selectedClassId);
        }

        $submittedApp = null;
        if ($this->submitted && $this->submittedApplicationId !== null) {
            $submittedApp = Application::with('schoolClass.teacher')->find($this->submittedApplicationId);
        }

        return view('livewire.public.public-application-form', [
            'availableClasses' => $availableClasses,
            'selectedClass' => $selectedClass,
            'submittedApplication' => $submittedApp,
        ]);
    }
}
