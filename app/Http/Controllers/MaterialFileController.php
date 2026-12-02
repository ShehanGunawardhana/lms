<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\RoleName;
use App\Models\LearningMaterial;
use App\Models\Student;
use App\Models\User;
use App\Services\MaterialAccessService;
use App\Services\SecureMediaStreamService;
use App\Support\Scopes\InstitutionScope;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MaterialFileController extends Controller
{
    /**
     * Download an attached lecture material file behind signed URL + MaterialAccessService + downloadable flag (§10).
     */
    public function download(
        Request $request,
        int $material,
        MaterialAccessService $accessService,
        SecureMediaStreamService $streamService,
    ): StreamedResponse|Response {
        $learningMaterial = $this->resolveMaterialOrFail($material);
        $access = $this->authorizeAccess($request, $learningMaterial, $accessService);

        abort_unless(
            $access['can_download'],
            403,
            __('Direct downloads are disabled for this material. Please use streaming view.')
        );

        abort_unless($learningMaterial->isFile() && $learningMaterial->file !== null, 404);

        return $streamService->streamAsset($learningMaterial->file, $request, asDownload: true);
    }

    /**
     * Stream an attached lecture material file inline with HTTP Byte Range (206 Partial Content) support (§10).
     */
    public function stream(
        Request $request,
        int $material,
        MaterialAccessService $accessService,
        SecureMediaStreamService $streamService,
    ): StreamedResponse|Response {
        $learningMaterial = $this->resolveMaterialOrFail($material);
        $this->authorizeAccess($request, $learningMaterial, $accessService);

        abort_unless($learningMaterial->isFile() && $learningMaterial->file !== null, 404);

        return $streamService->streamAsset($learningMaterial->file, $request, asDownload: false);
    }

    private function resolveMaterialOrFail(int $materialId): LearningMaterial
    {
        $learningMaterial = LearningMaterial::withoutGlobalScope(InstitutionScope::class)
            ->with(['schoolClass', 'file'])
            ->find($materialId);

        abort_if($learningMaterial === null, 404);

        return $learningMaterial;
    }

    /**
     * @return array{allowed: bool, can_download: bool, reason: string}
     */
    private function authorizeAccess(
        Request $request,
        LearningMaterial $learningMaterial,
        MaterialAccessService $accessService,
    ): array {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        if ($user->institution_id !== null && (int) $user->institution_id !== (int) $learningMaterial->institution_id) {
            abort(403, __('Access denied outside your institution.'));
        }

        if ($request->filled('student') && $user->hasRole(RoleName::Parent->value) && ! $user->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value])) {
            $requestedStudentId = (int) $request->query('student');
            $guardian = $user->guardian()->with('students')->first();
            $child = $guardian?->students->firstWhere('id', $requestedStudentId);
            abort_unless($child instanceof Student, 403, __('You do not have access to this student record.'));

            $eval = $accessService->evaluateAccess($child, $learningMaterial);
            abort_unless($eval['allowed'], 403, __('You do not currently have permission to open this lecture material.'));

            return [
                'allowed' => true,
                'can_download' => $eval['can_download'],
                'reason' => $eval['reason'],
            ];
        }

        if ($request->filled('student') && $user->hasRole(RoleName::Student->value)) {
            $requestedStudentId = (int) $request->query('student');
            $ownStudent = $user->student()->first();
            abort_unless($ownStudent !== null && (int) $ownStudent->id === $requestedStudentId, 403);
        }

        $result = $accessService->evaluateForUser($user, $learningMaterial);
        abort_unless($result['allowed'], 403, __('You do not currently have permission to open this lecture material.'));

        return [
            'allowed' => true,
            'can_download' => $result['can_download'],
            'reason' => $result['reason'],
        ];
    }
}
