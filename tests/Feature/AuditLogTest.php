<?php

use App\Enums\RoleName;
use App\Livewire\Admin\AuditLogViewer;
use App\Models\Institution;
use App\Models\User;
use App\Services\InstitutionContext;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SuperAdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(SuperAdminSeeder::class);
});

test('audit helper records event with causer and institution context', function () {
    $admin = User::factory()->create(['status' => 'active']);
    $admin->assignRole(RoleName::Admin->value);

    $this->actingAs($admin);

    $targetUser = User::factory()->create(['name' => 'John Parent', 'status' => 'pending']);

    audit('parent.approved', 'Approved parent account registration', $targetUser, ['reason' => 'Identity verified']);

    $log = Activity::where('event', 'parent.approved')->first();

    expect($log)->not->toBeNull();
    expect($log->description)->toBe('Approved parent account registration');
    expect($log->causer_id)->toBe($admin->id);
    expect($log->subject_id)->toBe($targetUser->id);
    expect($log->properties['reason'])->toBe('Identity verified');
});

test('unauthorized user gets 403 on audit viewer', function () {
    $student = User::factory()->create(['status' => 'active']);
    $student->assignRole(RoleName::Student->value);

    $this->actingAs($student)
        ->get('/admin/audit')
        ->assertStatus(403);
});

test('authorized admin can access audit viewer and livewire filters events', function () {
    $admin = User::factory()->create([
        'status' => 'active',
        'two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'),
        'two_factor_confirmed_at' => now(),
    ]);
    $admin->assignRole(RoleName::Admin->value);

    // Create sample audit entries
    activity()->event('payment.approved')->log('Approved bank slip #1042');
    activity()->event('student.registered')->log('Registered student John Doe');

    $this->actingAs($admin)
        ->get('/admin/audit')
        ->assertStatus(200)
        ->assertSee('System Audit Log')
        ->assertSee('Approved bank slip #1042');

    Livewire::actingAs($admin)
        ->test(AuditLogViewer::class)
        ->assertSee('Approved bank slip #1042')
        ->assertSee('Registered student John Doe')
        ->set('search', 'bank slip')
        ->assertSee('Approved bank slip #1042')
        ->assertDontSee('Registered student John Doe');
});

test('audit viewer enforces rbac 2fa and strict multi institution isolation', function () {
    $institutionA = Institution::first();
    $institutionB = Institution::create([
        'name' => 'Foreign Academy',
        'slug' => 'foreign-academy',
        'code' => 'FRG',
        'type' => 'institute',
        'is_active' => true,
    ]);

    app(InstitutionContext::class)->set($institutionA);

    $adminA = User::factory()->create([
        'institution_id' => $institutionA->id,
        'status' => 'active',
        'two_factor_secret' => 'secret123',
        'two_factor_confirmed_at' => now(),
    ]);
    $adminA->assignRole(RoleName::Admin->value);

    $adminNo2Fa = User::factory()->create([
        'institution_id' => $institutionA->id,
        'status' => 'active',
        'two_factor_secret' => null,
        'two_factor_confirmed_at' => null,
    ]);
    $adminNo2Fa->assignRole(RoleName::Admin->value);

    $cashier = User::factory()->create([
        'institution_id' => $institutionA->id,
        'status' => 'active',
        'two_factor_secret' => 'secret123',
        'two_factor_confirmed_at' => now(),
    ]);
    $cashier->assignRole(RoleName::Cashier->value);

    $teacher = User::factory()->create([
        'institution_id' => $institutionA->id,
        'status' => 'active',
        'two_factor_secret' => 'secret123',
        'two_factor_confirmed_at' => now(),
    ]);
    $teacher->assignRole(RoleName::Teacher->value);

    $foreignAdmin = User::factory()->create([
        'institution_id' => $institutionB->id,
        'name' => 'Foreign Actor',
        'status' => 'active',
    ]);

    app(InstitutionContext::class)->set($institutionB);
    $foreignTagged = audit('payment.approved', 'Foreign institution secret payment', $foreignAdmin, ['secret' => 'leak-001'], $foreignAdmin);
    $foreignUntagged = activity()
        ->causedBy($foreignAdmin)
        ->event('settings.updated')
        ->log('Foreign actor changed settings without tag');

    app(InstitutionContext::class)->set($institutionA);
    audit('parent.approved', 'Local institution parent approval', $adminA, ['note' => 'verified'], $adminA);

    $this->actingAs($adminNo2Fa)->get(route('admin.audit'))->assertRedirect();
    $this->actingAs($cashier)->get(route('admin.audit'))->assertForbidden();
    $this->actingAs($teacher)->get(route('admin.audit'))->assertForbidden();

    Livewire::actingAs($adminA)
        ->test(AuditLogViewer::class)
        ->assertSee('Local institution parent approval')
        ->assertDontSee('Foreign institution secret payment')
        ->assertDontSee('Foreign actor changed settings without tag')
        ->call('inspectLog', (int) $foreignTagged->id)
        ->assertNotFound();

    Livewire::actingAs($adminA)
        ->test(AuditLogViewer::class)
        ->call('inspectLog', (int) $foreignUntagged->id)
        ->assertNotFound();
});

