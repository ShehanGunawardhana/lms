<?php

declare(strict_types=1);

use App\Enums\PaymentStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('class_id')->constrained('school_classes')->cascadeOnDelete();
            $table->date('month'); // Canonical first day of billing month (YYYY-MM-01)
            $table->decimal('base_amount', 10, 2)->default(0);
            $table->decimal('discount_amount', 10, 2)->default(0);
            $table->decimal('amount', 10, 2);
            $table->string('status', 20)->default(PaymentStatus::Pending->value); // pending | approved | rejected
            $table->foreignId('slip_file_id')->nullable()->constrained('file_assets')->nullOnDelete();
            $table->string('slip_hash', 64)->nullable();
            $table->string('reference_no', 100)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('reject_reason')->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->index(['institution_id', 'student_id', 'class_id', 'month', 'status'], 'payments_slot_status_idx');
            $table->index(['institution_id', 'slip_hash'], 'payments_inst_hash_idx');
            $table->index(['institution_id', 'reference_no'], 'payments_inst_ref_idx');
            $table->index(['institution_id', 'status', 'submitted_at'], 'payments_queue_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
