<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ClassKind;
use App\Enums\EnrollmentStatus;
use App\Enums\MaterialKind;
use App\Enums\MaterialVisibility;
use App\Enums\PaymentStatus;
use App\Enums\RoleName;
use App\Enums\StudentKind;
use App\Enums\StudentStatus;
use App\Livewire\Student\MaterialsLibrary;
use App\Models\Enrollment;
use App\Models\Guardian;
use App\Models\Institution;
use App\Models\LearningMaterial;
use App\Models\Payment;
use App\Models\SchoolClass;
use App\Models\Setting;
use App\Models\Student;
use App\Models\User;
use App\Services\InstitutionContext;
use App\Services\LearningMaterialService;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Tests\TestCase;

class SecureMaterialDownloadAndStreamingTest extends TestCase
{
    use RefreshDatabase;

    private Institution $institution;

    private Institution $otherInstitution;

    private User $admin;

    private User $teacherA;

    private User $teacherB;

    private User $paidStudentUser;

    private User $unpaidStudentUser;

    private User $unenrolledStudentUser;

    private User $parentUser;

    private User $otherInstitutionUser;

    private Student $paidStudent;

    private Student $unpaidStudent;

    private Student $unenrolledStudent;

    private SchoolClass $physicsClass;

    private LearningMaterial $downloadablePdfMaterial;

    private LearningMaterial $streamOnlyVideoMaterial;

    private LearningMaterial $previewPdfMaterial;

    private string $videoBinaryContent;

    private string $pdfBinaryContent;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('private');
        Carbon::setTestNow(Carbon::parse('2026-12-10 12:00:00', 'UTC'));
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->institution = Institution::create([
            'name' => 'Apex Science Institute',
            'slug' => 'apex-science',
            'type' => 'institute',
            'timezone' => 'UTC',
            'is_active' => true,
        ]);
        app(InstitutionContext::class)->set($this->institution);

        Setting::create([
            'institution_id' => $this->institution->id,
            'key' => 'fees.grace_days',
            'value' => '7',
            'type' => 'integer',
        ]);

        $this->otherInstitution = Institution::create([
            'name' => 'Horizon Institute',
            'slug' => 'horizon',
            'type' => 'institute',
            'timezone' => 'UTC',
            'is_active' => true,
        ]);

        $this->admin = User::factory()->create([
            'institution_id' => $this->institution->id,
            'email' => 'admin@apex.edu',
            'status' => 'active',
            'two_factor_secret' => 'secret123',
            'two_factor_confirmed_at' => now(),
        ]);
        $this->admin->assignRole(RoleName::Admin->value);

        $this->teacherA = User::factory()->create([
            'institution_id' => $this->institution->id,
            'email' => 'teacher.a@apex.edu',
            'status' => 'active',
        ]);
        $this->teacherA->assignRole(RoleName::Teacher->value);

        $this->teacherB = User::factory()->create([
            'institution_id' => $this->institution->id,
            'email' => 'teacher.b@apex.edu',
            'status' => 'active',
        ]);
        $this->teacherB->assignRole(RoleName::Teacher->value);

        $this->paidStudentUser = User::factory()->create([
            'institution_id' => $this->institution->id,
            'email' => 'paid@apex.edu',
            'status' => 'active',
        ]);
        $this->paidStudentUser->assignRole(RoleName::Student->value);

        $this->unpaidStudentUser = User::factory()->create([
            'institution_id' => $this->institution->id,
            'email' => 'unpaid@apex.edu',
            'status' => 'active',
        ]);
        $this->unpaidStudentUser->assignRole(RoleName::Student->value);

        $this->unenrolledStudentUser = User::factory()->create([
            'institution_id' => $this->institution->id,
            'email' => 'unenrolled@apex.edu',
            'status' => 'active',
        ]);
        $this->unenrolledStudentUser->assignRole(RoleName::Student->value);

        $this->parentUser = User::factory()->create([
            'institution_id' => $this->institution->id,
            'email' => 'parent@apex.edu',
            'status' => 'active',
        ]);
        $this->parentUser->assignRole(RoleName::Parent->value);

        $this->otherInstitutionUser = User::factory()->create([
            'institution_id' => $this->otherInstitution->id,
            'email' => 'admin@horizon.edu',
            'status' => 'active',
            'two_factor_secret' => 'secret123',
            'two_factor_confirmed_at' => now(),
        ]);
        $this->otherInstitutionUser->assignRole(RoleName::Admin->value);

