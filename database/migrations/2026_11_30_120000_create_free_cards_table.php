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
        Schema::create('free_cards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('class_id')->nullable()->constrained('school_classes')->nullOnDelete();
            $table->string('type', 20)->default('full'); // full, half (§5.4)
            $table->string('reason', 255);
            $table->foreignId('granted_by')->constrained('users')->cascadeOnDelete();
            $table->date('starts_on');
            $table->date('review_on')->nullable();
            $table->date('expires_on')->nullable();
            $table->string('status', 30)->default('active'); // active, under_review, expired, revoked
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('revocation_reason')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('last_reminder_sent_at')->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->index(['institution_id', 'status']);
            $table->index(['institution_id', 'student_id']);
            $table->index(['institution_id', 'class_id']);
            $table->index(['review_on', 'status']);
            $table->index(['expires_on', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('free_cards');
    }
};
