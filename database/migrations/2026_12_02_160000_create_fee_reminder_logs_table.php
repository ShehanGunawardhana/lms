<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fee_reminder_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('class_id')->constrained('school_classes')->cascadeOnDelete();
            $table->date('month');
            $table->string('reminder_type', 30)->default('due_reminder');
            $table->unsignedInteger('recipients_count')->default(0);
            $table->timestamp('sent_at');
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(
                ['institution_id', 'student_id', 'class_id', 'month', 'reminder_type'],
                'fee_reminder_unique_slot'
            );
            $table->index(['institution_id', 'month', 'sent_at'], 'fee_reminder_inst_month_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fee_reminder_logs');
    }
};
