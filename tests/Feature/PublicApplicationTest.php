<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ApplicationStatus;
use App\Enums\PortfolioStatus;
use App\Enums\RoleName;
use App\Livewire\Public\ClassCatalog;
use App\Livewire\Public\LecturerPortfolioPage;
use App\Livewire\Public\PublicApplicationForm;
use App\Models\Application;
use App\Models\Institution;
use App\Models\SchoolClass;
use App\Models\TeacherProfile;
use App\Models\User;
use App\Notifications\NewApplicationReceivedNotification;
use App\Services\InstitutionContext;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class PublicApplicationTest extends TestCase
{
    use RefreshDatabase;

    private Institution $institution;

    private User $lecturer;

    private SchoolClass $schoolClass;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->institution = Institution::create([
            'name' => 'Colombo Royal Academy',
            'slug' => 'colombo-royal',
            'code' => 'CRA',
            'type' => 'institute',
            'is_active' => true,
        ]);
        app(InstitutionContext::class)->set($this->institution);

        $this->lecturer = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Prof. Sunil Silva',
            'email' => 'sunil@cra.edu',
            'status' => 'active',
            'two_factor_secret' => 'secret123',
            'two_factor_confirmed_at' => now(),
        ]);
        $this->lecturer->assignRole(RoleName::Teacher->value);

        $this->schoolClass = SchoolClass::create([
            'institution_id' => $this->institution->id,
            'teacher_id' => $this->lecturer->id,
            'title' => 'Advanced Level Pure Mathematics 2026',
            'subject' => 'Mathematics',
            'kind' => 'institute_class',
            'fee_amount' => 4500.00,
            'capacity' => 50,
            'room' => 'Hall A-1',
            'status' => 'active',
        ]);
    }

    public function test_visitor_can_view_public_application_page(): void
    {
        $this->get(route('public.apply'))
            ->assertOk()
            ->assertSee('Apply for Class Admission')
            ->assertSee('Advanced Level Pure Mathematics 2026');

        Livewire::test(PublicApplicationForm::class)
            ->assertSee('Choose Active Class')
            ->assertSee('Student / Applicant Information')
            ->assertSee('Parent / Guardian Details');
    }

    public function test_visitor_can_view_public_application_page_with_preselected_class(): void
    {
        $this->get(route('public.apply', ['classId' => $this->schoolClass->id]))
            ->assertOk()
            ->assertSee('Advanced Level Pure Mathematics 2026')
            ->assertSee('Prof. Sunil Silva');

        Livewire::test(PublicApplicationForm::class, ['classId' => $this->schoolClass->id])
            ->assertSet('selectedClassId', $this->schoolClass->id)
            ->assertSee('Change Class');
    }

    public function test_submitting_application_creates_application_record_with_applied_status(): void
    {
        Notification::fake();

        Livewire::test(PublicApplicationForm::class, ['classId' => $this->schoolClass->id])
            ->set('student_first_name', 'Sandun')
            ->set('student_last_name', 'Bandara')
            ->set('student_email', 'sandun@student.lk')
            ->set('student_phone', '0771234567')
            ->set('student_dob', '2008-05-14')
            ->set('student_gender', 'male')
            ->set('student_address', '124 Galle Road, Colombo 03')
            ->set('previous_school', 'Ananda College')
            ->set('guardian_name', 'Ranjith Bandara')
            ->set('guardian_relationship', 'father')
            ->set('guardian_phone', '0719876543')
            ->set('guardian_email', 'ranjith@parent.lk')
            ->set('guardian_address', '124 Galle Road, Colombo 03')
            ->set('emergency_contact_name', 'Malkanthi Bandara')
            ->set('emergency_contact_phone', '0723456789')
            ->set('medical_notes', 'Mild dust allergy')
            ->set('notes', 'Looking forward to scoring an A in Combined Maths!')
            ->call('submit')
            ->assertHasNoErrors()
            ->assertSet('submitted', true)
            ->assertSee('Application Submitted Successfully!')
            ->assertSee('Sandun Bandara');

        /** @var Application $application */
        $application = Application::where('class_id', $this->schoolClass->id)->first();
        expect($application)->not->toBeNull();
        expect($application->status)->toBe(ApplicationStatus::Applied);
        expect($application->student_first_name)->toBe('Sandun');
        expect($application->student_last_name)->toBe('Bandara');
        expect($application->student_full_name)->toBe('Sandun Bandara');
        expect($application->guardian_name)->toBe('Ranjith Bandara');
        expect($application->guardian_phone)->toBe('0719876543');
        expect($application->application_number)->toStartWith('APP-');
        expect($application->institution_id)->toBe($this->institution->id);

        Notification::assertSentTo($this->lecturer, NewApplicationReceivedNotification::class);
    }

    public function test_submitting_application_notifies_assigned_class_lecturer(): void
    {
        Notification::fake();

        Livewire::test(PublicApplicationForm::class)
            ->set('selectedClassId', $this->schoolClass->id)
            ->set('student_first_name', 'Kamal')
            ->set('student_last_name', 'Fernando')
            ->set('guardian_name', 'Nimal Fernando')
            ->set('guardian_relationship', 'father')
            ->set('guardian_phone', '0772223344')
            ->call('submit')
            ->assertHasNoErrors();

        Notification::assertSentTo($this->lecturer, function (NewApplicationReceivedNotification $notification) {
            return $notification->application->student_full_name === 'Kamal Fernando'
                && $notification->application->class_id === $this->schoolClass->id;
        });
    }

    public function test_application_without_assigned_lecturer_succeeds_safely(): void
    {
        Notification::fake();

        $unassignedClass = SchoolClass::create([
            'institution_id' => $this->institution->id,
            'teacher_id' => null,
            'title' => 'General English Enrichment',
            'subject' => 'English',
            'kind' => 'institute_class',
            'fee_amount' => 3000.00,
            'capacity' => 30,
            'status' => 'active',
        ]);

        Livewire::test(PublicApplicationForm::class, ['classId' => $unassignedClass->id])
            ->set('student_first_name', 'Ruwan')
            ->set('student_last_name', 'Wijesinghe')
            ->set('guardian_name', 'Sunethra Wijesinghe')
            ->set('guardian_relationship', 'mother')
            ->set('guardian_phone', '0715556677')
            ->call('submit')
            ->assertHasNoErrors()
            ->assertSet('submitted', true);

        expect(Application::where('class_id', $unassignedClass->id)->count())->toBe(1);
        Notification::assertNothingSent();
    }

    public function test_validation_rules_for_required_fields(): void
    {
        Livewire::test(PublicApplicationForm::class)
            ->set('selectedClassId', null)
            ->set('student_first_name', '')
            ->set('student_last_name', '')
            ->set('guardian_name', '')
            ->set('guardian_phone', '')
            ->call('submit')
            ->assertHasErrors([
                'selectedClassId',
                'student_first_name',
                'student_last_name',
                'guardian_name',
                'guardian_phone',
            ]);
    }

    public function test_authenticated_user_prefills_details(): void
    {
        $parentUser = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Chandana Jayawardena',
            'email' => 'chandana@family.lk',
            'phone' => '0778889900',
            'status' => 'active',
        ]);
        $parentUser->assignRole(RoleName::Parent->value);

        $this->actingAs($parentUser);

        Livewire::test(PublicApplicationForm::class)
            ->assertSet('guardian_name', 'Chandana Jayawardena')
            ->assertSet('guardian_email', 'chandana@family.lk')
            ->assertSet('guardian_phone', '0778889900');
    }

    public function test_submitting_from_class_catalog_modal_creates_application_and_notifies_lecturer(): void
    {
        Notification::fake();

        Livewire::test(ClassCatalog::class)
            ->call('openApplyModal', $this->schoolClass->id)
            ->set('applicantName', 'Anura Kumara')
            ->set('applicantEmail', 'anura@example.lk')
            ->set('applicantPhone', '0779998877')
            ->set('applicationNotes', 'Eager to study calculus')
            ->call('submitApplication')
            ->assertHasNoErrors()
            ->assertSet('showApplyModal', false);

        /** @var Application $app */
        $app = Application::where('class_id', $this->schoolClass->id)->latest()->first();
        expect($app)->not->toBeNull();
        expect($app->student_first_name)->toBe('Anura');
        expect($app->student_last_name)->toBe('Kumara');
        expect($app->guardian_phone)->toBe('0779998877');
        expect($app->notes)->toBe('Eager to study calculus');

        Notification::assertSentTo($this->lecturer, NewApplicationReceivedNotification::class);
    }

    public function test_submitting_from_lecturer_portfolio_modal_creates_application_and_notifies_lecturer(): void
    {
        Notification::fake();

        $profile = TeacherProfile::create([
            'institution_id' => $this->institution->id,
            'user_id' => $this->lecturer->id,
            'headline' => 'Senior Mathematics Lecturer',
            'bio' => '20+ years guiding students to top island ranks.',
            'portfolio_status' => PortfolioStatus::Published->value,
            'published_at' => now(),
        ]);

        Livewire::test(LecturerPortfolioPage::class, ['id' => $profile->id])
            ->call('openApplyModal', $this->schoolClass->id)
            ->set('applicantName', 'Dilshan Silva')
            ->set('applicantEmail', 'dilshan@example.lk')
            ->set('applicantPhone', '0712224466')
            ->set('applicationNotes', 'Interested in revision classes')
            ->call('submitApplication')
            ->assertHasNoErrors()
            ->assertSet('showApplyModal', false);

        /** @var Application $app */
        $app = Application::where('class_id', $this->schoolClass->id)->latest()->first();
        expect($app)->not->toBeNull();
        expect($app->student_first_name)->toBe('Dilshan');
        expect($app->student_last_name)->toBe('Silva');
        expect($app->notes)->toBe('Interested in revision classes');

        Notification::assertSentTo($this->lecturer, NewApplicationReceivedNotification::class);
    }

    public function test_multi_institution_isolation_prevents_applying_to_foreign_class(): void
    {
        $otherInstitution = Institution::create([
            'name' => 'Southern Institute',
            'slug' => 'southern-institute',
            'code' => 'SOU',
            'type' => 'institute',
            'is_active' => true,
        ]);

        $foreignClass = SchoolClass::create([
            'institution_id' => $otherInstitution->id,
            'title' => 'Galle Chemistry Batch',
            'kind' => 'institute_class',
            'fee_amount' => 5000.00,
            'capacity' => 40,
            'status' => 'active',
        ]);

        // Trying to mount or submit with foreign class in this institution throws 404 / error
        Livewire::test(PublicApplicationForm::class, ['classId' => $foreignClass->id])
            ->assertSet('selectedClassId', null);

        Livewire::test(PublicApplicationForm::class)
            ->set('selectedClassId', $foreignClass->id)
            ->set('student_first_name', 'Test')
            ->set('student_last_name', 'User')
            ->set('guardian_name', 'Parent')
            ->set('guardian_phone', '0770001122')
            ->call('submit')
            ->assertNotFound();
    }
}
