<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->foreignId('payment_id')->unique()->constrained('payments')->cascadeOnDelete();
            $table->string('number', 60);
            $table->timestamp('issued_at');
            $table->foreignId('pdf_file_id')->nullable()->constrained('file_assets')->nullOnDelete();
            $table->softDeletes();
            $table->timestamps();

            $table->unique(['institution_id', 'number'], 'receipts_inst_number_unique');
            $table->index(['institution_id', 'issued_at'], 'receipts_inst_issued_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('receipts');
    }
};