test('audit viewer supports category event actor target date range filters inspector and exports', function () {
    $institution = Institution::first();
    $institution->update(['timezone' => 'UTC']);
    app(InstitutionContext::class)->set($institution);

    $admin = User::factory()->create([
        'institution_id' => $institution->id,
        'name' => 'Alice Auditor',
        'email' => 'alice.auditor@lms.test',
        'status' => 'active',
        'two_factor_secret' => 'secret123',
        'two_factor_confirmed_at' => now(),
    ]);
    $admin->assignRole(RoleName::Admin->value);

    $cashier = User::factory()->create([
        'institution_id' => $institution->id,
        'name' => 'Bob Cashier',
        'email' => 'bob.cashier@lms.test',
        'status' => 'active',
    ]);

    $studentTarget = User::factory()->create([
        'institution_id' => $institution->id,
        'name' => 'Target Student',
        'status' => 'active',
    ]);

    Carbon::setTestNow('2026-12-01 10:00:00');
    $olderLog = audit('payment.approved', 'Verified monthly receipt #5501', $studentTarget, ['amount' => 4500, 'reference' => 'REF-5501'], $cashier);

    Carbon::setTestNow('2026-12-06 15:00:00');
    $recentLog = audit('attendance.manual', 'Marked manual attendance override', $studentTarget, ['reason' => 'QR worn'], $admin);
    activity()->event('bulk_csv.imported')->withProperties(['institution_id' => $institution->id, 'entity' => 'students'])->log('Automated bulk CSV job');

    $component = Livewire::actingAs($admin)
        ->test(AuditLogViewer::class)
        ->assertSee('Verified monthly receipt #5501')
        ->assertSee('Marked manual attendance override')
        ->assertSee('Automated bulk CSV job');

    // Category filter
    $component->set('categoryFilter', 'finance')
        ->assertSee('Verified monthly receipt #5501')
        ->assertDontSee('Marked manual attendance override');

    // Actor filter (system vs user)
    $component->call('resetFilters')
        ->set('actorFilter', 'system')
        ->assertSee('Automated bulk CSV job')
        ->assertDontSee('Verified monthly receipt #5501')
        ->set('actorFilter', (string) $admin->id)
        ->assertSee('Marked manual attendance override')
        ->assertDontSee('Automated bulk CSV job');

    // Date range filter
    $component->call('resetFilters')
        ->set('fromDate', '2026-12-05')
        ->set('toDate', '2026-12-06')
        ->assertSee('Marked manual attendance override')
        ->assertDontSee('Verified monthly receipt #5501');

    // Target resource & metadata search
    $component->call('resetFilters')
        ->set('subjectTypeFilter', User::class)
        ->set('search', 'REF-5501')
        ->assertSee('Verified monthly receipt #5501')
        ->assertDontSee('Marked manual attendance override');

    // Property inspector modal
    $component->call('inspectLog', (int) $recentLog->id)
        ->assertSet('showInspectorModal', true)
        ->assertSee('QR worn')
        ->call('closeInspector')
        ->assertSet('showInspectorModal', false);

    // Filtered exports (CSV, XLSX, PDF)
    $component->call('resetFilters')
        ->call('exportCsv')->assertFileDownloaded()
        ->call('exportXlsx')->assertFileDownloaded()
        ->call('exportPdf')->assertFileDownloaded();

    $this->assertNotNull($olderLog);
});
