<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Student;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdfInstance;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;

class StudentIdCardPdfService
{
    public function __construct(
        protected QrService $qrService
    ) {}

    /**
     * Generate the DomPDF instance for a student ID card (§7.3).
     *
     * @param  string  $format  'card' (standard CR80 dual-sided card) or 'sheet' / 'a4' (printable badge sheet)
     */
    public function generate(Student $student, string $format = 'card'): DomPdfInstance
    {
        $data = $this->prepareCardData($student);

        $normalizedFormat = strtolower($format);
        $isSheet = in_array($normalizedFormat, ['sheet', 'a4'], true);
        $viewName = $isSheet ? 'pdf.student-id-card-sheet' : 'pdf.student-id-card';

        $html = view($viewName, $data)->render();

        /** @var DomPdfInstance $pdf */
        $pdf = Pdf::loadHTML($html);

        if ($isSheet) {
            $pdf->setPaper('a4', 'portrait');
        } else {
            // Standard CR80 Card: 85.6mm x 53.98mm = 242.65pt x 153.01pt at 72dpi
            $pdf->setPaper([0, 0, 242.65, 153.01], 'landscape');
        }

        return $pdf;
    }

    /**
     * Render the raw binary PDF string.
     */
    public function renderPdfBinary(Student $student, string $format = 'card'): string
    {
        return $this->generate($student, $format)->output();
    }

    /**
     * Return a download response attachment for the ID card PDF.
     */
    public function downloadResponse(Student $student, string $format = 'card'): Response
    {
        $filename = "ID-Card-{$student->student_code}.pdf";

        return $this->generate($student, $format)->download($filename);
    }

    /**
     * Return an inline streamed response for previewing/printing in the browser.
     */
    public function streamResponse(Student $student, string $format = 'card'): Response
    {
        $filename = "ID-Card-{$student->student_code}.pdf";

        return $this->generate($student, $format)->stream($filename);
    }

    /**
     * Prepare and normalize all presentation data for the ID card template.
     *
     * @return array<string, mixed>
     */
    public function prepareCardData(Student $student): array
    {
        // Eager load necessary relationships
        $student->loadMissing([
            'institution',
            'photo',
            'classes',
            'guardians',
            'emergencyContacts',
            'activeToken',
        ]);

        // 1. Resolve or auto-issue active QR token (§7.3)
        $activeToken = $this->qrService->getActiveToken($student);
        $payload = null;

        if ($activeToken !== null) {
            $payload = $activeToken->token_encrypted;
        }

        if (empty($payload)) {
            $result = $this->qrService->generateToken($student);
            $activeToken = $result['token'];
            $payload = $result['payload'];
        }

        // Render high-contrast 300px PNG QR Code data URI
        $qrDataUri = $this->qrService->renderPngDataUri($payload, 300);

        // 2. Resolve Student Photo Data URI
        $photoDataUri = $this->resolvePhotoDataUri($student);

        // 3. Fallback initials
        $initials = strtoupper(
            substr($student->first_name ?: 'S', 0, 1).
            substr($student->last_name ?: 'T', 0, 1)
        );

        // 4. Institution details
        $institution = $student->institution;
        $institutionName = $institution !== null ? $institution->name : (string) config('app.name', 'Institute');
        $institutionAddress = (string) portal_setting('institution.address', 'Campus Administrative Office, Academic Square');

        // 5. Enrolled Class
        $firstClass = $student->classes->first();
        $enrolledClass = $firstClass !== null ? $firstClass->title : (string) __('General Student');

        // 6. Emergency Contact
        $firstEmergency = $student->emergencyContacts->first();
        $firstGuardian = $student->guardians->first();

        $emergencyName = (string) __('Campus Help Desk');
        $emergencyRelation = (string) __('Guardian');
        $emergencyPhone = (string) portal_setting('institution.phone', 'Campus Security');

        if ($firstEmergency !== null) {
            $emergencyName = $firstEmergency->name;
            $emergencyRelation = $firstEmergency->relationship;
            $emergencyPhone = $firstEmergency->phone_primary;
        } elseif ($firstGuardian !== null) {
            $emergencyName = $firstGuardian->name;
            $emergencyRelation = $firstGuardian->relationship;
            $guardianUser = $firstGuardian->user;
            if ($guardianUser !== null && ! empty($guardianUser->phone)) {
                $emergencyPhone = $guardianUser->phone;
            }
        }

        // 7. Academic Year & Issue Date
        $currentYear = (int) date('Y');
        $academicYear = "{$currentYear}/".($currentYear + 1);
        $issueDate = $activeToken->issued_at->format('d M Y');

        return [
            'student' => $student,
            'institutionName' => $institutionName,
            'institutionAddress' => $institutionAddress,
            'academicYear' => $academicYear,
            'photoDataUri' => $photoDataUri,
            'initials' => $initials,
            'enrolledClass' => $enrolledClass,
            'bloodGroup' => $student->blood_group,
            'qrDataUri' => $qrDataUri,
            'cardVersion' => $activeToken->version,
            'issueDate' => $issueDate,
            'emergencyContactName' => $emergencyName,
            'emergencyContactRelation' => $emergencyRelation,
            'emergencyContactPhone' => $emergencyPhone,
        ];
    }

    /**
     * Resolve the student's photo to a Base64 Data URI for DomPDF embedding.
     */
    protected function resolvePhotoDataUri(Student $student): ?string
    {
        if ($student->photo === null) {
            return null;
        }

        $disk = $student->photo->disk ?? 'private';
        $path = $student->photo->path;

        if (empty($path) || ! Storage::disk($disk)->exists($path)) {
            return null;
        }

        try {
            $contents = Storage::disk($disk)->get($path);
            $mime = $student->photo->mime_verified ?? 'image/jpeg';

            return 'data:'.$mime.';base64,'.base64_encode($contents);
        } catch (\Throwable) {
            return null;
        }
    }
}
