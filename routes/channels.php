<?php

declare(strict_types=1);

use App\Enums\EnrollmentStatus;
use App\Enums\RoleName;
use App\Models\ChatThread;
use App\Models\ClassSession;
use App\Models\Enrollment;
use App\Models\LiveQuizRun;
use App\Models\Student;
use App\Models\User;
use App\Support\Scopes\InstitutionScope;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function (User $user, int $id): bool {
    return (int) $user->id === (int) $id;
});

Broadcast::channel('live-quiz.{runId}', function (User $user, int $runId): bool {
    /** @var LiveQuizRun|null $run */
    $run = LiveQuizRun::withoutGlobalScope(InstitutionScope::class)->find($runId);
    if ($run === null || (int) $user->institution_id !== (int) $run->institution_id) {
        return false;
    }

    if ($user->hasAnyRole([
        RoleName::SuperAdmin->value,
        RoleName::Admin->value,
        RoleName::Teacher->value,
    ])) {
        return true;
    }

    if ($user->hasRole(RoleName::Student->value)) {
        $student = Student::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $run->institution_id)
            ->where('user_id', $user->id)
            ->first();

        if ($student === null) {
            return false;
        }

        if ($run->class_id === null) {
            return true;
        }

        return Enrollment::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $run->institution_id)
            ->where('class_id', $run->class_id)
            ->where('student_id', $student->id)
            ->where('status', EnrollmentStatus::Active->value)
            ->exists();
    }

    return false;
});

Broadcast::channel('class-session.{sessionId}.live-quiz', function (User $user, int $sessionId): bool {
    /** @var ClassSession|null $session */
    $session = ClassSession::withoutGlobalScope(InstitutionScope::class)->find($sessionId);
    if ($session === null || (int) $user->institution_id !== (int) $session->institution_id) {
        return false;
    }

    if ($user->hasAnyRole([
        RoleName::SuperAdmin->value,
        RoleName::Admin->value,
        RoleName::Teacher->value,
    ])) {
        return true;
    }

    if ($user->hasRole(RoleName::Student->value)) {
        $student = Student::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $session->institution_id)
            ->where('user_id', $user->id)
            ->first();

        if ($student === null) {
            return false;
        }

        return Enrollment::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $session->institution_id)
            ->where('class_id', $session->class_id)
            ->where('student_id', $student->id)
            ->where('status', EnrollmentStatus::Active->value)
            ->exists();
    }

    return false;
});

Broadcast::channel('chat-thread.{threadId}', function (User $user, int $threadId): bool {
    /** @var ChatThread|null $thread */
    $thread = ChatThread::withoutGlobalScope(InstitutionScope::class)
        ->with('student')
        ->find($threadId);

    if ($thread === null || (int) $user->institution_id !== (int) $thread->institution_id) {
        return false;
    }

    return $thread->isParticipant($user);
});
