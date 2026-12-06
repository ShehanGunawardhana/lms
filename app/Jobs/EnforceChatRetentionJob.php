<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\ChatThreadService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class EnforceChatRetentionJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public ?int $institutionId = null,
        public ?int $retentionDaysOverride = null,
    ) {}

    /**
     * @return array{
     *     institutions: int,
     *     messages_soft_deleted: int,
     *     messages_skipped_flagged: int,
     *     threads_soft_deleted: int
     * }
     */
    public function handle(ChatThreadService $chatService): array
    {
        return $chatService->enforceRetention(
            institutionId: $this->institutionId,
            retentionDaysOverride: $this->retentionDaysOverride,
        );
    }
}
