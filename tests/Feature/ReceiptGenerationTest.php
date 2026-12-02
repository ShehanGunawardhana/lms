<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\EnrollmentStatus;
use App\Enums\RoleName;
use App\Enums\StudentKind;
use App\Enums\StudentStatus;
use App\Livewire\Finance\PaymentVerificationQueue;
use App\Livewire\Finance\StudentFeePayments;
use App\Models\Guardian;
use App\Models\Institution;
use App\Models\Payment;
use App\Models\Receipt;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use App\Notifications\PaymentApprovedNotification;
use App\Services\InstitutionContext;
use App\Services\PaymentSlipService;
use App\Services\PaymentVerificationService;
use App\Services\ReceiptService;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class ReceiptGenerationTest extends TestCase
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

    private Payment $pendingPayment;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('private');
        Carbon::setTestNow(Carbon::parse('2026-12-02 11:00:00', 'UTC'));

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
            'fee_amount' => 4500.00,
            'status' => 'active',
        ]);

        $this->physicsClass->students()->attach($this->studentOne->id, [
            'institution_id' => $this->institution->id,
            'status' => EnrollmentStatus::Active->value,
            'enrolled_at' => now()->subDays(10),
        ]);
        $this->physicsClass->students()->attach($this->studentTwo->id, [
            'institution_id' => $this->institution->id,
            'status' => EnrollmentStatus::Active->value,
            'enrolled_at' => now()->subDays(10),
        ]);

        $slipService = app(PaymentSlipService::class);
        $this->pendingPayment = $slipService->submitSlip(
            student: $this->studentOne,
            schoolClass: $this->physicsClass,
            month: '2026-12',
            file: UploadedFile::fake()->createWithContent('ada-physics.pdf', "%PDF-1.4\nSlip Ada\n%%EOF"),
            referenceNo: 'BOC-44100',
            actor: $this->studentUserOne,
        );
    }

    public function test_receipt_pdf_with_unique_number_is_generated_automatically_on_approval(): void
    {
        Notification::fake();

        $verificationService = app(PaymentVerificationService::class);
        $approved = $verificationService->approve($this->pendingPayment, $this->cashier, 'Matched bank statement');

        $receipt = $approved->receipt;
        $this->assertNotNull($receipt);
        $this->assertSame('RCP-APE-2026-00001', $receipt->number);
        $this->assertNotNull($receipt->issued_at);
        $this->assertNotNull($receipt->pdfFile);
        $this->assertSame('receipt', $receipt->pdfFile->purpose);
        $this->assertSame('application/pdf', $receipt->pdfFile->mime_verified);

        Storage::disk($receipt->pdfFile->disk)->assertExists($receipt->pdfFile->path);
        $storedContent = Storage::disk($receipt->pdfFile->disk)->get($receipt->pdfFile->path);
        $this->assertIsString($storedContent);
        $this->assertStringStartsWith('%PDF-', $storedContent);

        Notification::assertSentTo($this->studentUserOne, PaymentApprovedNotification::class, function (PaymentApprovedNotification $notification) use ($receipt): bool {
            $data = $notification->toDatabase($this->studentUserOne);

            return $data['receipt_number'] === $receipt->number
                && str_contains((string) $data['message'], $receipt->number);
        });

        $this->assertTrue(
            Activity::where('event', 'receipt.issued')
                ->where('subject_id', $receipt->id)
                ->exists()
        );
    }

    public function test_receipt_generation_is_idempotent_and_rejects_unapproved_payments(): void
    {
        $receiptService = app(ReceiptService::class);

        try {
            $receiptService->generateForPayment($this->pendingPayment);
            $this->fail('Expected InvalidArgumentException for unapproved payment.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('approved', $e->getMessage());
        }

        $verificationService = app(PaymentVerificationService::class);
        Notification::fake();
        $approved = $verificationService->approve($this->pendingPayment, $this->cashier);

        $firstReceipt = $receiptService->generateForPayment($approved);
        $secondReceipt = $receiptService->generateForPayment($approved);

        $this->assertSame($firstReceipt->id, $secondReceipt->id);
        $this->assertSame($firstReceipt->number, $secondReceipt->number);
        $this->assertSame(1, Receipt::count());
    }

    public function test_sequential_receipt_numbers_and_multi_institution_numbering(): void
    {
        Notification::fake();

        $slipService = app(PaymentSlipService::class);
        $verificationService = app(PaymentVerificationService::class);

        $secondPayment = $slipService->submitSlip(
            student: $this->studentTwo,
            schoolClass: $this->physicsClass,
            month: '2026-12',
            file: UploadedFile::fake()->createWithContent('alan-physics.pdf', "%PDF-1.4\nSlip Alan\n%%EOF"),
            referenceNo: 'BOC-44101',
            actor: $this->studentUserTwo,
        );

        $firstApproved = $verificationService->approve($this->pendingPayment, $this->cashier);
        $secondApproved = $verificationService->approve($secondPayment, $this->cashier);

        $this->assertSame('RCP-APE-2026-00001', $firstApproved->receipt?->number);
        $this->assertSame('RCP-APE-2026-00002', $secondApproved->receipt?->number);

        // Separate institution starts its own receipt counter cleanly
        $otherInstitution = Institution::create([
            'name' => 'Quantum Prep',
            'slug' => 'quantum-prep',
            'code' => 'QPR',
            'type' => 'institute',
            'timezone' => 'UTC',
            'is_active' => true,
        ]);

        $otherCashier = User::factory()->create([
            'institution_id' => $otherInstitution->id,
            'status' => 'active',
        ]);
        $otherCashier->assignRole(RoleName::Cashier->value);

        $otherClass = SchoolClass::create([
            'institution_id' => $otherInstitution->id,
            'title' => 'Quantum Optics',
            'fee_amount' => 5000.00,
            'status' => 'active',
        ]);

        $otherStudent = Student::create([
            'institution_id' => $otherInstitution->id,
            'student_code' => 'QPR-26-00001',
            'first_name' => 'Niels',
            'last_name' => 'Bohr',
            'dob' => '2006-10-07',
            'status' => StudentStatus::Active,
            'kind' => StudentKind::Institute,
        ]);
        $otherClass->students()->attach($otherStudent->id, [
            'institution_id' => $otherInstitution->id,
            'status' => EnrollmentStatus::Active->value,
            'enrolled_at' => now(),
        ]);

        $otherPayment = $slipService->submitSlip(
            student: $otherStudent,
            schoolClass: $otherClass,
            month: '2026-12',
            file: UploadedFile::fake()->createWithContent('bohr-slip.pdf', "%PDF-1.4\nSlip Bohr\n%%EOF"),
            referenceNo: 'QPR-100',
            actor: $otherCashier,
        );

        $otherApproved = $verificationService->approve($otherPayment, $otherCashier);
        $this->assertSame('RCP-QUA-2026-00001', $otherApproved->receipt?->number);
    }

    public function test_authorized_users_can_download_receipt_pdf_and_unauthorized_are_blocked(): void
    {
        Notification::fake();
        $approved = app(PaymentVerificationService::class)->approve($this->pendingPayment, $this->cashier);
        $receipt = $approved->receipt;
        $this->assertNotNull($receipt);

        // Owning student downloads attachment PDF
        $studentResponse = $this->actingAs($this->studentUserOne)
            ->get(route('finance.receipts.download', $receipt));
        $studentResponse->assertOk();
        $this->assertSame('application/pdf', $studentResponse->headers->get('Content-Type'));
        $this->assertStringContainsString('Receipt-RCP-APE-2026-00001.pdf', (string) $studentResponse->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF-', (string) $studentResponse->getContent());

        // Linked parent downloads inline stream via payment endpoint
        $parentResponse = $this->actingAs($this->parentUser)
            ->get(route('finance.payments.receipt', ['payment' => $approved, 'stream' => 1]));
        $parentResponse->assertOk();
        $this->assertStringContainsString('inline', (string) $parentResponse->headers->get('Content-Disposition'));

        // Cashier can download too
        $this->actingAs($this->cashier)
            ->get(route('finance.receipts.download', $receipt))
            ->assertOk();

        // Unrelated student & teacher cannot view/download receipt or its PDF FileAsset
        $this->actingAs($this->studentUserTwo)
            ->get(route('finance.receipts.download', $receipt))
            ->assertForbidden();

        $this->actingAs($this->teacher)
            ->get(route('finance.receipts.download', $receipt))
            ->assertForbidden();

        $this->assertFalse($this->studentUserTwo->can('view', $receipt->pdfFile));
        $this->assertTrue($this->parentUser->can('view', $receipt->pdfFile));

        // UI integration displays receipt number and download link on both Student & Cashier views
        Livewire::actingAs($this->cashier)
            ->test(PaymentVerificationQueue::class)
            ->call('setStatusTab', 'approved')
            ->assertSee($receipt->number);

        Livewire::actingAs($this->studentUserOne)
            ->test(StudentFeePayments::class)
            ->assertSee($receipt->number);

        // Missing file fallback regenerates PDF dynamically without 500 error
        Storage::disk($receipt->pdfFile->disk)->delete($receipt->pdfFile->path);
        $fallbackResponse = $this->actingAs($this->studentUserOne)
            ->get(route('finance.receipts.download', $receipt));
        $fallbackResponse->assertOk();
        $this->assertStringStartsWith('%PDF-', (string) $fallbackResponse->getContent());
    }
}
