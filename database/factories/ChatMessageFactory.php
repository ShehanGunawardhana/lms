<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\ChatMessage;
use App\Models\ChatThread;
use App\Models\Institution;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ChatMessage>
 */
class ChatMessageFactory extends Factory
{
    protected $model = ChatMessage::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'institution_id' => Institution::factory(),
            'thread_id' => ChatThread::factory(),
            'sender_id' => User::factory(),
            'body' => $this->faker->sentence(),
            'file_id' => null,
            'read_at' => null,
            'flagged_at' => null,
            'flagged_by' => null,
        ];
    }
}
