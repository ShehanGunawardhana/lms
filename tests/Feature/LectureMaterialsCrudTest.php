<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ClassKind;
use App\Enums\MaterialKind;
use App\Enums\MaterialVisibility;
use App\Enums\RoleName;
use App\Livewire\Teacher\MaterialManager;
use App\Models\ClassSession;
use App\Models\FileAsset;
use App\Models\Institution;
use App\Models\LearningMaterial;
use App\Models\SchoolClass;
use App\Models\User;
use App\Services\InstitutionContext;
use App\Services\LearningMaterialService;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class LectureMaterialsCrudTest extends TestCase
{
    use RefreshDatabase;

    private Institution $institution;

    private Institution $otherInstitution;

    private User $admin;

    private User $teacherA;

    private User $teacherB;

    private User $studentUser;

    private User $parentUser;

    private User $otherInstitutionAdmin;

    private SchoolClass $physicsClass;

    private SchoolClass $chemistryClass;

    private SchoolClass $otherInstitutionClass;

    private ClassSession $physicsSession;

    private ClassSession $chemistrySession;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('private');
        Carbon::setTestNow(Carbon::parse('2026-12-02 15:00:00', 'UTC'));
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->institution = Institution::create([
            'name' => 'Apex Science Institute',
            'slug' => 'apex-science',
            'type' => 'institute',
            'timezone' => 'UTC',
            'is_active' => true,
        ]);
        app(InstitutionContext::class)->set($this->institution);

        $this->otherInstitution = Institution::create([
            'name' => 'Horizon Academy',
            'slug' => 'horizon-academy',
            'type' => 'institute',
            'timezone' => 'UTC',
            'is_active' => true,
        ]);

        $this->admin = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Institute Admin',
            'email' => 'admin@apex.edu',
            'status' => 'active',
            'two_factor_secret' => 'secret123',
            'two_factor_confirmed_at' => now(),
        ]);
        $this->admin->assignRole(RoleName::Admin->value);

        $this->teacherA = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Prof. Feynman',
            'email' => 'feynman@apex.edu',
            'status' => 'active',
        ]);
        $this->teacherA->assignRole(RoleName::Teacher->value);

        $this->teacherB = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Prof. Lavoisier',
            'email' => 'lavoisier@apex.edu',
            'status' => 'active',
        ]);
        $this->teacherB->assignRole(RoleName::Teacher->value);

        $this->studentUser = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Student Ada',
            'email' => 'ada@apex.edu',
            'status' => 'active',
        ]);
        $this->studentUser->assignRole(RoleName::Student->value);

        $this->parentUser = User::factory()->create([
            'institution_id' => $this->institution->id,
            'name' => 'Parent Anne',
            'email' => 'anne@apex.edu',
            'status' => 'active',
        ]);
        $this->parentUser->assignRole(RoleName::Parent->value);

        $this->otherInstitutionAdmin = User::factory()->create([
            'institution_id' => $this->otherInstitution->id,
            'name' => 'Horizon Admin',
            'email' => 'admin@horizon.edu',
            'status' => 'active',
            'two_factor_secret' => 'secret123',
            'two_factor_confirmed_at' => now(),
        ]);
        $this->otherInstitutionAdmin->assignRole(RoleName::Admin->value);

        $this->physicsClass = SchoolClass::create([
            'institution_id' => $this->institution->id,
            'teacher_id' => $this->teacherA->id,
            'title' => 'AL Physics 2026',
            'grade_level' => 'Grade 13',
            'subject' => 'Physics',
            'kind' => ClassKind::InstituteClass,
            'monthly_fee' => 3500.00,
            'status' => 'active',
        ]);

        $this->chemistryClass = SchoolClass::create([
            'institution_id' => $this->institution->id,
            'teacher_id' => $this->teacherB->id,
            'title' => 'AL Chemistry 2026',
            'grade_level' => 'Grade 13',
            'subject' => 'Chemistry',
            'kind' => ClassKind::InstituteClass,
            'monthly_fee' => 3200.00,
            'status' => 'active',
        ]);

        $this->otherInstitutionClass = SchoolClass::create([
            'institution_id' => $this->otherInstitution->id,
            'teacher_id' => $this->otherInstitutionAdmin->id,
            'title' => 'Horizon Biology',
            'grade_level' => 'Grade 12',
            'subject' => 'Biology',
            'kind' => ClassKind::InstituteClass,
            'monthly_fee' => 3000.00,
            'status' => 'active',
        ]);

        $this->physicsSession = ClassSession::create([
            'institution_id' => $this->institution->id,
            'class_id' => $this->physicsClass->id,
            'title' => 'Thermodynamics Part 1',
            'date' => '2026-12-05',
            'starts_at' => '09:00:00',
            'ends_at' => '11:00:00',
            'status' => 'scheduled',
        ]);

        $this->chemistrySession = ClassSession::create([
            'institution_id' => $this->institution->id,
            'class_id' => $this->chemistryClass->id,
            'title' => 'Organic Synthesis',
            'date' => '2026-12-06',
            'starts_at' => '14:00:00',
            'ends_at' => '16:00:00',
            'status' => 'scheduled',
        ]);
    }

    public function test_route_rbac_and_navigation_link(): void
    {
        $this->actingAs($this->teacherA)
            ->get(route('teacher.materials.index'))
            ->assertOk()
            ->assertSee('Lecture Materials')
            ->assertSee('Publish Material');

        $this->actingAs($this->admin)
            ->get(route('teacher.materials.index'))
            ->assertOk();

        $this->actingAs($this->studentUser)
            ->get(route('teacher.materials.index'))
            ->assertForbidden();

        $this->actingAs($this->parentUser)
            ->get(route('teacher.materials.index'))
            ->assertForbidden();
    }

    public function test_teacher_can_publish_file_material_attached_to_session_and_month(): void
    {
        $pdf = UploadedFile::fake()->createWithContent(
            'thermo-tute.pdf',
            "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF"
        );

        Livewire::actingAs($this->teacherA)
            ->test(MaterialManager::class)
            ->call('openCreateModal')
            ->set('formClassId', $this->physicsClass->id)
            ->set('formSessionId', $this->physicsSession->id)
            ->set('formTitle', 'Week 1 Thermodynamics Tute')
            ->set('formDescription', 'Complete problem sheet with past paper MCQs.')
            ->set('formKind', MaterialKind::File->value)
            ->set('formFile', $pdf)
            ->set('formVisibility', MaterialVisibility::PaidOnly->value)
            ->set('formIsPrintable', true)
            ->set('formIsDownloadable', false)
            ->set('formSort', 3)
            ->call('saveMaterial')
            ->assertHasNoErrors();

        /** @var LearningMaterial $material */
        $material = LearningMaterial::where('title', 'Week 1 Thermodynamics Tute')->firstOrFail();

        $this->assertSame($this->institution->id, (int) $material->institution_id);
        $this->assertSame($this->physicsClass->id, (int) $material->class_id);
        $this->assertSame($this->physicsSession->id, (int) $material->session_id);
        $this->assertSame(ClassSession::class, $material->materialable_type);
        $this->assertSame($this->physicsSession->id, (int) $material->materialable_id);
        $this->assertSame(MaterialKind::File, $material->kind);
        $this->assertSame(MaterialVisibility::PaidOnly, $material->visibility);
        $this->assertTrue($material->is_printable);
        $this->assertFalse($material->is_downloadable);
        $this->assertSame('2026-12-01', $material->month->toDateString());
        $this->assertSame(3, $material->sort);
        $this->assertNotNull($material->file_id);

        /** @var FileAsset $file */
        $file = FileAsset::findOrFail($material->file_id);
        $this->assertSame('material', $file->purpose);
        $this->assertSame('thermo-tute.pdf', $file->original_name);

        // Existing ClassSession guard sees the attached learning material cleanly.
        $this->assertTrue($this->physicsSession->fresh()->hasAttachedData());

        $this->assertDatabaseHas('activity_log', [
            'event' => 'material.created',
            'subject_type' => LearningMaterial::class,
            'subject_id' => $material->id,
        ]);
    }

    public function test_can_create_link_and_note_materials_for_class_and_month(): void
    {
        Livewire::actingAs($this->teacherA)
            ->test(MaterialManager::class)
            ->call('openCreateModal')
            ->set('formClassId', $this->physicsClass->id)
            ->set('formSessionId', null)
            ->set('formMonth', '2026-11')
            ->set('formTitle', 'MIT Thermodynamics Lecture Video')
            ->set('formKind', MaterialKind::Link->value)
            ->set('formUrl', 'https://ocw.mit.edu/courses/physics-thermo')
            ->set('formVisibility', MaterialVisibility::Preview->value)
            ->set('formIsPrintable', false)
            ->set('formIsDownloadable', false)
            ->call('saveMaterial')
            ->assertHasNoErrors();

        Livewire::actingAs($this->teacherA)
            ->test(MaterialManager::class)
            ->call('openCreateModal')
            ->set('formClassId', $this->physicsClass->id)
            ->set('formMonth', '2026-12')
            ->set('formTitle', 'Quick Formula Summary')
            ->set('formKind', MaterialKind::Note->value)
            ->set('formContent', "PV = nRT\ndU = Q - W")
            ->set('formVisibility', MaterialVisibility::PaidOnly->value)
            ->set('formIsPrintable', true)
            ->set('formIsDownloadable', true)
            ->call('saveMaterial')
            ->assertHasNoErrors();

        $link = LearningMaterial::where('title', 'MIT Thermodynamics Lecture Video')->firstOrFail();
        $this->assertSame(SchoolClass::class, $link->materialable_type);
        $this->assertSame($this->physicsClass->id, (int) $link->materialable_id);
        $this->assertSame('2026-11-01', $link->month->toDateString());
        $this->assertSame(MaterialKind::Link, $link->kind);
        $this->assertSame(MaterialVisibility::Preview, $link->visibility);

        $note = LearningMaterial::where('title', 'Quick Formula Summary')->firstOrFail();
        $this->assertSame(MaterialKind::Note, $note->kind);
        $this->assertTrue($note->is_printable);
        $this->assertSame(2, $this->physicsClass->learningMaterials()->count());
    }

    public function test_can_edit_material_toggle_flags_inline_and_soft_delete(): void
    {
        /** @var LearningMaterialService $service */
        $service = app(LearningMaterialService::class);

        $material = $service->create($this->teacherA, $this->physicsClass, [
            'title' => 'Initial Revision Note',
            'kind' => MaterialKind::Note->value,
            'content' => 'Law 1 & Law 2',
            'visibility' => MaterialVisibility::PaidOnly->value,
            'is_printable' => false,
            'is_downloadable' => true,
            'month' => '2026-12-01',
        ]);

        Livewire::actingAs($this->teacherA)
            ->test(MaterialManager::class)
            ->call('toggleFlag', $material->id, 'visibility')
            ->call('toggleFlag', $material->id, 'is_printable')
            ->call('toggleFlag', $material->id, 'is_downloadable')
            ->assertHasNoErrors();

        $material->refresh();
        $this->assertSame(MaterialVisibility::Preview, $material->visibility);
        $this->assertTrue($material->is_printable);
        $this->assertFalse($material->is_downloadable);

        // Edit and convert from Note to Link
        Livewire::actingAs($this->teacherA)
            ->test(MaterialManager::class)
            ->call('openEditModal', $material->id)
            ->set('formTitle', 'Updated Reference Portal')
            ->set('formKind', MaterialKind::Link->value)
            ->set('formUrl', 'https://example.org/physics-notes')
            ->call('saveMaterial')
            ->assertHasNoErrors();

        $material->refresh();
        $this->assertSame('Updated Reference Portal', $material->title);
        $this->assertSame(MaterialKind::Link, $material->kind);
        $this->assertSame('https://example.org/physics-notes', $material->url);
        $this->assertNull($material->content);

        // Soft delete via UI
        Livewire::actingAs($this->teacherA)
            ->test(MaterialManager::class)
            ->call('confirmDelete', $material->id)
            ->call('deleteMaterial')
            ->assertHasNoErrors();

        $this->assertSoftDeleted('learning_materials', ['id' => $material->id]);
        $this->assertSame(
            1,
            Activity::where('event', 'material.deleted')->where('subject_id', $material->id)->count()
        );
    }

    public function test_teacher_cannot_view_or_modify_another_teachers_class_materials(): void
    {
        /** @var LearningMaterialService $service */
        $service = app(LearningMaterialService::class);

        $chemNote = $service->create($this->teacherB, $this->chemistryClass, [
            'title' => 'Lavoisier Organic Pack',
            'kind' => MaterialKind::Note->value,
            'content' => 'Alkenes reaction mechanism',
            'month' => '2026-12-01',
        ]);

        // Teacher A cannot see Teacher B's class or materials in MaterialManager
        Livewire::actingAs($this->teacherA)
            ->test(MaterialManager::class)
            ->assertDontSee('Lavoisier Organic Pack')
            ->assertDontSee('AL Chemistry 2026');

        // Direct action attempts against Teacher B's material are forbidden
        Livewire::actingAs($this->teacherA)
            ->test(MaterialManager::class)
            ->call('toggleFlag', $chemNote->id, 'visibility')
            ->assertForbidden();

        Livewire::actingAs($this->teacherA)
            ->test(MaterialManager::class)
            ->call('openEditModal', $chemNote->id)
            ->assertForbidden();

        Livewire::actingAs($this->teacherA)
            ->test(MaterialManager::class)
            ->call('confirmDelete', $chemNote->id)
            ->assertForbidden();

        // Direct service invocation by unauthorized teacher also rejects
        $this->expectException(InvalidArgumentException::class);
        $service->create($this->teacherA, $this->chemistryClass, [
            'title' => 'Unauthorized Inject',
            'kind' => MaterialKind::Note->value,
            'content' => 'Blocked',
        ]);
    }

    public function test_service_validates_kind_payloads_and_cross_class_session_mismatches(): void
    {
        /** @var LearningMaterialService $service */
        $service = app(LearningMaterialService::class);

        // Wrong session for physicsClass (belongs to chemistryClass)
        try {
            $service->create($this->admin, $this->physicsClass, [
                'session_id' => $this->chemistrySession->id,
                'title' => 'Mismatched Session Note',
                'kind' => MaterialKind::Note->value,
                'content' => 'Body text',
            ]);
            $this->fail('Expected InvalidArgumentException for cross-class session.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('does not belong', $e->getMessage());
        }

        // Link missing valid URL
        try {
            $service->create($this->admin, $this->physicsClass, [
                'title' => 'Broken URL',
                'kind' => MaterialKind::Link->value,
                'url' => 'not-a-valid-url',
            ]);
            $this->fail('Expected InvalidArgumentException for invalid link URL.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('valid URL', $e->getMessage());
        }

        // File kind missing upload
        try {
            $service->create($this->admin, $this->physicsClass, [
                'title' => 'Missing PDF',
                'kind' => MaterialKind::File->value,
            ]);
            $this->fail('Expected InvalidArgumentException for missing file upload.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('file upload', strtolower($e->getMessage()));
        }
    }

    public function test_multi_tenant_isolation_blocks_other_institution_access(): void
    {
        /** @var LearningMaterialService $service */
        $service = app(LearningMaterialService::class);

        $apexMaterial = $service->create($this->admin, $this->physicsClass, [
            'title' => 'Apex Confidential Tute',
            'kind' => MaterialKind::Note->value,
            'content' => 'Apex-only content',
            'month' => '2026-12-01',
        ]);

        app(InstitutionContext::class)->set($this->otherInstitution);

        Livewire::actingAs($this->otherInstitutionAdmin)
            ->test(MaterialManager::class)
            ->assertDontSee('Apex Confidential Tute')
            ->call('toggleFlag', $apexMaterial->id, 'visibility')
            ->assertNotFound();
    }
}
