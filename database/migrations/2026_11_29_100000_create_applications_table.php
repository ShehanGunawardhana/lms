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
        Schema::create('applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->foreignId('class_id')->constrained('school_classes')->cascadeOnDelete();
            $table->foreignId('student_id')->nullable()->constrained('students')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();

            $table->string('application_number', 40);
            $table->string('status', 32)->default('applied');

            // Student / Applicant Personal Details
            $table->string('student_first_name');
            $table->string('student_last_name');
            $table->string('student_email')->nullable();
            $table->string('student_phone')->nullable();
            $table->date('student_dob')->nullable();
            $table->string('student_gender', 16)->nullable();
            $table->text('student_address')->nullable();
            $table->string('previous_school')->nullable();

            // Guardian / Parent Details
            $table->string('guardian_name');
            $table->string('guardian_relationship', 32)->default('parent');
            $table->string('guardian_phone');
            $table->string('guardian_email')->nullable();
            $table->text('guardian_address')->nullable();

            // Emergency & Medical
            $table->string('emergency_contact_name')->nullable();
            $table->string('emergency_contact_phone')->nullable();
            $table->text('medical_notes')->nullable();

            // Notes and Decision
            $table->text('notes')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_reason')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->unique(['institution_id', 'application_number']);
            $table->index(['institution_id', 'status']);
            $table->index(['institution_id', 'class_id']);
            $table->index(['institution_id', 'student_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('applications');
    }
};
