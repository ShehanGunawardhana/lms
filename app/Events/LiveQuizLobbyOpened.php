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

class LiveQuizLobbyOpened implements ShouldBroadcastNow
{
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    public function __construct(
        public LiveQuizRun $run,
    ) {}

    /**
     * @return array<int, Channel>
     */
    public function broadcastOn(): array
    {
        $channels = [
            new PrivateChannel('live-quiz.'.$this->run->id),
        ];

        if ($this->run->class_session_id !== null) {
            $channels[] = new PrivateChannel('class-session.'.$this->run->class_session_id.'.live-quiz');
        }

        return $channels;
    }

    public function broadcastAs(): string
    {
        return 'live-quiz.lobby_opened';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'run_id' => $this->run->id,
            'quiz_id' => $this->run->quiz_id,
            'class_id' => $this->run->class_id,
            'class_session_id' => $this->run->class_session_id,
            'state' => $this->run->state->value,
            'join_code' => $this->run->join_code,
            'duration_seconds' => $this->run->duration_seconds,
            'require_checkin' => $this->run->require_checkin,
            'current_question' => $this->run->current_question,
            'opened_at' => $this->run->opened_at?->toIso8601String(),
            'server_now' => now()->toIso8601String(),
        ];
    }
}
