<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

describe('Production Deployment Templates & Guide (T-16.7)', function () {
    it('provides complete production guide and Nginx, PHP-FPM, Supervisor, HTTPS, cron, and 50 MB limit configs', function () {
        $guidePath = base_path('docs/PRODUCTION_GUIDE.md');
        $nginxPath = base_path('deploy/nginx/eduportal.conf');
        $phpIniPath = base_path('deploy/php/99-eduportal.ini');
        $phpFpmPath = base_path('deploy/php/eduportal-fpm.conf');
        $supervisorPath = base_path('deploy/supervisor/eduportal-workers.conf');
        $cronPath = base_path('deploy/cron/eduportal.cron');

        expect(file_exists($guidePath))->toBeTrue();
        expect(file_exists($nginxPath))->toBeTrue();
        expect(file_exists($phpIniPath))->toBeTrue();
        expect(file_exists($phpFpmPath))->toBeTrue();
        expect(file_exists($supervisorPath))->toBeTrue();
        expect(file_exists($cronPath))->toBeTrue();

        $nginx = file_get_contents($nginxPath) ?: '';
        expect($nginx)
            ->toContain('listen 443 ssl http2;')
            ->toContain('return 301 https://$host$request_uri;')
            ->toContain('client_max_body_size 64M;')
            ->toContain('proxy_pass http://127.0.0.1:8080;')
            ->toContain('location ^~ /app');

        $phpIni = file_get_contents($phpIniPath) ?: '';
        expect($phpIni)
            ->toContain('upload_max_filesize = 50M')
            ->toContain('post_max_size = 55M')
            ->toContain('session.cookie_secure = 1');

        $phpFpm = file_get_contents($phpFpmPath) ?: '';
        expect($phpFpm)
            ->toContain('php_admin_value[upload_max_filesize] = 50M')
            ->toContain('php_admin_value[post_max_size] = 55M');

        $supervisor = file_get_contents($supervisorPath) ?: '';
        expect($supervisor)
            ->toContain('[program:eduportal-worker]')
            ->toContain('artisan queue:work')
            ->toContain('[program:eduportal-reverb]')
            ->toContain('artisan reverb:start');

        $cron = file_get_contents($cronPath) ?: '';
        expect($cron)->toContain('php artisan schedule:run');

        $guide = file_get_contents($guidePath) ?: '';
        expect($guide)
            ->toContain('50 MB')
            ->toContain('Nginx')
            ->toContain('PHP-FPM')
            ->toContain('Supervisor')
            ->toContain('Reverb')
            ->toContain('HTTPS')
            ->toContain('Restore');
    });
});

