<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\RoleName;
use App\Models\Student;
use App\Models\User;
use App\Services\DataPrivacyService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class DataPrivacyController extends Controller
{
    public function exportStudent(Request $request, Student $student, DataPrivacyService $privacyService): BinaryFileResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $zipPath = $privacyService->buildStudentExportZip($actor, $student);

        return response()->download(
            $zipPath,
            "student-data-{$student->student_code}.zip",
            ['Content-Type' => 'application/zip']
        )->deleteFileAfterSend(true);
    }

    public function exportSelf(Request $request, DataPrivacyService $privacyService): BinaryFileResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        if ($actor->hasRole(RoleName::Student->value)) {
            $student = $actor->student;
            abort_if($student === null, 404, __('No student record linked to your account.'));
            $zipPath = $privacyService->buildStudentExportZip($actor, $student);

            return response()->download(
                $zipPath,
                "my-student-data-{$student->student_code}.zip",
                ['Content-Type' => 'application/zip']
            )->deleteFileAfterSend(true);
        }

        $zipPath = $privacyService->buildGuardianExportZip($actor, $actor);

        return response()->download(
            $zipPath,
            "my-guardian-data-{$actor->id}.zip",
            ['Content-Type' => 'application/zip']
        )->deleteFileAfterSend(true);
    }
}
