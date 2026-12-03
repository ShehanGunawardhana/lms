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
        Schema::create('live_quiz_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->foreignId('quiz_id')->constrained('quizzes')->cascadeOnDelete();
            $table->foreignId('class_id')->nullable()->constrained('school_classes')->nullOnDelete();
            $table->foreignId('class_session_id')->nullable()->constrained('class_sessions')->nullOnDelete();
            $table->foreignId('started_by')->constrained('users')->cascadeOnDelete();
            $table->foreignId('ended_by')->nullable()->constrained('users')->nullOnDelete();

            $table->string('state', 24)->default('lobby');
            $table->string('join_code', 16);
            $table->unsignedInteger('duration_seconds')->default(600);
            $table->boolean('require_checkin')->default(true);
            $table->unsignedInteger('current_question')->default(1);

            $table->dateTime('opened_at')->nullable();
            $table->dateTime('started_at')->nullable();
            $table->dateTime('ends_at')->nullable();
            $table->dateTime('ended_at')->nullable();
            $table->json('settings')->nullable();
            $table->timestamps();

            $table->unique(['institution_id', 'join_code']);
            $table->index(['institution_id', 'state']);
            $table->index(['quiz_id', 'state']);
            $table->index(['class_session_id', 'state']);
        });

        Schema::table('quiz_attempts', function (Blueprint $table): void {
            $table->foreignId('live_quiz_run_id')
                ->nullable()
                ->after('quiz_id')
                ->constrained('live_quiz_runs')
                ->nullOnDelete();

            $table->index(['live_quiz_run_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('quiz_attempts', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('live_quiz_run_id');
        });

        Schema::dropIfExists('live_quiz_runs');
    }
};
