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
        Schema::table('quiz_attempts', function (Blueprint $table) {
            $table->foreignId('student_id')->nullable()->after('user_id')->constrained('students')->nullOnDelete();
            $table->boolean('is_parent_assisted')->default(false)->after('time_spent_seconds');
            $table->string('reward_sticker', 64)->nullable()->after('is_parent_assisted');
            $table->text('parent_notes')->nullable()->after('reward_sticker');

            $table->index(['student_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('quiz_attempts', function (Blueprint $table) {
            $table->dropForeign(['student_id']);
            $table->dropIndex(['student_id', 'status']);
            $table->dropColumn(['student_id', 'is_parent_assisted', 'reward_sticker', 'parent_notes']);
        });
    }
};
