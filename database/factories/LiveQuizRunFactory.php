<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\LiveQuizRunState;
use App\Models\Institution;
use App\Models\LiveQuizRun;
use App\Models\Quiz;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<LiveQuizRun>
 */
class LiveQuizRunFactory extends Factory
{
    protected $model = LiveQuizRun::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'institution_id' => Institution::factory(),
            'quiz_id' => Quiz::factory(),
            'class_id' => null,
            'class_session_id' => null,
            'started_by' => User::factory(),
            'ended_by' => null,
            'state' => LiveQuizRunState::Lobby,
            'join_code' => Str::upper(Str::random(6)),
            'duration_seconds' => 600,
            'require_checkin' => true,
            'current_question' => 1,
            'opened_at' => now(),
            'started_at' => null,
            'ends_at' => null,
            'ended_at' => null,
            'settings' => null,
        ];
    }
}
