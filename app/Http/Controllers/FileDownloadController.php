<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\FileAsset;
use App\Models\LearningMaterial;
use App\Services\MaterialAccessService;
use App\Services\SecureMediaStreamService;
use App\Support\Scopes\InstitutionScope;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FileDownloadController extends Controller
{
    /**
     * Securely download or byte-range stream a private file asset via signed URL and policy gate.
     */
    public function download(
        Request $request,
        string $uuid,
        SecureMediaStreamService $streamService,
        MaterialAccessService $accessService,
    ): StreamedResponse|Response {
        $fileAsset = FileAsset::query()->where('uuid', $uuid)->firstOrFail();

        Gate::authorize('view', $fileAsset);

        $isInline = ! $request->boolean('download') && (
            $request->boolean('inline')
            || $fileAsset->isImage()
            || $fileAsset->isAudio()
            || $fileAsset->isVideo()
            || $request->headers->has('Range')
        );

        if (! $isInline && $fileAsset->purpose === 'material' && $request->user() !== null) {
            $material = LearningMaterial::withoutGlobalScope(InstitutionScope::class)
                ->with('schoolClass')
                ->where('institution_id', $fileAsset->institution_id)
                ->where('file_id', $fileAsset->id)
                ->first();

            if ($material !== null) {
                $access = $accessService->evaluateForUser($request->user(), $material);
                abort_unless(
                    $access['can_download'],
                    403,
                    __('Direct downloads are disabled for this material. Please use streaming view.')
                );
            }
        }

        return $streamService->streamAsset($fileAsset, $request, asDownload: ! $isInline);
    }
}
