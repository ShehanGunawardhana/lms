<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ChatReportStatus;
use App\Models\ChatMessage;
use App\Models\ChatReport;
use App\Models\Institution;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ChatReport>
 */
class ChatReportFactory extends Factory
{
    protected $model = ChatReport::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'institution_id' => Institution::factory(),
            'message_id' => ChatMessage::factory(),
            'reported_by' => User::factory(),
            'reason' => $this->faker->sentence(),
            'status' => ChatReportStatus::Open,
            'reviewed_by' => null,
            'reviewed_at' => null,
            'resolution_notes' => null,
        ];
    }
}