describe('Tested Backup & Disaster Recovery Restore Drill (T-16.7)', function () {
    it('backs up database and private storage into a ZIP archive and restores 100% data fidelity after catastrophic wipe', function () {
        $drillRoot = storage_path('framework/testing/restore-drill-'.Str::lower(Str::random(8)));
        $privateDir = $drillRoot.DIRECTORY_SEPARATOR.'private';
        $backupDir = $drillRoot.DIRECTORY_SEPARATOR.'backups';
        $extractDir = $drillRoot.DIRECTORY_SEPARATOR.'extracted';
        $dbPath = $drillRoot.DIRECTORY_SEPARATOR.'database.sqlite';
        $archivePath = $backupDir.DIRECTORY_SEPARATOR.'eduportal-backup-drill.zip';

        File::ensureDirectoryExists($privateDir.DIRECTORY_SEPARATOR.'students'.DIRECTORY_SEPARATOR.'slips');
        File::ensureDirectoryExists($backupDir);
        File::ensureDirectoryExists($extractDir);
        touch($dbPath);

        try {
            config([
                'database.connections.restore_drill' => [
                    'driver' => 'sqlite',
                    'database' => $dbPath,
                    'prefix' => '',
                    'foreign_key_constraints' => true,
                ],
            ]);

            Artisan::call('migrate', [
                '--database' => 'restore_drill',
                '--force' => true,
            ]);

            $now = now()->toDateTimeString();
            $conn = DB::connection('restore_drill');

            $institutionId = $conn->table('institutions')->insertGetId([
                'name' => 'Restore Verification Institute',
                'slug' => 'restore-verify-inst',
                'type' => 'institute',
                'timezone' => 'UTC',
                'locale' => 'en',
                'status' => 'active',
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $adminId = $conn->table('users')->insertGetId([
                'institution_id' => $institutionId,
                'name' => 'Recovery Admin',
                'email' => 'recovery@portal.local',
                'password' => bcrypt('secret-pass'),
                'status' => 'active',
                'locale' => 'en',
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $slipBytes = '%PDF-1.4% Backup Restore Verified Payment Slip Content';
            $slipChecksum = hash('sha256', $slipBytes);
            $slipRelativePath = 'students/slips/slip-001.pdf';
            $slipAbsolutePath = $privateDir.DIRECTORY_SEPARATOR.'students'.DIRECTORY_SEPARATOR.'slips'.DIRECTORY_SEPARATOR.'slip-001.pdf';
            file_put_contents($slipAbsolutePath, $slipBytes);

            $fileAssetId = $conn->table('file_assets')->insertGetId([
                'institution_id' => $institutionId,
                'uuid' => (string) Str::uuid(),
                'disk' => 'private',
                'path' => $slipRelativePath,
                'original_name' => 'slip-001.pdf',
                'mime_verified' => 'application/pdf',
                'size' => strlen($slipBytes),
                'hash_sha256' => $slipChecksum,
                'kind' => 'document',
                'extension' => 'pdf',
                'uploaded_by' => $adminId,
                'scan_status' => 'clean',
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $studentId = $conn->table('students')->insertGetId([
                'institution_id' => $institutionId,
                'student_code' => 'RVI-26-0001',
                'first_name' => 'Alan',
                'last_name' => 'Turing',
                'dob' => '2007-06-23',
                'status' => 'active',
                'kind' => 'institute',
                'registered_by' => $adminId,
                'registered_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $classId = $conn->table('school_classes')->insertGetId([
                'institution_id' => $institutionId,
                'teacher_id' => $adminId,
                'title' => 'Computability & Logic',
                'kind' => 'institute_class',
                'fee_amount' => 7500.00,
                'capacity' => 30,
                'status' => 'active',
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $paymentId = $conn->table('payments')->insertGetId([
                'institution_id' => $institutionId,
                'student_id' => $studentId,
                'class_id' => $classId,
                'month' => '2026-12-01',
                'base_amount' => 7500.00,
                'discount_amount' => 0.00,
                'amount' => 7500.00,
                'status' => 'approved',
                'slip_file_id' => $fileAssetId,
                'reference_no' => 'RESTORE-REF-99',
                'submitted_by' => $adminId,
                'submitted_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $conn->table('receipts')->insert([
                'institution_id' => $institutionId,
                'payment_id' => $paymentId,
                'number' => 'RCP-2026-RESTORE-001',
                'issued_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            // Release SQLite file lock before snapshotting DB into backup ZIP
            unset($conn);
            DB::disconnect('restore_drill');
            DB::purge('restore_drill');
            gc_collect_cycles();

            // Step 1: Create backup archive containing DB snapshot and private files
            $zip = new ZipArchive;
            expect($zip->open($archivePath, ZipArchive::CREATE | ZipArchive::OVERWRITE))->toBeTrue();
            $zip->addFile($dbPath, 'db-dumps/sqlite-eduportal.sqlite');
            $zip->addFile($slipAbsolutePath, 'storage/app/private/'.$slipRelativePath);
            $zip->close();
            expect(file_exists($archivePath))->toBeTrue();

            // Step 2: Simulate catastrophic data & file loss
            $wipeConn = DB::connection('restore_drill');
            $wipeConn->table('receipts')->delete();
            $wipeConn->table('payments')->delete();
            $wipeConn->table('school_classes')->delete();
            $wipeConn->table('students')->delete();
            $wipeConn->table('file_assets')->delete();
            $wipeConn->table('users')->delete();
            $wipeConn->table('institutions')->delete();
            @unlink($slipAbsolutePath);

            expect($wipeConn->table('students')->count())->toBe(0);
            expect($wipeConn->table('receipts')->count())->toBe(0);
            expect(file_exists($slipAbsolutePath))->toBeFalse();

            unset($wipeConn);
            DB::disconnect('restore_drill');
            DB::purge('restore_drill');
            gc_collect_cycles();

            // Step 3: Execute Disaster Recovery Restore from ZIP Archive
            $restoreZip = new ZipArchive;
            expect($restoreZip->open($archivePath))->toBeTrue();
            expect($restoreZip->extractTo($extractDir))->toBeTrue();
            $restoreZip->close();

            $extractedDb = $extractDir.DIRECTORY_SEPARATOR.'db-dumps'.DIRECTORY_SEPARATOR.'sqlite-eduportal.sqlite';
            $extractedSlip = $extractDir.DIRECTORY_SEPARATOR.'storage'.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'private'.DIRECTORY_SEPARATOR.'students'.DIRECTORY_SEPARATOR.'slips'.DIRECTORY_SEPARATOR.'slip-001.pdf';

            expect(file_exists($extractedDb))->toBeTrue();
            expect(file_exists($extractedSlip))->toBeTrue();

            expect(copy($extractedDb, $dbPath))->toBeTrue();
            File::ensureDirectoryExists(dirname($slipAbsolutePath));
            expect(copy($extractedSlip, $slipAbsolutePath))->toBeTrue();

            // Step 4: Verify 100% database & file integrity after restore
            $restoredConn = DB::connection('restore_drill');

            expect($restoredConn->table('institutions')->where('slug', 'restore-verify-inst')->exists())->toBeTrue();
            expect($restoredConn->table('users')->where('email', 'recovery@portal.local')->exists())->toBeTrue();

            $restoredStudent = $restoredConn->table('students')->where('student_code', 'RVI-26-0001')->first();
            expect($restoredStudent)->not->toBeNull();
            expect($restoredStudent->first_name)->toBe('Alan');
            expect($restoredStudent->last_name)->toBe('Turing');

            $restoredReceipt = $restoredConn->table('receipts')->where('number', 'RCP-2026-RESTORE-001')->first();
            expect($restoredReceipt)->not->toBeNull();

            $restoredFile = $restoredConn->table('file_assets')->where('id', $fileAssetId)->first();
            expect($restoredFile)->not->toBeNull();
            expect(file_exists($slipAbsolutePath))->toBeTrue();
            expect(hash_file('sha256', $slipAbsolutePath))->toBe($slipChecksum);
        } finally {
            DB::disconnect('restore_drill');
            DB::purge('restore_drill');
            gc_collect_cycles();
            File::deleteDirectory($drillRoot);
        }
    });
});
