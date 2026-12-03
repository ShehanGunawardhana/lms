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

class LiveQuizTimerUpdated implements ShouldBroadcastNow
{
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    public function __construct(
        public LiveQuizRun $run,
        public int $addedSeconds = 0,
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
        return 'live-quiz.timer_updated';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'run_id' => $this->run->id,
            'quiz_id' => $this->run->quiz_id,
            'duration_seconds' => $this->run->duration_seconds,
            'added_seconds' => $this->addedSeconds,
            'ends_at' => $this->run->ends_at?->toIso8601String(),
            'remaining_seconds' => $this->run->remainingSeconds(),
            'server_now' => now()->toIso8601String(),
        ];
    }
}
