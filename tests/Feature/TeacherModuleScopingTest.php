<?php

declare(strict_types=1);

use App\Enums\ClassKind;
use App\Enums\QuestionType;
use App\Enums\RoleName;
use App\Livewire\Teacher\QuestionBank;
use App\Livewire\Teacher\QuizBuilder;
use App\Models\Institution;
use App\Models\Question;
use App\Models\Quiz;
use App\Models\SchoolClass;
use App\Models\User;
use App\Services\InstitutionContext;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SuperAdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(SuperAdminSeeder::class);

    $this->institution = Institution::firstOrFail();
    app(InstitutionContext::class)->set($this->institution);

    $this->nurseryTeacher = User::factory()->create([
        'institution_id' => $this->institution->id,
        'status' => 'active',
        'name' => 'Nursery Teacher',
    ]);
    $this->nurseryTeacher->assignRole(RoleName::Teacher->value);

    $this->nurseryClass = SchoolClass::create([
        'institution_id' => $this->institution->id,
        'teacher_id' => $this->nurseryTeacher->id,
        'title' => 'Sunshine Playgroup',
        'kind' => ClassKind::NurseryGroup,
        'fee_amount' => 4500,
        'status' => 'active',
    ]);

    $this->instituteLecturer = User::factory()->create([
        'institution_id' => $this->institution->id,
        'status' => 'active',
        'name' => 'Institute Lecturer',
    ]);
    $this->instituteLecturer->assignRole(RoleName::Teacher->value);

    $this->instituteClass = SchoolClass::create([
        'institution_id' => $this->institution->id,
        'teacher_id' => $this->instituteLecturer->id,
        'title' => 'A/L Physics',
        'kind' => ClassKind::InstituteClass,
        'fee_amount' => 6000,
        'status' => 'active',
    ]);
});

it('prevents nursery-only teacher from accessing lecture materials and institute assignments', function () {
    $this->actingAs($this->nurseryTeacher)
        ->get(route('teacher.materials.index'))
        ->assertForbidden();

    $this->actingAs($this->nurseryTeacher)
        ->get(route('teacher.assignments'))
        ->assertForbidden();

    $this->actingAs($this->nurseryTeacher)
        ->get(route('teacher.activities'))
        ->assertOk()
        ->assertDontSee(route('teacher.materials.index'))
        ->assertDontSee(route('teacher.assignments'));
});

it('prevents institute-only lecturer from accessing nursery activities', function () {
    $this->actingAs($this->instituteLecturer)
        ->get(route('teacher.activities'))
        ->assertForbidden();

    $this->actingAs($this->instituteLecturer)
        ->get(route('teacher.materials.index'))
        ->assertOk()
        ->assertDontSee(route('teacher.activities'));
});

it('scopes quiz builder list and modal layers cleanly per teacher', function () {
    $instituteQuiz = Quiz::factory()->published()->create([
        'institution_id' => $this->institution->id,
        'created_by' => $this->instituteLecturer->id,
        'class_id' => $this->instituteClass->id,
        'title' => 'A/L Physics Kinematics Check',
    ]);

    $nurseryQuiz = Quiz::factory()->draft()->create([
        'institution_id' => $this->institution->id,
        'created_by' => $this->nurseryTeacher->id,
        'class_id' => $this->nurseryClass->id,
        'title' => 'Animal Sounds Nursery Game',
    ]);

    Livewire::actingAs($this->nurseryTeacher)
        ->test(QuizBuilder::class)
        ->assertSee('Animal Sounds Nursery Game')
        ->assertDontSee('A/L Physics Kinematics Check')
        ->call('editQuiz', $nurseryQuiz->id)
        ->assertSet('showQuizModal', true)
        ->assertSeeHtml('relative z-10 inline-block')
        ->call('openPreview', $nurseryQuiz->id)
        ->assertSet('showPreviewModal', true)
        ->assertSeeHtml('relative z-10 inline-block');
});

it('switches to failing tab, surfaces error banner, and saves nursery quiz with empty optional inputs', function () {
    Livewire::actingAs($this->nurseryTeacher)
        ->test(QuizBuilder::class)
        ->call('openCreateModal')
        ->set('activeModalTab', 'questions')
        ->set('attachmentType', 'class')
        ->call('saveQuiz')
        ->assertHasErrors(['title', 'selectedClassId'])
        ->assertSet('showQuizModal', true)
        ->assertSet('activeModalTab', 'settings')
        ->assertSee('Please fix the following before saving:');

    Livewire::actingAs($this->nurseryTeacher)
        ->test(QuizBuilder::class)
        ->call('openCreateModal')
        ->set('title', 'Color Matching Check')
        ->set('activeModalTab', 'settings')
        ->set('attachmentType', 'class')
        ->call('saveQuiz')
        ->assertHasErrors(['selectedClassId'])
        ->assertSet('showQuizModal', true)
        ->assertSet('activeModalTab', 'attachment')
        ->assertSee('Please select a class.');

    Livewire::actingAs($this->nurseryTeacher)
        ->test(QuizBuilder::class)
        ->call('openCreateModal')
        ->set('title', 'Color Matching Check')
        ->set('timeLimitMinutes', '')
        ->set('maxAttempts', '')
        ->set('attachmentType', 'class')
        ->set('selectedClassId', $this->nurseryClass->id)
        ->call('saveQuiz')
        ->assertHasNoErrors()
        ->assertSet('showQuizModal', false);

    expect(Quiz::where('title', 'Color Matching Check')->exists())->toBeTrue();
});

it('scopes question bank per teacher, surfaces footer validation errors, and handles cleared penalty marks', function () {
    Question::factory()->create([
        'institution_id' => $this->institution->id,
        'created_by' => $this->instituteLecturer->id,
        'title' => 'Lecturer Physics Question',
    ]);

    Livewire::actingAs($this->nurseryTeacher)
        ->test(QuestionBank::class)
        ->assertDontSee('Lecturer Physics Question')
        ->call('openCreateModal')
        ->call('saveQuestion')
        ->assertHasErrors(['title', 'question_text', 'options'])
        ->assertSee('Cannot save yet:')
        ->set('type', QuestionType::SingleChoice->value)
        ->set('title', 'Identify the Sun Color')
        ->set('question_text', 'What color is the sun?')
        ->set('default_marks', 0.25)
        ->set('default_penalty_marks', '')
        ->set('options', [
            ['text' => 'Yellow', 'is_correct' => true],
            ['text' => 'Blue', 'is_correct' => false],
        ])
        ->call('saveQuestion')
        ->assertHasNoErrors()
        ->assertSet('showModal', false);

    $saved = Question::where('title', 'Identify the Sun Color')->first();
    expect($saved)->not->toBeNull();
    expect((float) $saved->default_marks)->toBe(0.25);
    expect((float) $saved->default_penalty_marks)->toBe(0.0);
});
