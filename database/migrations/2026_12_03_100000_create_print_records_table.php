<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('print_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->foreignId('material_id')->constrained('learning_materials')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('class_id')->constrained('school_classes')->cascadeOnDelete();
            $table->date('month');
            $table->foreignId('printed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('printed_at');
            $table->unsignedInteger('copies')->default(1);
            $table->unsignedBigInteger('reprint_request_id')->nullable()->index();
            $table->string('notes', 500)->nullable();
            $table->timestamps();

            $table->index(['institution_id', 'material_id', 'student_id', 'month'], 'pr_inst_mat_stu_month_idx');
            $table->index(['institution_id', 'printed_at'], 'pr_inst_printed_at_idx');
            $table->index(['institution_id', 'printed_by', 'printed_at'], 'pr_inst_staff_date_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('print_records');
    }
};
