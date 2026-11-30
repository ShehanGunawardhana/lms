<?php

declare(strict_types=1);

namespace App\Livewire\Auth;

use App\Enums\RoleName;
use App\Enums\StudentStatus;
use App\Models\Student;
use App\Models\User;
use App\Services\QrService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.guest')]
class StudentActivation extends Component
{
    public string $student_code = '';

    public string $dob = '';

    public string $email = '';

    public string $password = '';

    public string $password_confirmation = '';

    public bool $terms_agreed = false;

    /**
     * @return array<string, array<int, string>>
     */
    protected function rules(): array
    {
        return [
            'student_code' => ['required', 'string', 'min:3', 'max:50'],
            'dob' => ['required', 'date', 'before:today'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'terms_agreed' => ['accepted'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'terms_agreed.accepted' => __('You must agree to the institutional code of conduct to activate your account.'),
        ];
    }

    public function activate(): mixed
    {
        $this->validate();

        $institutionId = current_institution_id() ?? 1;
        $cleanCode = strtoupper(trim($this->student_code));

        $student = Student::where('institution_id', $institutionId)
            ->where('student_code', $cleanCode)
            ->first();

        if ($student === null || $student->dob->format('Y-m-d') !== trim($this->dob)) {
            $this->addError('student_code', __('No student record was found matching this Student ID and Date of Birth.'));

            return null;
        }

        // Check if student status allows portal login
        if ($student->status === StudentStatus::Suspended || $student->status === StudentStatus::Left) {
            $this->addError('student_code', __('This student account is currently :status. Please contact administration.', [
                'status' => $student->status->value,
            ]));

            return null;
        }

        // Check if student already has an active account
        if ($student->user_id !== null) {
            $existingUser = User::find($student->user_id);
            if ($existingUser !== null && $existingUser->isActive()) {
                $this->addError('student_code', __('A portal account is already active for this student (:email). Please sign in using your existing credentials.', [
                    'email' => $existingUser->email,
                ]));

                return null;
            }
        }

        // Check if email is already taken by another user
        $cleanEmail = strtolower(trim($this->email));
        $emailUser = User::where('email', $cleanEmail)->first();
        if ($emailUser !== null && (int) $emailUser->id !== (int) $student->user_id) {
            $this->addError('email', __('This email address is already registered to another account.'));

            return null;
        }

        /** @var User $user */
        $user = DB::transaction(function () use ($student, $cleanEmail, $institutionId) {
            if ($student->user_id !== null) {
                /** @var User|null $existingUser */
                $existingUser = User::find($student->user_id);
                if ($existingUser !== null) {
                    $existingUser->update([
                        'email' => $cleanEmail,
                        'password' => Hash::make($this->password),
                        'status' => 'active',
                        'email_verified_at' => now(),
                    ]);
                    $existingUser->assignRole(RoleName::Student->value);

                    return $existingUser;
                }
            }

            // Create new User
            $newUser = User::create([
                'institution_id' => $institutionId,
                'name' => $student->full_name,
                'email' => $cleanEmail,
                'password' => Hash::make($this->password),
                'status' => 'active',
                'email_verified_at' => now(),
            ]);

            $newUser->assignRole(RoleName::Student->value);

            $student->update([
                'user_id' => $newUser->id,
            ]);

            return $newUser;
        });

        // Ensure active QR token exists
        if ($student->activeToken === null) {
            app(QrService::class)->generateToken($student, $user);
        }

        if (function_exists('activity')) {
            activity()
                ->performedOn($student)
                ->causedBy($user)
                ->log('Student account activated by student');
        }

        auth()->login($user);

        session()->flash('status', __('Welcome to your Student Portal, :name! Your account and digital pass are now ready.', [
            'name' => $student->first_name,
        ]));

        return redirect()->route('student.dashboard');
    }

    public function render(): View
    {
        return view('livewire.auth.student-activation', [
            'heading' => __('Activate Student Portal'),
            'subheading' => __('Enter your unique Student ID and registered date of birth to set up your online access.'),
        ]);
    }
}
