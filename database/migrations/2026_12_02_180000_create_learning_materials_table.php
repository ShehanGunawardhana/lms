<?php

declare(strict_types=1);

use App\Enums\MaterialVisibility;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('learning_materials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->foreignId('class_id')->constrained('school_classes')->cascadeOnDelete();
            $table->foreignId('session_id')->nullable()->constrained('class_sessions')->nullOnDelete();
            $table->nullableMorphs('materialable'); // SchoolClass | ClassSession | Activity
            $table->string('title', 255);
            $table->text('description')->nullable();
            $table->string('kind', 20); // file | link | note
            $table->foreignId('file_id')->nullable()->constrained('file_assets')->nullOnDelete();
            $table->string('url', 1000)->nullable();
            $table->longText('content')->nullable();
            $table->string('visibility', 20)->default(MaterialVisibility::PaidOnly->value); // paid_only | preview
            $table->boolean('is_printable')->default(false);
            $table->boolean('is_downloadable')->default(true);
            $table->date('month'); // Canonical first day of billing month (YYYY-MM-01)
            $table->unsignedInteger('sort')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->softDeletes();
            $table->timestamps();

            $table->index(['institution_id', 'class_id', 'month', 'sort'], 'lm_inst_class_month_sort_idx');
            $table->index(['institution_id', 'session_id', 'sort'], 'lm_inst_session_sort_idx');
            $table->index(['institution_id', 'is_printable', 'month'], 'lm_inst_print_month_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('learning_materials');
    }
};
