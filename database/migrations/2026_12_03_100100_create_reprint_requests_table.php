<?php

declare(strict_types=1);

use App\Enums\ReprintRequestStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reprint_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->foreignId('print_record_id')->constrained('print_records')->cascadeOnDelete();
            $table->foreignId('requested_by')->constrained('users')->cascadeOnDelete();
            $table->text('reason');
            $table->string('status', 20)->default(ReprintRequestStatus::Pending->value);
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_notes', 500)->nullable();
            $table->timestamp('used_at')->nullable();
            $table->timestamps();

            $table->index(['institution_id', 'status', 'created_at'], 'rr_inst_status_created_idx');
            $table->index(['institution_id', 'print_record_id', 'status'], 'rr_inst_record_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reprint_requests');
    }
};
