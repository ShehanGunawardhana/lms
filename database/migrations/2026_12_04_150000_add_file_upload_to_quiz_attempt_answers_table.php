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
        Schema::table('quiz_attempt_answers', function (Blueprint $table): void {
            $table->foreignId('file_asset_id')
                ->nullable()
                ->after('text_answer')
                ->constrained('file_assets')
                ->nullOnDelete();

            $table->index('file_asset_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('quiz_attempt_answers', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('file_asset_id');
        });
    }
};
