<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Student;
use App\Models\User;
use App\Services\QrService;
use App\Services\StudentIdCardPdfService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class StudentIdCardController extends Controller
{
    public function __construct(
        protected StudentIdCardPdfService $idCardPdfService,
        protected QrService $qrService
    ) {}

    /**
     * Download or stream the printable student ID card PDF (§7.3).
     */
    public function download(Request $request, Student $student): Response
    {
        Gate::authorize('printIdCard', $student);

        $format = (string) $request->query('format', 'card');

        if ($request->boolean('stream') || $request->query('mode') === 'stream') {
            return $this->idCardPdfService->streamResponse($student, $format);
        }

        return $this->idCardPdfService->downloadResponse($student, $format);
    }

    /**
     * Inline stream the printable student ID card PDF for browser printing preview (§7.3).
     */
    public function stream(Request $request, Student $student): Response
    {
        Gate::authorize('printIdCard', $student);

        $format = (string) $request->query('format', 'card');

        return $this->idCardPdfService->streamResponse($student, $format);
    }

    /**
     * Reissue a new active card for a student, permanently revoking the old card (§7.3, T-7.6).
     */
    public function reissue(Request $request, Student $student): JsonResponse|RedirectResponse
    {
        Gate::authorize('manageCard', $student);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:255'],
        ]);

        /** @var User|null $user */
        $user = $request->user();

        $result = $this->qrService->reissueToken(
            $student,
            $validated['reason'],
            $user
        );

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => __('New student card has been reissued successfully.'),
                'version' => $result['token']->version,
                'token_id' => $result['token']->id,
            ]);
        }

        return back()->with('success', __('New student card (v:version) has been reissued.', [
            'version' => $result['token']->version,
        ]));
    }

    /**
     * Revoke an active student card due to loss or security reasons (§7.3, T-7.6).
     */
    public function revoke(Request $request, Student $student): JsonResponse|RedirectResponse
    {
        Gate::authorize('manageCard', $student);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:255'],
        ]);

        /** @var User|null $user */
        $user = $request->user();

        $revoked = $this->qrService->revokeActiveToken(
            $student,
            $validated['reason'],
            $user
        );

        if ($request->wantsJson()) {
            return response()->json([
                'success' => $revoked,
                'message' => $revoked
                    ? __('Student card has been revoked successfully.')
                    : __('Student has no active card to revoke.'),
            ]);
        }

        return back()->with('success', __('Student card has been revoked successfully.'));
    }
}
