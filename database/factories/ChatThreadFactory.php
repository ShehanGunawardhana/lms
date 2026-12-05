<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ChatThreadStatus;
use App\Models\ChatThread;
use App\Models\Institution;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ChatThread>
 */
class ChatThreadFactory extends Factory
{
    protected $model = ChatThread::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'institution_id' => Institution::factory(),
            'class_id' => SchoolClass::factory(),
            'student_id' => Student::factory(),
            'teacher_id' => User::factory(),
            'guardian_user_id' => null,
            'thread_key' => 'factory:'.Str::uuid()->toString(),
            'status' => ChatThreadStatus::Active,
            'last_message_at' => null,
        ];
    }
}
