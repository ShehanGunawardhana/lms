<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('attendance_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->foreignId('session_id')->constrained('class_sessions')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->string('status', 20)->default('present'); // present, late, absent, excused
            $table->timestamp('scanned_at')->nullable();
            $table->foreignId('scanned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('method', 20)->default('qr'); // qr, manual
            $table->text('manual_reason')->nullable();
            $table->timestamps();

            $table->unique(['session_id', 'student_id']);
            $table->index(['institution_id', 'session_id']);
            $table->index(['institution_id', 'student_id', 'status']);
        });

        Schema::create('scan_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->foreignId('student_id')->nullable()->constrained('students')->nullOnDelete();
            $table->foreignId('session_id')->nullable()->constrained('class_sessions')->nullOnDelete();
            $table->foreignId('token_id')->nullable()->constrained('student_tokens')->nullOnDelete();
            $table->string('result', 30); // ok, duplicate, outside_window, not_enrolled, revoked, unknown, blocked_unpaid
            $table->string('station', 50)->default('attendance');
            $table->foreignId('scanned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('raw_payload_hash', 64)->nullable();
            $table->string('notes', 500)->nullable();
            $table->timestamps();

            $table->index(['institution_id', 'result', 'created_at']);
            $table->index(['institution_id', 'student_id', 'created_at']);
            $table->index(['institution_id', 'session_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('scan_logs');
        Schema::dropIfExists('attendance_records');
    }
};
