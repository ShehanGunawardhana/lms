<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\DiscountCategory;
use App\Enums\DiscountType;
use App\Enums\EnrollmentStatus;
use App\Enums\FreeCardStatus;
use App\Enums\FreeCardType;
use App\Enums\PaymentStatus;
use App\Enums\RoleName;
use App\Enums\StudentKind;
use App\Enums\StudentStatus;
use App\Livewire\Finance\UnpaidStudentsManager;
use App\Livewire\Student\StudentProfile;
use App\Models\Discount;
use App\Models\FeeReminderLog;
use App\Models\FreeCard;
use App\Models\Guardian;
use App\Models\Institution;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use App\Notifications\FeeDueReminderNotification;
use App\Services\FeeReminderService;
use App\Services\InstitutionContext;
use App\Services\PaymentSlipService;
use App\Services\PaymentVerificationService;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class FeeHistoryUnpaidAndRemindersTest extends TestCase
{
    use RefreshDatabase;

    private Institution $institution;

    private User $admin;

    private User $cashier;

    private User $teacher;

    private User $studentUserPaid;

    private User $studentUserUnpaid;

    private User $parentUserUnpaid;

    private Student $studentPaid;

    private Student $studentUnpaid;

    private Student $studentFreeCard;

    private SchoolClass $physicsClass;

    private SchoolClass $mathClass;

    private SchoolClass $freeClass;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('private');
        Carbon::setTestNow(Carbon::parse('2026-12-05 09:00:00', 'UTC'));

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->institution = Institution::create([
            'name' => 'Apex Science Institute',
            'slug' => 'apex-science',
            'type' => 'institute',
            'timezone' => 'UTC',
            'is_active' => true,
        ]);
        app(InstitutionContext::class)->set($this->institution);

        $this->admin = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Finance Admin',
            'email' => 'admin@apex.edu',
            'status' => 'active',
            'two_factor_secret' => 'secret123',
            'two_factor_confirmed_at' => now(),
        ]);
        $this->admin->assignRole(RoleName::Admin->value);

        $this->cashier = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Desk Cashier',
            'email' => 'cashier@apex.edu',
            'status' => 'active',
        ]);
        $this->cashier->assignRole(RoleName::Cashier->value);

        $this->teacher = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Prof. Curie',
            'email' => 'curie@apex.edu',
            'status' => 'active',
        ]);
        $this->teacher->assignRole(RoleName::Teacher->value);

        $this->studentUserPaid = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Ada Paid',
            'email' => 'ada@apex.edu',
            'status' => 'active',
        ]);
        $this->studentUserPaid->assignRole(RoleName::Student->value);

        $this->studentUserUnpaid = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Alan Unpaid',
            'email' => 'alan@apex.edu',
            'status' => 'active',
        ]);
        $this->studentUserUnpaid->assignRole(RoleName::Student->value);

        $this->parentUserUnpaid = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Turing Guardian',
            'email' => 'parent.alan@apex.edu',
            'status' => 'active',
        ]);
        $this->parentUserUnpaid->assignRole(RoleName::Parent->value);

        $guardian = Guardian::create([
            'institution_id' => $this->institution->id,
            'user_id' => $this->parentUserUnpaid->id,
            'relationship' => 'Father',
        ]);

        $this->studentPaid = Student::create([
            'institution_id' => $this->institution->id,
            'user_id' => $this->studentUserPaid->id,
            'student_code' => 'ASI-26-00001',
            'first_name' => 'Ada',
            'last_name' => 'Lovelace',
            'dob' => '2006-12-10',
            'status' => StudentStatus::Active,
            'kind' => StudentKind::Institute,
        ]);

        $this->studentUnpaid = Student::create([
            'institution_id' => $this->institution->id,
            'user_id' => $this->studentUserUnpaid->id,
            'student_code' => 'ASI-26-00002',
            'first_name' => 'Alan',
            'last_name' => 'Turing',
            'dob' => '2006-06-23',
            'status' => StudentStatus::Active,
            'kind' => StudentKind::Institute,
        ]);
        $this->studentUnpaid->guardians()->attach($guardian->id, [
            'institution_id' => $this->institution->id,
            'relationship' => 'Father',
            'is_primary' => true,
        ]);

        $this->studentFreeCard = Student::create([
            'institution_id' => $this->institution->id,
            'student_code' => 'ASI-26-00003',
            'first_name' => 'Emmy',
            'last_name' => 'Noether',
            'dob' => '2006-03-23',
            'status' => StudentStatus::Active,
            'kind' => StudentKind::Institute,
        ]);

        $this->physicsClass = SchoolClass::create([
            'institution_id' => $this->institution->id,
            'teacher_id' => $this->teacher->id,
            'title' => 'Applied Physics',
            'subject' => 'Physics',
            'fee_amount' => 4000.00,
            'status' => 'active',
        ]);

        $this->mathClass = SchoolClass::create([
            'institution_id' => $this->institution->id,
            'teacher_id' => $this->teacher->id,
            'title' => 'Number Theory',
            'subject' => 'Mathematics',
            'fee_amount' => 3000.00,
            'status' => 'active',
        ]);

        $this->freeClass = SchoolClass::create([
            'institution_id' => $this->institution->id,
            'teacher_id' => $this->teacher->id,
            'title' => 'Free Orientation',
            'subject' => 'Seminar',
            'fee_amount' => 0.00,
            'status' => 'active',
        ]);

        foreach ([$this->studentPaid, $this->studentUnpaid, $this->studentFreeCard] as $st) {
            $this->physicsClass->students()->attach($st->id, [
                'institution_id' => $this->institution->id,
                'status' => EnrollmentStatus::Active->value,
                'enrolled_at' => now()->subDays(10),
            ]);
            $this->freeClass->students()->attach($st->id, [
                'institution_id' => $this->institution->id,
                'status' => EnrollmentStatus::Active->value,
                'enrolled_at' => now()->subDays(10),
            ]);
        }

        // Math enrollment for Ada (rejected) and Alan (pending)
        $this->mathClass->students()->attach($this->studentPaid->id, [
            'institution_id' => $this->institution->id,
            'status' => EnrollmentStatus::Active->value,
            'enrolled_at' => now()->subDays(10),
        ]);
        $this->mathClass->students()->attach($this->studentUnpaid->id, [
            'institution_id' => $this->institution->id,
            'status' => EnrollmentStatus::Active->value,
            'enrolled_at' => now()->subDays(10),
        ]);

        // Emmy holds a Full FreeCard (exempt!)
        FreeCard::create([
            'institution_id' => $this->institution->id,
            'student_id' => $this->studentFreeCard->id,
            'class_id' => null,
            'type' => FreeCardType::Full,
            'reason' => 'Merit Scholarship',
            'granted_by' => $this->admin->id,
            'starts_on' => '2026-12-01',
            'status' => FreeCardStatus::Active,
        ]);

        // Alan gets a Half-Fee discount on Physics -> due = 2,000.00
        Discount::create([
            'institution_id' => $this->institution->id,
            'student_id' => $this->studentUnpaid->id,
            'class_id' => $this->physicsClass->id,
            'type' => DiscountType::Percent,
            'category' => DiscountCategory::HalfFee,
            'value' => 50.00,
            'reason' => 'Half-fee concession',
            'granted_by' => $this->admin->id,
            'starts_on' => '2026-12-01',
            'is_active' => true,
        ]);

        Notification::fake();
        $slipService = app(PaymentSlipService::class);
        $verificationService = app(PaymentVerificationService::class);

        // Ada Paid Physics
        $adaPhysics = $slipService->submitSlip(
            student: $this->studentPaid,
            schoolClass: $this->physicsClass,
            month: '2026-12',
            file: UploadedFile::fake()->createWithContent('ada-phys.pdf', "%PDF-1.4\nAda Phys\n%%EOF"),
            referenceNo: 'PAID-001',
            actor: $this->studentUserPaid,
        );
        $verificationService->approve($adaPhysics, $this->cashier);

        // Ada Rejected Math
        $adaMath = $slipService->submitSlip(
            student: $this->studentPaid,
            schoolClass: $this->mathClass,
            month: '2026-12',
            file: UploadedFile::fake()->createWithContent('ada-math.pdf', "%PDF-1.4\nAda Math\n%%EOF"),
            referenceNo: 'REJ-001',
            actor: $this->studentUserPaid,
        );
        $verificationService->reject($adaMath, $this->cashier, 'Wrong account number on slip');

        // Alan Pending Math (NOT Unpaid, pending verification)
        $slipService->submitSlip(
            student: $this->studentUnpaid,
            schoolClass: $this->mathClass,
            month: '2026-12',
            file: UploadedFile::fake()->createWithContent('alan-math.pdf', "%PDF-1.4\nAlan Math\n%%EOF"),
            referenceNo: 'PEN-001',
            actor: $this->studentUserUnpaid,
        );
    }

    public function test_student_profile_displays_live_payment_history_receipt_and_rejected_reason(): void
    {
        Livewire::actingAs($this->admin)
            ->test(StudentProfile::class, ['student' => $this->studentPaid])
            ->call('setTab', 'history')
            ->assertSee('RCP-APE-2026-00001')
            ->assertSee('Wrong account number on slip')
            ->assertSee('Payment History')
            ->assertSee('4,000.00');
    }

    public function test_unpaid_list_route_rbac_and_accurate_filtering_excluding_paid_exempt_and_free(): void
    {
        $this->actingAs($this->cashier)
            ->get(route('finance.unpaid'))
            ->assertOk()
            ->assertSee('Alan Turing')
            ->assertSee('2,000.00') // Half-fee discounted amount for Alan in Physics
            ->assertSee('Ada Lovelace') // Rejected slip in Math is still due
            ->assertDontSee('Emmy Noether') // Full Free Card is exempt
            ->assertDontSee('Free Orientation'); // 0-fee seminar excluded

        $this->actingAs($this->studentUserPaid)
            ->get(route('finance.unpaid'))
            ->assertForbidden();

        $this->actingAs($this->teacher)
            ->get(route('finance.unpaid'))
            ->assertForbidden();

        // Filter Pending tab shows Alan in Number Theory; Unpaid Only shows Alan in Applied Physics
        Livewire::actingAs($this->cashier)
            ->test(UnpaidStudentsManager::class)
            ->set('statusFilter', 'unpaid')
            ->assertSee('Alan Turing')
            ->assertDontSee('Ada Lovelace')
            ->set('statusFilter', 'rejected')
            ->assertSee('Ada Lovelace')
            ->assertDontSee('Alan Turing')
            ->set('statusFilter', 'pending')
            ->assertSee('Alan Turing')
            ->assertSee('Number Theory');
    }

    public function test_fee_reminder_scheduler_respects_window_and_is_idempotent(): void
    {
        Notification::fake();

        $service = app(FeeReminderService::class);

        // Dec 1 is outside window (grace = Dec 1..7, reminder_days_before = 3 -> window opens Dec 4)
        $outside = $service->sendRemindersForInstitution(
            institutionId: $this->institution->id,
            month: '2026-12',
            respectWindow: true,
            asOf: Carbon::parse('2026-12-01 08:30:00', 'UTC'),
        );

        $this->assertTrue($outside['skipped_window']);
        $this->assertSame(0, $outside['slots_notified']);
        Notification::assertNothingSent();

        // Dec 5 (current test clock) IS inside reminder window -> artisan command dispatches!
        $this->artisan('fees:send-reminders', ['--institution' => $this->institution->id])
            ->assertSuccessful();

        // Alan Unpaid (Physics: student + parent = 2 recipients), Ada Rejected (Math: student = 1 recipient)
        Notification::assertSentTo($this->studentUserUnpaid, FeeDueReminderNotification::class, function (FeeDueReminderNotification $n): bool {
            return $n->netAmount === 2000.0 && $n->schoolClass->id === $this->physicsClass->id;
        });
        Notification::assertSentTo($this->parentUserUnpaid, FeeDueReminderNotification::class);
        Notification::assertSentTo($this->studentUserPaid, FeeDueReminderNotification::class, function (FeeDueReminderNotification $n): bool {
            return $n->slotStatus === PaymentStatus::Rejected && $n->rejectReason === 'Wrong account number on slip';
        });
        Notification::assertCount(3);
        $this->assertSame(2, FeeReminderLog::count());

        // Second run is strictly idempotent -> sends 0 additional alerts!
        $this->artisan('fees:send-reminders', ['--institution' => $this->institution->id])
            ->assertSuccessful();

        Notification::assertCount(3);
    }

    public function test_livewire_unpaid_manager_can_notify_single_and_bulk_and_isolates_institutions(): void
    {
        Notification::fake();

        Livewire::actingAs($this->cashier)
            ->test(UnpaidStudentsManager::class)
            ->call('notifySlot', $this->studentUnpaid->id, $this->physicsClass->id);

        Notification::assertSentTo($this->studentUserUnpaid, FeeDueReminderNotification::class);
        Notification::assertSentTo($this->parentUserUnpaid, FeeDueReminderNotification::class);
        Notification::assertCount(2);

        // Other institution sees zero unpaid rows from Apex Science
        $otherInstitution = Institution::create([
            'name' => 'Nova College',
            'slug' => 'nova-college',
            'type' => 'institute',
            'timezone' => 'UTC',
            'is_active' => true,
        ]);

        $otherCashier = User::factory()->create([
            'institution_id' => $otherInstitution->id,
            'status' => 'active',
        ]);
        $otherCashier->assignRole(RoleName::Cashier->value);

        Livewire::actingAs($otherCashier)
            ->test(UnpaidStudentsManager::class)
            ->assertDontSee('Alan Turing')
            ->assertDontSee('Ada Lovelace');
    }
}
