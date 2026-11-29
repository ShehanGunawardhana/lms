<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Student;
use App\Services\StudentIdCardPdfService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class StudentIdCardController extends Controller
{
    public function __construct(
        protected StudentIdCardPdfService $idCardPdfService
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
}
