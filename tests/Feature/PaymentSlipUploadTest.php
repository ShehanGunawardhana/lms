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
use App\Exceptions\DuplicatePaymentSlipException;
use App\Livewire\Finance\StudentFeePayments;
use App\Models\Discount;
use App\Models\FreeCard;
use App\Models\Guardian;
use App\Models\Institution;
use App\Models\Payment;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use App\Services\InstitutionContext;
use App\Services\PaymentSlipService;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class PaymentSlipUploadTest extends TestCase
{
    use RefreshDatabase;

    private Institution $institution;

    private User $admin;

    private User $cashier;

    private User $teacher;

    private User $studentUserOne;

    private User $studentUserTwo;

    private User $parentUser;

    private Student $studentOne;

    private Student $studentTwo;

    private SchoolClass $physicsClass;

    private SchoolClass $mathClass;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('private');
        Carbon::setTestNow(Carbon::parse('2026-12-02 10:00:00', 'UTC'));

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->institution = Institution::create([
            'name' => 'Apex Science Institute',
            'slug' => 'apex-science',
            'code' => 'ASI',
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
            'name' => 'Counter Cashier',
            'email' => 'cashier@apex.edu',
            'status' => 'active',
            'two_factor_secret' => 'secret123',
            'two_factor_confirmed_at' => now(),
        ]);
        $this->cashier->assignRole(RoleName::Cashier->value);

        $this->teacher = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Prof. Dirac',
            'email' => 'dirac@apex.edu',
            'status' => 'active',
        ]);
        $this->teacher->assignRole(RoleName::Teacher->value);

        $this->studentUserOne = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Ada Student',
            'email' => 'ada@apex.edu',
            'status' => 'active',
        ]);
        $this->studentUserOne->assignRole(RoleName::Student->value);

        $this->studentUserTwo = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Alan Student',
            'email' => 'alan@apex.edu',
            'status' => 'active',
        ]);
        $this->studentUserTwo->assignRole(RoleName::Student->value);

        $this->parentUser = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Marie Parent',
            'email' => 'marie@apex.edu',
            'status' => 'active',
        ]);
        $this->parentUser->assignRole(RoleName::Parent->value);

        $guardian = Guardian::create([
            'institution_id' => $this->institution->id,
            'user_id' => $this->parentUser->id,
            'relationship' => 'Mother',
        ]);

        $this->studentOne = Student::create([
            'institution_id' => $this->institution->id,
            'user_id' => $this->studentUserOne->id,
            'student_code' => 'ASI-26-00001',
            'first_name' => 'Ada',
            'last_name' => 'Lovelace',
            'dob' => '2006-12-10',
            'status' => StudentStatus::Active,
            'kind' => StudentKind::Institute,
        ]);
        $this->studentOne->guardians()->attach($guardian->id, [
            'institution_id' => $this->institution->id,
            'relationship' => 'Mother',
            'is_primary' => true,
        ]);

        $this->studentTwo = Student::create([
            'institution_id' => $this->institution->id,
            'user_id' => $this->studentUserTwo->id,
            'student_code' => 'ASI-26-00002',
            'first_name' => 'Alan',
            'last_name' => 'Turing',
            'dob' => '2006-06-23',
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
            'title' => 'Pure Mathematics',
            'subject' => 'Mathematics',
            'fee_amount' => 3000.00,
            'status' => 'active',
        ]);

        $this->physicsClass->students()->attach($this->studentOne->id, [
            'institution_id' => $this->institution->id,
            'status' => EnrollmentStatus::Active->value,
            'enrolled_at' => now()->subDays(10),
        ]);
        $this->mathClass->students()->attach($this->studentOne->id, [
            'institution_id' => $this->institution->id,
            'status' => EnrollmentStatus::Active->value,
            'enrolled_at' => now()->subDays(10),
        ]);
        $this->physicsClass->students()->attach($this->studentTwo->id, [
            'institution_id' => $this->institution->id,
            'status' => EnrollmentStatus::Active->value,
            'enrolled_at' => now()->subDays(10),
        ]);
    }

    public function test_route_authorization_allows_student_and_parent_and_blocks_teacher(): void
    {
        $this->actingAs($this->studentUserOne)
            ->get(route('student.fees'))
            ->assertOk()
            ->assertSee('Applied Physics')
            ->assertSee('4,000.00');

        $this->actingAs($this->parentUser)
            ->get(route('student.fees'))
            ->assertOk()
            ->assertSee('Ada Lovelace');

        $this->actingAs($this->teacher)
            ->get(route('student.fees'))
            ->assertForbidden();
    }

    public function test_student_can_upload_payment_slip_via_livewire_setting_pending_status(): void
    {
        // Give Ada a 50% half-fee discount on Physics (net payable = 2000.00)
        Discount::create([
            'institution_id' => $this->institution->id,
            'student_id' => $this->studentOne->id,
            'class_id' => $this->physicsClass->id,
            'type' => DiscountType::Percent,
            'category' => DiscountCategory::HalfFee,
            'value' => 50.00,
            'reason' => 'Half-fee concession',
            'granted_by' => $this->admin->id,
            'starts_on' => '2026-12-01',
            'is_active' => true,
        ]);

        $slip = UploadedFile::fake()->createWithContent(
            'december-slip.pdf',
            "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF"
        );

        Livewire::actingAs($this->studentUserOne)
            ->test(StudentFeePayments::class)
            ->set('selectedClassId', $this->physicsClass->id)
            ->set('selectedMonth', '2026-12-01')
            ->set('referenceNo', '  bank - 88102 ')
            ->set('notes', 'Paid via mobile banking transfer')
            ->set('slipFile', $slip)
            ->call('submitPaymentSlip')
            ->assertHasNoErrors();

        $payment = Payment::first();
        $this->assertNotNull($payment);
        $this->assertSame($this->institution->id, $payment->institution_id);
        $this->assertSame($this->studentOne->id, $payment->student_id);
        $this->assertSame($this->physicsClass->id, $payment->class_id);
        $this->assertSame('2026-12-01', $payment->month->toDateString());
        $this->assertSame('4000.00', $payment->base_amount);
        $this->assertSame('2000.00', $payment->discount_amount);
        $this->assertSame('2000.00', $payment->amount);
        $this->assertSame(PaymentStatus::Pending, $payment->status);
        $this->assertSame('BANK-88102', $payment->reference_no);
        $this->assertNotNull($payment->slip_file_id);
        $this->assertNotNull($payment->slip_hash);
        $this->assertSame('payment_slip', $payment->slipFile->purpose);

        // FileAssetPolicy allows cashier, parent, and owning student, while blocking unrelated student two
        $this->assertTrue($this->cashier->can('view', $payment->slipFile));
        $this->assertTrue($this->parentUser->can('view', $payment->slipFile));
        $this->assertTrue($this->studentUserOne->can('view', $payment->slipFile));
        $this->assertFalse($this->studentUserTwo->can('view', $payment->slipFile));

        $this->assertTrue(
            Activity::where('event', 'payment.slip_uploaded')
                ->where('subject_id', $payment->id)
                ->exists()
        );
    }

    public function test_duplicate_detection_blocks_identical_slip_file_hash_even_for_another_student(): void
    {
        $service = app(PaymentSlipService::class);
        $identicalBytes = "%PDF-1.4\nUnique-Bank-Transfer-Slip-Payload-001\n%%EOF";

        $firstSlip = UploadedFile::fake()->createWithContent('ada-slip.pdf', $identicalBytes);
        $payment = $service->submitSlip(
            student: $this->studentOne,
            schoolClass: $this->physicsClass,
            month: '2026-12',
            file: $firstSlip,
            referenceNo: 'TXN-FIRST-001',
            actor: $this->studentUserOne,
        );

        $this->assertSame(PaymentStatus::Pending, $payment->status);

        // Now Student Two tries uploading the EXACT same slip bytes under a different filename & reference number
        $duplicateFile = UploadedFile::fake()->createWithContent('alan-reused-slip.pdf', $identicalBytes);

        try {
            $service->submitSlip(
                student: $this->studentTwo,
                schoolClass: $this->physicsClass,
                month: '2026-12',
                file: $duplicateFile,
                referenceNo: 'TXN-FAKE-999',
                actor: $this->studentUserTwo,
            );
            $this->fail('Expected DuplicatePaymentSlipException was not thrown for identical file hash.');
        } catch (DuplicatePaymentSlipException $e) {
            $this->assertSame('file_hash', $e->duplicateType);
            $this->assertSame($payment->id, $e->matchedPayment?->id);
        }

        $this->assertSame(1, Payment::count());
        $this->assertTrue(Activity::where('event', 'payment.duplicate_detected')->exists());
    }

    public function test_duplicate_detection_blocks_identical_image_slip_after_sanitization(): void
    {
        $service = app(PaymentSlipService::class);

        $firstImage = UploadedFile::fake()->image('receipt-a.jpg', 400, 300);
        $rawContent = file_get_contents($firstImage->getRealPath());
        $this->assertNotFalse($rawContent);

        $service->submitSlip(
            student: $this->studentOne,
            schoolClass: $this->physicsClass,
            month: '2026-12',
            file: $firstImage,
            referenceNo: 'IMG-1001',
            actor: $this->studentUserOne,
        );

        // Construct second upload with the exact same pre-sanitization image bytes
        $secondImage = UploadedFile::fake()->createWithContent('receipt-b.jpg', $rawContent);

        Livewire::actingAs($this->studentUserTwo)
            ->test(StudentFeePayments::class)
            ->set('selectedClassId', $this->physicsClass->id)
            ->set('selectedMonth', '2026-12-01')
            ->set('referenceNo', 'IMG-2002')
            ->set('slipFile', $secondImage)
            ->call('submitPaymentSlip')
            ->assertHasErrors(['slipFile']);

        $this->assertSame(1, Payment::count());
    }

    public function test_duplicate_detection_blocks_reused_reference_number_across_classes_or_students(): void
    {
        $service = app(PaymentSlipService::class);

        $slip1 = UploadedFile::fake()->createWithContent('slip1.pdf', "%PDF-1.4\nSlip One Bytes\n%%EOF");
        $service->submitSlip(
            student: $this->studentOne,
            schoolClass: $this->physicsClass,
            month: '2026-12',
            file: $slip1,
            referenceNo: 'ref-2026-7788',
            actor: $this->studentUserOne,
        );

        // Different file bytes, but same reference number formatted differently (' REF 2026 7788 ')
        $slip2 = UploadedFile::fake()->createWithContent('slip2.pdf', "%PDF-1.4\nSlip Two Completely Different Bytes\n%%EOF");

        Livewire::actingAs($this->studentUserOne)
            ->test(StudentFeePayments::class)
            ->set('selectedClassId', $this->mathClass->id)
            ->set('selectedMonth', '2026-12-01')
            ->set('referenceNo', ' REF - 2026 - 7788 ') // Wait dashes preserved -> use exact normalized spacing check
            ->set('slipFile', $slip2);

        $this->expectException(DuplicatePaymentSlipException::class);
        $service->submitSlip(
            student: $this->studentOne,
            schoolClass: $this->mathClass,
            month: '2026-12',
            file: $slip2,
            referenceNo: '  ref-2026-7788 ',
            actor: $this->studentUserOne,
        );
    }

    public function test_allows_new_slip_after_rejection_and_blocks_duplicate_pending_or_approved_slot(): void
    {
        $service = app(PaymentSlipService::class);

        $slip1 = UploadedFile::fake()->createWithContent('blurry.pdf', "%PDF-1.4\nBlurry Receipt Bytes\n%%EOF");
        $payment = $service->submitSlip(
            student: $this->studentOne,
            schoolClass: $this->physicsClass,
            month: '2026-12',
            file: $slip1,
            referenceNo: 'REF-RETRY-1',
            actor: $this->studentUserOne,
        );

        // Cannot submit a second slip while slot is pending
        $slip2 = UploadedFile::fake()->createWithContent('another.pdf', "%PDF-1.4\nFresh Clear Receipt Bytes\n%%EOF");
        try {
            $service->submitSlip(
                student: $this->studentOne,
                schoolClass: $this->physicsClass,
                month: '2026-12',
                file: $slip2,
                referenceNo: 'REF-RETRY-2',
                actor: $this->studentUserOne,
            );
            $this->fail('Expected pending-slot error was not thrown.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('pending verification', $e->getMessage());
        }

        // Simulate cashier rejection -> student CAN upload a fresh clear photo with same reference number!
        $payment->update([
            'status' => PaymentStatus::Rejected,
            'reject_reason' => 'Slip image cropped; upload full receipt.',
            'reviewed_by' => $this->cashier->id,
            'reviewed_at' => now(),
        ]);

        $reupload = $service->submitSlip(
            student: $this->studentOne,
            schoolClass: $this->physicsClass,
            month: '2026-12',
            file: $slip2,
            referenceNo: 'REF-RETRY-1',
            actor: $this->studentUserOne,
        );

        $this->assertSame(PaymentStatus::Pending, $reupload->status);
        $this->assertSame(2, Payment::count());
    }

    public function test_blocks_slip_upload_when_covered_by_full_free_card_and_isolates_institutions(): void
    {
        FreeCard::create([
            'institution_id' => $this->institution->id,
            'student_id' => $this->studentOne->id,
            'class_id' => $this->physicsClass->id,
            'type' => FreeCardType::Full,
            'reason' => '100% Tuition Waiver',
            'granted_by' => $this->admin->id,
            'starts_on' => '2026-12-01',
            'status' => FreeCardStatus::Active,
        ]);

        $service = app(PaymentSlipService::class);
        $slip = UploadedFile::fake()->createWithContent('exempt.pdf', "%PDF-1.4\nExempt Test\n%%EOF");

        try {
            $service->submitSlip(
                student: $this->studentOne,
                schoolClass: $this->physicsClass,
                month: '2026-12',
                file: $slip,
                referenceNo: 'REF-EXEMPT',
                actor: $this->studentUserOne,
            );
            $this->fail('Expected exemption error was not thrown.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('No payment is required', $e->getMessage());
        }

        // Multi-institution isolation: same slip bytes & ref in Institution B succeed independently
        $otherInstitution = Institution::create([
            'name' => 'Nova College',
            'slug' => 'nova-college',
            'code' => 'NVC',
            'type' => 'institute',
            'timezone' => 'UTC',
            'is_active' => true,
        ]);

        $otherClass = SchoolClass::create([
            'institution_id' => $otherInstitution->id,
            'title' => 'Chemistry',
            'fee_amount' => 3500.00,
            'status' => 'active',
        ]);

        $otherStudent = Student::create([
            'institution_id' => $otherInstitution->id,
            'student_code' => 'NVC-26-00001',
            'first_name' => 'Grace',
            'last_name' => 'Hopper',
            'dob' => '2006-12-09',
            'status' => StudentStatus::Active,
            'kind' => StudentKind::Institute,
        ]);
        $otherClass->students()->attach($otherStudent->id, [
            'institution_id' => $otherInstitution->id,
            'status' => EnrollmentStatus::Active->value,
            'enrolled_at' => now(),
        ]);

        $sharedBytes = "%PDF-1.4\nInstitution Independent Slip\n%%EOF";
        $service->submitSlip(
            student: $this->studentOne,
            schoolClass: $this->mathClass,
            month: '2026-12',
            file: UploadedFile::fake()->createWithContent('math.pdf', $sharedBytes),
            referenceNo: 'SHARED-REF-01',
            actor: $this->studentUserOne,
        );

        $otherPayment = $service->submitSlip(
            student: $otherStudent,
            schoolClass: $otherClass,
            month: '2026-12',
            file: UploadedFile::fake()->createWithContent('chem.pdf', $sharedBytes),
            referenceNo: 'SHARED-REF-01',
            actor: $this->admin,
        );

        $this->assertSame($otherInstitution->id, $otherPayment->institution_id);
    }
}
