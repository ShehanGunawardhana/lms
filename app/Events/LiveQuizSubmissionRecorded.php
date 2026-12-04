<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\LiveQuizRun;
use App\Models\QuizAttempt;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class LiveQuizSubmissionRecorded implements ShouldBroadcastNow
{
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    public function __construct(
        public LiveQuizRun $run,
        public QuizAttempt $attempt,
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
        return 'live-quiz.submission_recorded';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'run_id' => $this->run->id,
            'quiz_id' => $this->run->quiz_id,
            'attempt_id' => $this->attempt->id,
            'student_id' => $this->attempt->student_id,
            'status' => $this->attempt->status->value,
            'score' => (float) ($this->attempt->score ?? 0),
            'total_marks' => (float) ($this->attempt->total_marks ?? 0),
            'percentage' => (float) ($this->attempt->percentage ?? 0),
            'passed' => (bool) ($this->attempt->passed ?? false),
            'server_now' => now()->toIso8601String(),
        ];
    }
}
