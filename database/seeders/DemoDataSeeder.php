<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\ActivityStatus;
use App\Enums\AnnouncementScope;
use App\Enums\AssignmentStatus;
use App\Enums\AttendanceMethod;
use App\Enums\AttendanceStatus;
use App\Enums\ChatThreadStatus;
use App\Enums\ClassKind;
use App\Enums\EnrollmentStatus;
use App\Enums\MaterialKind;
use App\Enums\MaterialVisibility;
use App\Enums\PaymentStatus;
use App\Enums\QuestionDifficulty;
use App\Enums\QuestionType;
use App\Enums\QuizMode;
use App\Enums\QuizShowAnswersPolicy;
use App\Enums\QuizStatus;
use App\Enums\RoleName;
use App\Enums\StudentKind;
use App\Enums\StudentStatus;
use App\Models\AcademicYear;
use App\Models\Activity;
use App\Models\Announcement;
use App\Models\Assignment;
use App\Models\AttendanceRecord;
use App\Models\AuthorizedPickup;
use App\Models\Batch;
use App\Models\ChatMessage;
use App\Models\ChatThread;
use App\Models\ChildRegistration;
use App\Models\ClassSchedule;
use App\Models\ClassSession;
use App\Models\EmergencyContact;
use App\Models\Guardian;
use App\Models\Institution;
use App\Models\LearningMaterial;
use App\Models\ParentProfile;
use App\Models\Payment;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Models\Quiz;
use App\Models\QuizQuestion;
use App\Models\Receipt;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\TeacherProfile;
use App\Models\Term;
use App\Models\User;
use App\Services\InstitutionContext;
use App\Services\QrService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DemoDataSeeder extends Seeder
{
    /**
     * Populate an idempotent demonstration dataset covering every portal role and workflow (§16, T-16.6).
     */
    public function run(): void
    {
        $this->call([
            RolesAndPermissionsSeeder::class,
            SuperAdminSeeder::class,
        ]);

        /** @var Institution $institution */
        $institution = Institution::where('slug', 'premier-academy')->firstOrFail();
        app(InstitutionContext::class)->set($institution);

        $superAdmin = User::where('email', 'superadmin@portal.local')->firstOrFail();
        $today = now();
        $monthStart = $today->copy()->startOfMonth()->toDateString();

        // 1. Seed Staff, Teacher, Parent, Student & Operational Demo Users
        $admin = $this->seedUser($institution, 'admin@portal.local', 'Campus Admin', RoleName::Admin, (string) config('portal.passwords.admin', 'password'), withTwoFactor: true);
        $nurseryTeacher = $this->seedUser($institution, 'teacher@portal.local', 'Ms. Clara Fernando', RoleName::Teacher, (string) config('portal.passwords.teacher', 'password'));
        $lecturer = $this->seedUser($institution, 'lecturer@portal.local', 'Dr. Arjuna Silva', RoleName::Teacher, (string) config('portal.passwords.teacher', 'password'));
        $parentUser = $this->seedUser($institution, 'parent@portal.local', 'Nadia Perera', RoleName::Parent, (string) config('portal.passwords.parent', 'password'));
        $studentUser = $this->seedUser($institution, 'student@portal.local', 'Maya Perera', RoleName::Student, (string) config('portal.passwords.student', 'password'));
        $cashier = $this->seedUser($institution, 'cashier@portal.local', 'Kamal Jayasinghe', RoleName::Cashier, (string) config('portal.passwords.cashier', 'password'), withTwoFactor: true);
        $printingStaff = $this->seedUser($institution, 'printing@portal.local', 'Ruwan Kumara', RoleName::PrintingStaff, (string) config('portal.passwords.printing_staff', 'password'), withTwoFactor: true);
        $marshal = $this->seedUser($institution, 'marshal@portal.local', 'Suresh Bandara', RoleName::AttendanceMarshal, (string) config('portal.passwords.admin', 'password'), withTwoFactor: true);

        // 2. Teacher Portfolios (Published for Public Directory §5.5)
        TeacherProfile::updateOrCreate(
            ['institution_id' => $institution->id, 'user_id' => $nurseryTeacher->id],
            [
                'headline' => 'Early Childhood & Montessori Specialist',
                'bio' => '10+ years nurturing playful sensory discovery and foundational literacy for preschoolers.',
                'qualifications' => 'B.Ed. Early Childhood Education',
                'subjects' => ['Playgroup Sensory', 'Early Numeracy', 'Creative Art'],
                'portfolio_status' => 'published',
                'published_at' => $today,
            ]
        );

        TeacherProfile::updateOrCreate(
            ['institution_id' => $institution->id, 'user_id' => $lecturer->id],
            [
                'headline' => 'Senior Physics & Mechanics Lecturer',
                'bio' => 'Specializing in clear conceptual physics, live lab demonstrations, and exam problem-solving.',
                'qualifications' => 'Ph.D. Applied Physics',
                'subjects' => ['Physics', 'Applied Mechanics'],
                'portfolio_status' => 'published',
                'published_at' => $today,
            ]
        );

        // 3. Academic Year, Term & Batch (§7.1)
        $academicYear = AcademicYear::firstOrCreate(
            ['institution_id' => $institution->id, 'code' => '2026-AY'],
            [
                'name' => '2026 Academic Year',
                'starts_on' => '2026-01-01',
                'ends_on' => '2026-12-31',
                'is_current' => true,
                'status' => 'active',
                'description' => 'Primary institute and nursery academic cycle.',
            ]
        );

        Term::firstOrCreate(
            ['institution_id' => $institution->id, 'academic_year_id' => $academicYear->id, 'name' => 'Term 1'],
            [
                'starts_on' => '2026-01-05',
                'ends_on' => '2026-04-30',
                'is_current' => true,
            ]
        );

        $batch = Batch::firstOrCreate(
            ['institution_id' => $institution->id, 'code' => 'BATCH-2026-A'],
            [
                'academic_year_id' => $academicYear->id,
                'name' => '2026 Cohort A',
                'kind' => ClassKind::InstituteClass->value,
                'status' => 'active',
                'description' => 'Main weekday/weekend cohort.',
            ]
        );

        // 4. Nursery Class & Institute Class
        $nurseryClass = SchoolClass::firstOrCreate(
            ['institution_id' => $institution->id, 'title' => 'Sunshine Playgroup'],
            [
                'academic_year_id' => $academicYear->id,
                'teacher_id' => $nurseryTeacher->id,
                'subject' => 'Early Years',
                'kind' => ClassKind::NurseryGroup,
                'fee_amount' => 4500.00,
                'capacity' => 20,
                'room' => 'Nursery Wing A',
                'description' => 'Morning sensory play, storytelling, and early motor skills.',
                'status' => 'active',
            ]
        );

        $physicsClass = SchoolClass::firstOrCreate(
            ['institution_id' => $institution->id, 'title' => 'A/L Physics — Theory & Practicals'],
            [
                'academic_year_id' => $academicYear->id,
                'batch_id' => $batch->id,
                'teacher_id' => $lecturer->id,
                'subject' => 'Physics',
                'kind' => ClassKind::InstituteClass,
                'fee_amount' => 6000.00,
                'capacity' => 60,
                'room' => 'Hall 201',
                'description' => 'Comprehensive theory lessons, printable tutes, and timed MCQ reviews.',
                'status' => 'active',
            ]
        );

        // 5. Weekly Schedules & Today's Live Session
        $weekday = (int) $today->dayOfWeekIso;
        $schedule = ClassSchedule::firstOrCreate(
            [
                'institution_id' => $institution->id,
                'class_id' => $physicsClass->id,
                'weekday' => $weekday,
                'starts_at' => '09:00:00',
            ],
            [
                'ends_at' => '11:00:00',
                'room' => 'Hall 201',
            ]
        );

        $todayDate = $today->toDateString();
        $todaySession = ClassSession::where('class_id', $physicsClass->id)
            ->whereDate('date', $todayDate)
            ->where('starts_at', '09:00:00')
            ->first()
            ?? ClassSession::create([
                'institution_id' => $institution->id,
                'class_id' => $physicsClass->id,
                'schedule_id' => $schedule->id,
                'title' => 'Kinematics & Motion Graphs',
                'date' => $todayDate,
                'starts_at' => '09:00:00',
                'ends_at' => '11:00:00',
                'room' => 'Hall 201',
                'status' => 'scheduled',
            ]);

        // 6. Parent Profile, Guardian & Two Demo Students (Nursery + Institute)
        $guardian = Guardian::firstOrCreate(
            ['institution_id' => $institution->id, 'user_id' => $parentUser->id],
            [
                'address' => '28 Flower Road, Colombo 07',
                'relationship' => 'mother',
            ]
        );

        ParentProfile::updateOrCreate(
            ['institution_id' => $institution->id, 'user_id' => $parentUser->id],
            [
                'relationship' => 'mother',
                'secondary_phone' => '+94112691234',
                'emergency_contact_name' => 'Dinesh Perera',
                'emergency_contact_phone' => '+94772223344',
                'consent_terms' => true,
                'consent_child_safety' => true,
                'consent_photo' => true,
                'consented_at' => $today,
                'reviewed_by' => $admin->id,
                'reviewed_at' => $today,
            ]
        );

        $nurseryStudent = Student::firstOrCreate(
            ['institution_id' => $institution->id, 'student_code' => 'STU-26-1001'],
            [
                'first_name' => 'Oliver',
                'last_name' => 'Perera',
                'dob' => '2022-03-18',
                'gender' => 'male',
                'status' => StudentStatus::Active,
                'kind' => StudentKind::Nursery,
                'allergies' => 'Mild sensitivity to strawberries',
                'blood_group' => 'O+',
                'registered_by' => $admin->id,
                'registered_at' => $today,
            ]
        );

        $instituteStudent = Student::firstOrCreate(
            ['institution_id' => $institution->id, 'student_code' => 'STU-26-1002'],
            [
                'user_id' => $studentUser->id,
                'first_name' => 'Maya',
                'last_name' => 'Perera',
                'dob' => '2008-08-22',
                'gender' => 'female',
                'status' => StudentStatus::Active,
                'kind' => StudentKind::Institute,
                'blood_group' => 'A+',
                'registered_by' => $admin->id,
                'registered_at' => $today,
            ]
        );

        $nurseryStudent->guardians()->syncWithoutDetaching([
            $guardian->id => ['institution_id' => $institution->id, 'relationship' => 'mother', 'is_primary' => true],
        ]);
        $instituteStudent->guardians()->syncWithoutDetaching([
            $guardian->id => ['institution_id' => $institution->id, 'relationship' => 'mother', 'is_primary' => true],
        ]);

        // Safety & Pickups for Nursery Child
        EmergencyContact::firstOrCreate(
            ['institution_id' => $institution->id, 'student_id' => $nurseryStudent->id, 'phone_primary' => '+94772223344'],
            [
                'name' => 'Dinesh Perera',
                'relationship' => 'father',
                'priority' => 1,
                'notes' => 'Primary backup emergency guardian.',
            ]
        );

        AuthorizedPickup::firstOrCreate(
            ['institution_id' => $institution->id, 'student_id' => $nurseryStudent->id, 'phone' => '+94773334455'],
            [
                'name' => 'Grandma Sita',
                'relationship' => 'grandmother',
                'is_active' => true,
                'notes' => 'Carries printed pickup card.',
            ]
        );

        // Enrollments
        $nurseryStudent->classes()->syncWithoutDetaching([
            $nurseryClass->id => [
                'institution_id' => $institution->id,
                'status' => EnrollmentStatus::Active->value,
                'source' => 'admin',
                'enrolled_at' => $today,
            ],
        ]);
        $instituteStudent->classes()->syncWithoutDetaching([
            $physicsClass->id => [
                'institution_id' => $institution->id,
                'status' => EnrollmentStatus::Active->value,
                'source' => 'admin',
                'enrolled_at' => $today,
            ],
        ]);

        // Active QR Card Tokens (§7.3)
        $qrService = app(QrService::class);
        if ($nurseryStudent->activeToken()->doesntExist()) {
            $qrService->generateToken($nurseryStudent, $admin);
        }
        if ($instituteStudent->activeToken()->doesntExist()) {
            $qrService->generateToken($instituteStudent, $admin);
        }

        // 7. Nursery Activity, Materials, Assignment & Quiz
        Activity::firstOrCreate(
            ['institution_id' => $institution->id, 'class_id' => $nurseryClass->id, 'title' => 'Rainbow Color Sorting Craft'],
            [
                'created_by' => $nurseryTeacher->id,
                'description' => 'Collect and sort 5 household objects by color with a parent.',
                'instructions' => 'Group red, blue, yellow, and green objects and upload a photo.',
                'age_group' => '3-4 yrs',
                'status' => ActivityStatus::Published,
                'publish_date' => $today->copy()->subDay(),
                'deadline' => $today->copy()->addDays(5),
                'allow_late' => true,
            ]
        );

        LearningMaterial::firstOrCreate(
            ['institution_id' => $institution->id, 'class_id' => $physicsClass->id, 'title' => 'Physics Module 01: Kinematics Handout'],
            [
                'session_id' => $todaySession->id,
                'description' => 'Printable lecture tute covering displacement, velocity, and acceleration graphs.',
                'kind' => MaterialKind::Note,
                'content' => 'Module 01 study notes for printing counter and student library.',
                'visibility' => MaterialVisibility::PaidOnly,
                'is_printable' => true,
                'is_downloadable' => true,
                'month' => $monthStart,
                'sort' => 1,
                'created_by' => $lecturer->id,
            ]
        );

        LearningMaterial::firstOrCreate(
            ['institution_id' => $institution->id, 'class_id' => $physicsClass->id, 'title' => 'Course Syllabus & Study Guide (Preview)'],
            [
                'description' => 'Free syllabus overview available to all enrolled students.',
                'kind' => MaterialKind::Note,
                'content' => 'Welcome to A/L Physics! Review weekly schedules and exam tips.',
                'visibility' => MaterialVisibility::Preview,
                'is_printable' => false,
                'is_downloadable' => true,
                'month' => $monthStart,
                'sort' => 0,
                'created_by' => $lecturer->id,
            ]
        );

        Assignment::firstOrCreate(
            ['institution_id' => $institution->id, 'class_id' => $physicsClass->id, 'title' => 'Kinematics Problem Set #1'],
            [
                'created_by' => $lecturer->id,
                'description' => 'Solve questions 1 to 10 from the kinematics worksheet.',
                'instructions' => 'Upload your worked solutions as a single PDF (max 10 MB).',
                'status' => AssignmentStatus::Published,
                'allowed_file_types' => ['pdf', 'jpg', 'png'],
                'max_file_size_mb' => 10,
                'deadline' => $today->copy()->addDays(7),
                'allow_late' => true,
                'resubmission_limit' => 2,
                'total_marks' => 100,
                'pass_marks' => 40,
            ]
        );

        $quiz = Quiz::firstOrCreate(
            ['institution_id' => $institution->id, 'class_id' => $physicsClass->id, 'title' => 'Units & Measurements Quick Check'],
            [
                'created_by' => $lecturer->id,
                'description' => 'Short self-paced check covering SI units and dimensional analysis.',
                'instructions' => 'Select the best answer for each question.',
                'mode' => QuizMode::Standard,
                'status' => QuizStatus::Published,
                'time_limit_minutes' => 15,
                'max_attempts' => 3,
                'pass_percentage' => 50,
                'total_marks' => 10,
                'shuffle_questions' => false,
                'shuffle_options' => true,
                'allow_negative_marking' => false,
                'show_answers_policy' => QuizShowAnswersPolicy::AfterSubmission,
            ]
        );

        $q1 = Question::firstOrCreate(
            ['institution_id' => $institution->id, 'title' => 'SI Unit of Force'],
            [
                'created_by' => $lecturer->id,
                'type' => QuestionType::SingleChoice,
                'question_text' => 'What is the SI derived unit of force?',
                'explanation' => '1 Newton equals 1 kg·m/s².',
                'difficulty' => QuestionDifficulty::Easy,
                'default_marks' => 5,
                'default_penalty_marks' => 0,
                'is_active' => true,
            ]
        );
        if ($q1->options()->doesntExist()) {
            QuestionOption::create(['question_id' => $q1->id, 'option_text' => 'Newton (N)', 'is_correct' => true, 'order_position' => 1]);
            QuestionOption::create(['question_id' => $q1->id, 'option_text' => 'Joule (J)', 'is_correct' => false, 'order_position' => 2]);
            QuestionOption::create(['question_id' => $q1->id, 'option_text' => 'Watt (W)', 'is_correct' => false, 'order_position' => 3]);
        }
        QuizQuestion::firstOrCreate(
            ['quiz_id' => $quiz->id, 'question_id' => $q1->id],
            ['order_position' => 1, 'marks' => 5, 'penalty_marks' => 0]
        );

        $q2 = Question::firstOrCreate(
            ['institution_id' => $institution->id, 'title' => 'Vector Quantity Example'],
            [
                'created_by' => $lecturer->id,
                'type' => QuestionType::SingleChoice,
                'question_text' => 'Which of the following is a vector quantity?',
                'explanation' => 'Velocity has both magnitude and direction.',
                'difficulty' => QuestionDifficulty::Easy,
                'default_marks' => 5,
                'default_penalty_marks' => 0,
                'is_active' => true,
            ]
        );
        if ($q2->options()->doesntExist()) {
            QuestionOption::create(['question_id' => $q2->id, 'option_text' => 'Velocity', 'is_correct' => true, 'order_position' => 1]);
            QuestionOption::create(['question_id' => $q2->id, 'option_text' => 'Mass', 'is_correct' => false, 'order_position' => 2]);
            QuestionOption::create(['question_id' => $q2->id, 'option_text' => 'Temperature', 'is_correct' => false, 'order_position' => 3]);
        }
        QuizQuestion::firstOrCreate(
            ['quiz_id' => $quiz->id, 'question_id' => $q2->id],
            ['order_position' => 2, 'marks' => 5, 'penalty_marks' => 0]
        );

        // 8. Sample Approved Payment + Receipt & Pending Cashier Queue Slip
        $paidPayment = Payment::firstOrCreate(
            [
                'institution_id' => $institution->id,
                'student_id' => $instituteStudent->id,
                'class_id' => $physicsClass->id,
                'reference_no' => 'DEMO-REF-PAID-01',
            ],
            [
                'month' => $monthStart,
                'base_amount' => 6000.00,
                'discount_amount' => 0.00,
                'amount' => 6000.00,
                'status' => PaymentStatus::Paid,
                'notes' => 'Seeded cleared monthly fee for print counter and material unlock.',
                'submitted_by' => $parentUser->id,
                'submitted_at' => $today->copy()->subDays(2),
                'reviewed_by' => $cashier->id,
                'reviewed_at' => $today->copy()->subDay(),
            ]
        );

        Receipt::firstOrCreate(
            ['payment_id' => $paidPayment->id],
            [
                'institution_id' => $institution->id,
                'number' => 'RCP-2026-DEMO-0001',
                'issued_at' => $today->copy()->subDay(),
            ]
        );

        Payment::firstOrCreate(
            [
                'institution_id' => $institution->id,
                'student_id' => $nurseryStudent->id,
                'class_id' => $nurseryClass->id,
                'reference_no' => 'DEMO-REF-PENDING-02',
            ],
            [
                'month' => $monthStart,
                'base_amount' => 4500.00,
                'discount_amount' => 0.00,
                'amount' => 4500.00,
                'status' => PaymentStatus::Pending,
                'notes' => 'Bank transfer slip awaiting cashier verification.',
                'submitted_by' => $parentUser->id,
                'submitted_at' => $today,
            ]
        );

        // 9. Attendance Sample & Welcome Announcement
        AttendanceRecord::firstOrCreate(
            ['session_id' => $todaySession->id, 'student_id' => $instituteStudent->id],
            [
                'institution_id' => $institution->id,
                'status' => AttendanceStatus::Present,
                'scanned_at' => $today,
                'scanned_by' => $marshal->id,
                'method' => AttendanceMethod::Qr,
            ]
        );

        Announcement::firstOrCreate(
            ['institution_id' => $institution->id, 'title' => 'Welcome to Premier Learning Institute & Nursery'],
            [
                'scope' => AnnouncementScope::Everyone,
                'body' => 'Our portal is live for attendance QR passes, printable handouts, fee receipts, and family updates.',
                'is_pinned' => true,
                'publish_at' => $today,
                'sent_at' => $today,
                'recipients_count' => 8,
                'created_by' => $superAdmin->id,
            ]
        );

        // 10. Sample 1:1 Chat Conversations & Pending Parent Application for Admin Queue
        $nurseryThread = ChatThread::firstOrCreate(
            [
                'thread_key' => ChatThread::buildThreadKey(
                    $institution->id,
                    $nurseryClass->id,
                    $nurseryStudent->id,
                    $nurseryTeacher->id,
                    $parentUser->id
                ),
            ],
            [
                'institution_id' => $institution->id,
                'class_id' => $nurseryClass->id,
                'student_id' => $nurseryStudent->id,
                'teacher_id' => $nurseryTeacher->id,
                'guardian_user_id' => $parentUser->id,
                'status' => ChatThreadStatus::Active,
                'last_message_at' => $today,
            ]
        );
        if ($nurseryThread->messages()->doesntExist()) {
            ChatMessage::create([
                'institution_id' => $institution->id,
                'thread_id' => $nurseryThread->id,
                'sender_id' => $nurseryTeacher->id,
                'body' => 'Hello Nadia! Oliver enjoyed the color sorting craft today. Feel free to upload his home activity photo when ready.',
            ]);
        }

        $studentThread = ChatThread::firstOrCreate(
            [
                'thread_key' => ChatThread::buildThreadKey(
                    $institution->id,
                    $physicsClass->id,
                    $instituteStudent->id,
                    $lecturer->id,
                    null
                ),
            ],
            [
                'institution_id' => $institution->id,
                'class_id' => $physicsClass->id,
                'student_id' => $instituteStudent->id,
                'teacher_id' => $lecturer->id,
                'guardian_user_id' => null,
                'status' => ChatThreadStatus::Active,
                'last_message_at' => $today,
            ]
        );
        if ($studentThread->messages()->doesntExist()) {
            ChatMessage::create([
                'institution_id' => $institution->id,
                'thread_id' => $studentThread->id,
                'sender_id' => $lecturer->id,
                'body' => 'Hi Maya, Module 01 handout and the Units quick check quiz are published. Reach out here if you have questions.',
            ]);
        }

        $pendingParent = User::firstOrCreate(
            ['email' => 'pending.parent@portal.local'],
            [
                'institution_id' => $institution->id,
                'name' => 'Roshan Jayawardena',
                'phone' => '+94775556677',
                'password' => Hash::make((string) config('portal.passwords.parent', 'password')),
                'status' => 'pending',
                'locale' => 'en',
                'email_verified_at' => now(),
            ]
        );
        $pendingParent->syncRoles([RoleName::Parent->value]);

        $pendingProfile = ParentProfile::firstOrCreate(
            ['institution_id' => $institution->id, 'user_id' => $pendingParent->id],
            [
                'relationship' => 'father',
                'emergency_contact_name' => 'Amaya Jayawardena',
                'emergency_contact_phone' => '+94778889900',
                'consent_terms' => true,
                'consent_child_safety' => true,
                'consent_photo' => true,
                'consented_at' => $today,
            ]
        );

        ChildRegistration::firstOrCreate(
            ['institution_id' => $institution->id, 'parent_profile_id' => $pendingProfile->id, 'first_name' => 'Liam'],
            [
                'last_name' => 'Jayawardena',
                'dob' => '2022-09-12',
                'gender' => 'male',
                'nursery_group' => 'Playgroup',
            ]
        );
    }

    private function seedUser(
        Institution $institution,
        string $email,
        string $name,
        RoleName $role,
        string $plainPassword,
        bool $withTwoFactor = false
    ): User {
        /** @var User $user */
        $user = User::firstOrCreate(
            ['email' => $email],
            [
                'institution_id' => $institution->id,
                'name' => $name,
                'password' => Hash::make($plainPassword),
                'status' => 'active',
                'locale' => 'en',
                'email_verified_at' => now(),
                'phone_verified_at' => now(),
                'two_factor_secret' => $withTwoFactor ? encrypt('JBSWY3DPEHPK3PXP') : null,
                'two_factor_confirmed_at' => $withTwoFactor ? now() : null,
            ]
        );

        $user->syncRoles([$role->value]);

        return $user;
    }
}
