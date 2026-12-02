<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('discounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('class_id')->nullable()->constrained('school_classes')->nullOnDelete();
            $table->string('type', 20); // percent | fixed
            $table->string('category', 30)->default('custom'); // sibling | half_fee | merit | financial_aid | custom
            $table->decimal('value', 10, 2);
            $table->text('reason');
            $table->foreignId('granted_by')->constrained('users');
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->boolean('is_active')->default(true);
            $table->softDeletes();
            $table->timestamps();

            $table->index(['institution_id', 'student_id', 'is_active']);
            $table->index(['institution_id', 'class_id']);
            $table->index(['institution_id', 'starts_on', 'ends_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('discounts');
    }
};
