<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('learning_materials', function (Blueprint $table) {
            $table->foreignId('quiz_id')
                ->nullable()
                ->after('file_id')
                ->constrained('quizzes')
                ->nullOnDelete();

            $table->index(['institution_id', 'quiz_id'], 'lm_inst_quiz_idx');
        });
    }

    public function down(): void
    {
        Schema::table('learning_materials', function (Blueprint $table) {
            $table->dropIndex('lm_inst_quiz_idx');
            $table->dropConstrainedForeignId('quiz_id');
        });
    }
};