        $this->paidStudent = Student::create([
            'institution_id' => $this->institution->id,
            'user_id' => $this->paidStudentUser->id,
            'student_code' => 'ASI-26-00101',
            'first_name' => 'Ada',
            'last_name' => 'Lovelace',
            'dob' => '2007-04-12',
            'status' => StudentStatus::Active,
            'kind' => StudentKind::Institute,
        ]);

        $this->unpaidStudent = Student::create([
            'institution_id' => $this->institution->id,
            'user_id' => $this->unpaidStudentUser->id,
            'student_code' => 'ASI-26-00102',
            'first_name' => 'Alan',
            'last_name' => 'Turing',
            'dob' => '2007-06-23',
            'status' => StudentStatus::Active,
            'kind' => StudentKind::Institute,
        ]);

        $this->unenrolledStudent = Student::create([
            'institution_id' => $this->institution->id,
            'user_id' => $this->unenrolledStudentUser->id,
            'student_code' => 'ASI-26-00103',
            'first_name' => 'Grace',
            'last_name' => 'Hopper',
            'dob' => '2007-12-09',
            'status' => StudentStatus::Active,
            'kind' => StudentKind::Institute,
        ]);

        $guardian = Guardian::create([
            'institution_id' => $this->institution->id,
            'user_id' => $this->parentUser->id,
            'relationship' => 'mother',
        ]);
        $guardian->students()->attach($this->paidStudent->id, [
            'institution_id' => $this->institution->id,
            'is_primary' => true,
        ]);

        $this->physicsClass = SchoolClass::create([
            'institution_id' => $this->institution->id,
            'teacher_id' => $this->teacherA->id,
            'title' => 'AL Physics 2026',
            'subject' => 'Physics',
            'kind' => ClassKind::InstituteClass,
            'fee_amount' => 4000.00,
            'status' => 'active',
        ]);

        foreach ([$this->paidStudent, $this->unpaidStudent] as $enrolled) {
            Enrollment::create([
                'institution_id' => $this->institution->id,
                'student_id' => $enrolled->id,
                'class_id' => $this->physicsClass->id,
                'status' => EnrollmentStatus::Active->value,
                'source' => 'manual',
                'enrolled_at' => '2026-10-01 00:00:00',
            ]);
        }

        Payment::create([
            'institution_id' => $this->institution->id,
            'student_id' => $this->paidStudent->id,
            'class_id' => $this->physicsClass->id,
            'month' => '2026-12-01',
            'base_amount' => 4000.00,
            'discount_amount' => 0.00,
            'amount' => 4000.00,
            'status' => PaymentStatus::Paid,
            'submitted_by' => $this->paidStudentUser->id,
            'submitted_at' => now()->subDay(),
            'reviewed_by' => $this->admin->id,
            'reviewed_at' => now()->subHours(10),
        ]);

        $this->pdfBinaryContent = "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF\n";
        $this->videoBinaryContent = "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom"
            .'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789'
            .'abcdefghijklmnopqrstuvwxyz_TAIL_MARKER';

        /** @var LearningMaterialService $materialService */
        $materialService = app(LearningMaterialService::class);

        $this->downloadablePdfMaterial = $materialService->create($this->teacherA, $this->physicsClass, [
            'title' => 'Mechanics Full Tute',
            'kind' => MaterialKind::File->value,
            'visibility' => MaterialVisibility::PaidOnly->value,
            'is_downloadable' => true,
            'month' => '2026-12-01',
        ], UploadedFile::fake()->createWithContent('mechanics-tute.pdf', $this->pdfBinaryContent));

        $this->streamOnlyVideoMaterial = $materialService->create($this->teacherA, $this->physicsClass, [
            'title' => 'Recorded Electromagnetism Lecture',
            'kind' => MaterialKind::File->value,
            'visibility' => MaterialVisibility::PaidOnly->value,
            'is_downloadable' => false,
            'month' => '2026-12-01',
        ], UploadedFile::fake()->createWithContent('lecture-em.mp4', $this->videoBinaryContent));

