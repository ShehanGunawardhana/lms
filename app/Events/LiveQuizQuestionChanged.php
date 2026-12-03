<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\LiveQuizRun;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class LiveQuizQuestionChanged implements ShouldBroadcastNow
{
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    public function __construct(
        public LiveQuizRun $run,
        public int $totalQuestions = 1,
    ) {}

    /**
     * @return array<int, Channel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('live-quiz.'.$this->run->id),
        ];
    }

    public function broadcastAs(): string
    {
        return 'live-quiz.question_changed';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'run_id' => $this->run->id,
            'quiz_id' => $this->run->quiz_id,
            'current_question' => $this->run->current_question,
            'total_questions' => $this->totalQuestions,
            'remaining_seconds' => $this->run->remainingSeconds(),
            'server_now' => now()->toIso8601String(),
        ];
    }
}
