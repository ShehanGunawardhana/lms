<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\RoleName;
use App\Enums\StudentKind;
use App\Enums\StudentStatus;
use App\Models\Institution;
use App\Models\Student;
use App\Models\StudentToken;
use App\Models\User;
use App\Services\InstitutionContext;
use App\Services\QrService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class QrServiceTest extends TestCase
{
    use RefreshDatabase;

    private Institution $institution;

    private User $admin;

    private Student $student;

    private QrService $qrService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->institution = Institution::create([
            'name' => 'Vidura Higher Education Institute',
            'slug' => 'vidura-institute',
            'code' => 'VHEI',
            'type' => 'institute',
            'is_active' => true,
        ]);
        app(InstitutionContext::class)->set($this->institution);

        $this->admin = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Campus Registrar',
            'email' => 'registrar@vidura.edu',
            'status' => 'active',
            'two_factor_secret' => 'secret123',
            'two_factor_confirmed_at' => now(),
        ]);
        $this->admin->assignRole(RoleName::Admin->value);

        $this->student = Student::create([
            'institution_id' => $this->institution->id,
            'student_code' => 'VHEI-26-00001',
            'first_name' => 'Kavindu',
            'last_name' => 'Madushan',
            'dob' => '2007-03-15',
            'gender' => 'male',
            'status' => StudentStatus::Registered,
            'kind' => StudentKind::Institute,
            'registered_by' => $this->admin->id,
            'registered_at' => now(),
        ]);

        $this->qrService = app(QrService::class);
    }

    public function test_generates_opaque_token_with_prefix_and_hashed_storage(): void
    {
        $result = $this->qrService->generateToken($this->student, $this->admin);

        $this->assertArrayHasKey('token', $result);
        $this->assertArrayHasKey('payload', $result);

        $token = $result['token'];
        $payload = $result['payload'];

        // 1. Verify opaque prefix
        $this->assertStringStartsWith('LP1.', $payload);

        // 2. Verify no personal data is encoded in payload (§7.3)
        $this->assertStringNotContainsString('Kavindu', $payload);
        $this->assertStringNotContainsString('Madushan', $payload);
        $this->assertStringNotContainsString('VHEI-26-00001', $payload);

        // 3. Verify hashed storage (SHA-256)
        $expectedHash = hash('sha256', $payload);
        $this->assertSame($expectedHash, $token->token_hash);
        $this->assertSame(1, $token->version);
        $this->assertTrue($token->is_active);
        $this->assertSame($this->admin->id, $token->issued_by);
    }

    public function test_enforces_only_one_active_token_per_student_with_incrementing_versions(): void
    {
        $first = $this->qrService->generateToken($this->student, $this->admin);
        $firstToken = $first['token'];

        $this->assertSame(1, $firstToken->version);
        $this->assertTrue($firstToken->is_active);

        // Generate second token
        $second = $this->qrService->generateToken($this->student, $this->admin);
        $secondToken = $second['token'];

        $this->assertSame(2, $secondToken->version);
        $this->assertTrue($secondToken->is_active);

        // Verify first token was automatically deactivated
        $firstToken->refresh();
        $this->assertFalse($firstToken->is_active);
        $this->assertNotNull($firstToken->revoked_at);
        $this->assertStringContainsString('Superseded', (string) $firstToken->revocation_reason);

        // Verify only 1 active token exists for this student
        $activeCount = StudentToken::where('student_id', $this->student->id)
            ->where('is_active', true)
            ->count();
        $this->assertSame(1, $activeCount);
    }

    public function test_can_revoke_active_token_with_reason_and_audit(): void
    {
        $result = $this->qrService->generateToken($this->student, $this->admin);
        $token = $result['token'];

        $reason = 'Student reported lost ID card on university premises.';
        $revoked = $this->qrService->revokeActiveToken($this->student, $reason, $this->admin);

        $this->assertTrue($revoked);

        $token->refresh();
        $this->assertFalse($token->is_active);
        $this->assertNotNull($token->revoked_at);
        $this->assertSame($this->admin->id, $token->revoked_by);
        $this->assertSame($reason, $token->revocation_reason);

        // Verify audit log
        $activity = Activity::where('event', 'student.token_revoked')->first();
        $this->assertNotNull($activity);
        $this->assertSame($this->admin->id, $activity->causer_id);
        $this->assertStringContainsString($reason, (string) $activity->description);
    }

    public function test_can_reissue_token_for_lost_card(): void
    {
        $initial = $this->qrService->generateToken($this->student, $this->admin);
        $initialToken = $initial['token'];
        $this->assertSame(1, $initialToken->version);

        $reissueReason = 'Reissuing after card loss; issuing v2 NFC/QR pass.';
        $reissueResult = $this->qrService->reissueToken($this->student, $reissueReason, $this->admin);

        $newToken = $reissueResult['token'];
        $this->assertSame(2, $newToken->version);
        $this->assertTrue($newToken->is_active);

        // Old token must be inactive
        $initialToken->refresh();
        $this->assertFalse($initialToken->is_active);

        // Verify audit log
        $activity = Activity::where('event', 'student.token_reissued')->first();
        $this->assertNotNull($activity);
        $this->assertSame($this->admin->id, $activity->causer_id);
    }

    public function test_renders_valid_svg_qr_code(): void
    {
        $result = $this->qrService->generateToken($this->student, $this->admin);
        $payload = $result['payload'];

        $svg = $this->qrService->renderSvg($payload, 300);

        // Pure SVG format check
        $this->assertStringContainsString('<svg', $svg);
        $this->assertStringContainsString('</svg>', $svg);
        $this->assertStringNotContainsString('data:image', $svg);

        // Data URI format check
        $dataUri = $this->qrService->renderSvgDataUri($payload, 300);
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $dataUri);
    }

    public function test_renders_valid_png_qr_code(): void
    {
        $result = $this->qrService->generateToken($this->student, $this->admin);
        $payload = $result['payload'];

        $png = $this->qrService->renderPng($payload, 300);

        // Raw PNG binary magic bytes: \x89PNG
        $this->assertTrue(str_starts_with($png, "\x89PNG\r\n\x1a\n"));

        // Data URI format check
        $dataUri = $this->qrService->renderPngDataUri($payload, 300);
        $this->assertStringStartsWith('data:image/png;base64,', $dataUri);
    }

    public function test_resolves_student_from_scanned_payload_and_updates_scan_time(): void
    {
        $result = $this->qrService->generateToken($this->student, $this->admin);
        $rawPayload = $result['payload'];

        $resolved = $this->qrService->resolveStudentFromPayload($rawPayload, $this->institution->id);

        $this->assertNotNull($resolved);
        $this->assertSame($this->student->id, $resolved->id);
        $this->assertSame('Kavindu Madushan', $resolved->full_name);

        // Last scanned time updated
        $result['token']->refresh();
        $this->assertNotNull($result['token']->last_scanned_at);
    }

    public function test_validates_payload_returns_correct_statuses_for_active_revoked_and_unknown(): void
    {
        $result = $this->qrService->generateToken($this->student, $this->admin);
        $rawPayload = $result['payload'];

        // 1. Valid Active Card
        $validationActive = $this->qrService->validatePayload($rawPayload, $this->institution->id);
        $this->assertSame('active', $validationActive['status']);
        $this->assertSame($this->student->id, $validationActive['student']?->id);

        // 2. Revoked Card
        $this->qrService->revokeActiveToken($this->student, 'Card stolen', $this->admin);
        $validationRevoked = $this->qrService->validatePayload($rawPayload, $this->institution->id);
        $this->assertSame('revoked', $validationRevoked['status']);
        $this->assertStringContainsString('Card stolen', $validationRevoked['message']);

        // 3. Unknown Card
        $validationUnknown = $this->qrService->validatePayload('LP1.fake_unknown_token_value', $this->institution->id);
        $this->assertSame('unknown', $validationUnknown['status']);
        $this->assertNull($validationUnknown['student']);
    }

    public function test_multi_institution_isolation_prevents_resolving_foreign_token(): void
    {
        $otherInst = Institution::create([
            'name' => 'Other Campus',
            'slug' => 'other-campus',
            'code' => 'OC',
            'type' => 'institute',
            'is_active' => true,
        ]);

        $foreignStudent = Student::create([
            'institution_id' => $otherInst->id,
            'student_code' => 'OC-26-00001',
            'first_name' => 'Foreign',
            'last_name' => 'Student',
            'dob' => '2008-01-01',
            'status' => StudentStatus::Registered,
            'kind' => StudentKind::Institute,
        ]);

        $result = $this->qrService->generateToken($foreignStudent);

        // Attempting to resolve foreign payload in our institution returns null
        $resolved = $this->qrService->resolveStudentFromPayload($result['payload'], $this->institution->id);
        $this->assertNull($resolved);
    }
}