        $this->previewPdfMaterial = $materialService->create($this->teacherA, $this->physicsClass, [
            'title' => 'Free Preview Syllabus',
            'kind' => MaterialKind::File->value,
            'visibility' => MaterialVisibility::Preview->value,
            'is_downloadable' => true,
            'month' => '2026-12-01',
        ], UploadedFile::fake()->createWithContent('syllabus-preview.pdf', $this->pdfBinaryContent));
    }

    public function test_signed_url_expiration_tampering_and_authentication_are_enforced(): void
    {
        // Guest redirected
        $signedDownload = $this->downloadablePdfMaterial->getDownloadUrl(60, $this->paidStudent->id);
        $this->get($signedDownload)->assertRedirect();

        // Unsigned request rejected (403 InvalidSignatureException)
        $this->actingAs($this->paidStudentUser)
            ->get(route('materials.download', ['material' => $this->downloadablePdfMaterial->id]))
            ->assertForbidden();

        $this->actingAs($this->paidStudentUser)
            ->get(route('materials.stream', ['material' => $this->streamOnlyVideoMaterial->id]))
            ->assertForbidden();

        // Tampered signature rejected
        $this->actingAs($this->paidStudentUser)
            ->get($signedDownload.'tamper')
            ->assertForbidden();

        // Expired signed URL rejected
        $shortUrl = $this->streamOnlyVideoMaterial->getStreamUrl(1, $this->paidStudent->id);
        $this->travel(2)->minutes();

        $this->actingAs($this->paidStudentUser)
            ->get($shortUrl)
            ->assertForbidden();
    }

    public function test_paid_student_can_download_and_stream_while_unpaid_unenrolled_and_foreign_users_are_blocked(): void
    {
        // Paid student downloads PDF with private no-store headers
        $dlResponse = $this->actingAs($this->paidStudentUser)
            ->get($this->downloadablePdfMaterial->getDownloadUrl(60, $this->paidStudent->id));

        $dlResponse->assertOk();
        $dlResponse->assertHeader('Content-Type', 'application/pdf');
        $dlResponse->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('attachment;', (string) $dlResponse->headers->get('Content-Disposition'));
        $this->assertStringContainsString('no-store', (string) $dlResponse->headers->get('Cache-Control'));
        $this->assertSame($this->pdfBinaryContent, $dlResponse->streamedContent());

        // Paid student linked guardian (parent) can download on child's behalf
        $this->actingAs($this->parentUser)
            ->get($this->downloadablePdfMaterial->getDownloadUrl(60, $this->paidStudent->id))
            ->assertOk();

        // Unpaid enrolled student blocked even with freshly minted signed URL
        $this->actingAs($this->unpaidStudentUser)
            ->get($this->downloadablePdfMaterial->getDownloadUrl(60, $this->unpaidStudent->id))
            ->assertForbidden();

        $this->actingAs($this->unpaidStudentUser)
            ->get($this->streamOnlyVideoMaterial->getStreamUrl(60, $this->unpaidStudent->id))
            ->assertForbidden();

        // Unenrolled student blocked even on Preview material & generic FileAsset route
        $this->actingAs($this->unenrolledStudentUser)
            ->get($this->previewPdfMaterial->getDownloadUrl())
            ->assertForbidden();

        $genericPreviewUrl = URL::temporarySignedRoute('files.download', now()->addMinutes(10), [
            'uuid' => $this->previewPdfMaterial->file->uuid,
        ]);
        $this->actingAs($this->unenrolledStudentUser)
            ->get($genericPreviewUrl)
            ->assertForbidden();

        // Different teacher & different institution blocked via tightened FileAssetPolicy
        $genericPaidPdfUrl = URL::temporarySignedRoute('files.download', now()->addMinutes(10), [
            'uuid' => $this->downloadablePdfMaterial->file->uuid,
        ]);
        $this->actingAs($this->teacherB)
            ->get($genericPaidPdfUrl)
            ->assertForbidden();

        $this->actingAs($this->otherInstitutionUser)
            ->get($this->downloadablePdfMaterial->getDownloadUrl())
            ->assertForbidden();
    }

    public function test_stream_only_video_blocks_direct_download_for_student_and_plays_in_library_modal(): void
    {
        // Paid student cannot hit download endpoint on is_downloadable = false material
        $this->actingAs($this->paidStudentUser)
            ->get($this->streamOnlyVideoMaterial->getDownloadUrl(60, $this->paidStudent->id))
            ->assertForbidden();

        // Paid student cannot bypass via generic FileDownloadController attachment download either
        $genericVideoDl = URL::temporarySignedRoute('files.download', now()->addMinutes(10), [
            'uuid' => $this->streamOnlyVideoMaterial->file->uuid,
            'download' => 1,
        ]);
        $this->actingAs($this->paidStudentUser)
            ->get($genericVideoDl)
            ->assertForbidden();

        // Assigned teacher CAN download even if is_downloadable is false for students
        $this->actingAs($this->teacherA)
            ->get($this->streamOnlyVideoMaterial->getDownloadUrl())
            ->assertOk();

        // MaterialsLibrary opens video player modal with signed materials.stream URL & nodownload protection
        Livewire::actingAs($this->paidStudentUser)
            ->test(MaterialsLibrary::class)
            ->call('openMediaPlayer', $this->streamOnlyVideoMaterial->id)
            ->assertOk()
            ->assertSet('showPlayerModal', true)
            ->assertSet('playingIsVideo', true)
            ->assertSet('playingCanDownload', false)
            ->assertSee('controlsList="nodownload"', false)
            ->assertSee('/materials/'.$this->streamOnlyVideoMaterial->id.'/stream');
    }

    public function test_video_streaming_supports_http_206_byte_ranges_and_416_unsatisfiable_ranges(): void
    {
        $totalSize = strlen($this->videoBinaryContent);
        $streamUrl = $this->streamOnlyVideoMaterial->getStreamUrl(60, $this->paidStudent->id);

        // 1. Full stream (no Range header) -> 200 OK with Accept-Ranges & exact full payload
        $full = $this->actingAs($this->paidStudentUser)->get($streamUrl);
        $full->assertOk();
        $full->assertHeader('Accept-Ranges', 'bytes');
        $full->assertHeader('Content-Length', (string) $totalSize);
        $full->assertHeader('Content-Type', 'video/mp4');
        $this->assertStringContainsString('inline;', (string) $full->headers->get('Content-Disposition'));
        $this->assertSame($this->videoBinaryContent, $full->streamedContent());

        // 2. Leading partial range: bytes=0-15 -> 206 Partial Content
        $headRange = $this->actingAs($this->paidStudentUser)
            ->withHeaders(['Range' => 'bytes=0-15'])
            ->get($streamUrl);

        $headRange->assertStatus(206);
        $headRange->assertHeader('Accept-Ranges', 'bytes');
        $headRange->assertHeader('Content-Range', "bytes 0-15/{$totalSize}");
        $headRange->assertHeader('Content-Length', '16');
        $this->assertSame(substr($this->videoBinaryContent, 0, 16), $headRange->streamedContent());

        // 3. Middle seek range: bytes=24-43 -> 206 Partial Content
        $midRange = $this->actingAs($this->paidStudentUser)
            ->withHeaders(['Range' => 'bytes=24-43'])
            ->get($streamUrl);

        $midRange->assertStatus(206);
        $midRange->assertHeader('Content-Range', "bytes 24-43/{$totalSize}");
        $midRange->assertHeader('Content-Length', '20');
        $this->assertSame(substr($this->videoBinaryContent, 24, 20), $midRange->streamedContent());

        // 4. Open-ended range: bytes=50- -> 206 Partial Content until EOF
        $openEndOffset = $totalSize - 1;
        $openExpectedLength = $totalSize - 50;
        $openRange = $this->actingAs($this->paidStudentUser)
            ->withHeaders(['Range' => 'bytes=50-'])
            ->get($streamUrl);

        $openRange->assertStatus(206);
        $openRange->assertHeader('Content-Range', "bytes 50-{$openEndOffset}/{$totalSize}");
        $openRange->assertHeader('Content-Length', (string) $openExpectedLength);
        $this->assertSame(substr($this->videoBinaryContent, 50), $openRange->streamedContent());

        // 5. Suffix range: bytes=-12 -> 206 Partial Content last 12 bytes
        $suffixStart = $totalSize - 12;
        $suffixRange = $this->actingAs($this->paidStudentUser)
            ->withHeaders(['Range' => 'bytes=-12'])
            ->get($streamUrl);

        $suffixRange->assertStatus(206);
        $suffixRange->assertHeader('Content-Range', "bytes {$suffixStart}-{$openEndOffset}/{$totalSize}");
        $suffixRange->assertHeader('Content-Length', '12');
        $this->assertSame(substr($this->videoBinaryContent, -12), $suffixRange->streamedContent());

        // 6. Invalid / out-of-bounds range -> 416 Range Not Satisfiable
        $oobRange = $this->actingAs($this->paidStudentUser)
            ->withHeaders(['Range' => 'bytes=99999-100050'])
            ->get($streamUrl);

        $oobRange->assertStatus(416);
        $oobRange->assertHeader('Content-Range', "bytes */{$totalSize}");

        // 7. Generic /files/download/{uuid} also honors byte range requests cleanly
        $genericVideoUrl = URL::temporarySignedRoute('files.download', now()->addMinutes(10), [
            'uuid' => $this->streamOnlyVideoMaterial->file->uuid,
            'inline' => 1,
        ]);
        $genericRange = $this->actingAs($this->paidStudentUser)
            ->withHeaders(['Range' => 'bytes=4-11'])
            ->get($genericVideoUrl);

        $genericRange->assertStatus(206);
        $genericRange->assertHeader('Content-Range', "bytes 4-11/{$totalSize}");
        $this->assertSame('ftypmp42', $genericRange->streamedContent());
    }
}
