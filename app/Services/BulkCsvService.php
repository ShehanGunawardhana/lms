<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\ClassKind;
use App\Enums\EnrollmentStatus;
use App\Enums\RoleName;
use App\Enums\StudentKind;
use App\Enums\StudentStatus;
use App\Models\AcademicYear;
use App\Models\Batch;
use App\Models\Enrollment;
use App\Models\Guardian;
use App\Models\ParentProfile;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use App\Support\Scopes\InstitutionScope;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class BulkCsvService
{
    public const ENTITIES = ['students', 'parents', 'classes', 'enrollments'];

    public const MAX_ROWS = 2000;

    public function __construct(
        private StudentIdGeneratorService $studentIdGenerator,
        private EnrollmentService $enrollmentService,
    ) {}

    /**
     * Metadata schema, expected CSV headings, and sample row for each supported entity.
     *
     * @return array{
     *     label: string,
     *     headings: list<string>,
     *     required: list<string>,
     *     sample: list<string>
     * }
     */
    public function getSchema(string $entity): array
    {
        return match ($entity) {
            'students' => [
                'label' => (string) __('Students'),
                'headings' => ['student_code', 'first_name', 'last_name', 'dob', 'kind', 'status', 'gender', 'email', 'guardian_email'],
                'required' => ['first_name', 'last_name', 'dob'],
                'sample' => ['', 'Amaya', 'Perera', '2008-05-14', 'institute', 'registered', 'female', 'amaya.perera@example.edu', 'parent@example.edu'],
            ],
            'parents' => [
                'label' => (string) __('Parents & Guardians'),
                'headings' => ['name', 'email', 'phone', 'relationship', 'address', 'student_code'],
                'required' => ['name', 'email'],
                'sample' => ['Nimali Perera', 'nimali.perera@example.edu', '+94771234567', 'mother', '42 Temple Road, Colombo', 'INS-26-00001'],
            ],
            'classes' => [
                'label' => (string) __('Classes & Groups'),
                'headings' => ['title', 'subject', 'kind', 'fee_amount', 'capacity', 'teacher_email', 'academic_year', 'batch', 'room', 'status'],
                'required' => ['title'],
                'sample' => ['Grade 11 Physics A', 'Physics', 'institute_class', '4500.00', '35', 'teacher@example.edu', '2026 Academic Year', 'Batch A', 'Hall 02', 'active'],
            ],
            'enrollments' => [
                'label' => (string) __('Class Enrollments'),
                'headings' => ['student_code', 'class_title', 'status', 'source', 'notes'],
                'required' => ['student_code', 'class_title'],
                'sample' => ['INS-26-00001', 'Grade 11 Physics A', 'active', 'csv_import', 'Batch intake'],
            ],
            default => throw new InvalidArgumentException("Unsupported bulk CSV entity: {$entity}"),
        };
    }

    /**
     * Stream a ready-to-fill sample CSV template for the selected entity.
     */
    public function downloadTemplateCsv(string $entity): StreamedResponse
    {
        $schema = $this->getSchema($entity);

        return $this->streamRowsAsCsv(
            headings: $schema['headings'],
            rows: [$schema['sample']],
            filename: "{$entity}-import-template.csv",
        );
    }

    /**
     * Export filtered institution records to an Excel-safe CSV download (§13, §14).
     */
    public function exportEntityCsv(
        string $entity,
        int $institutionId,
        ?string $search = null,
        ?string $statusFilter = null,
    ): StreamedResponse {
        $cleanSearch = trim((string) $search);
        $cleanStatus = trim((string) $statusFilter);
        $schema = $this->getSchema($entity);
        $rows = [];

        if ($entity === 'students') {
            $students = Student::withoutGlobalScope(InstitutionScope::class)
                ->with(['user', 'guardians.user'])
                ->where('institution_id', $institutionId)
                ->when($cleanStatus !== '' && $cleanStatus !== 'all', fn ($q) => $q->where('status', $cleanStatus))
                ->when($cleanSearch !== '', function ($q) use ($cleanSearch): void {
                    $like = "%{$cleanSearch}%";
                    $q->where(function ($sq) use ($like): void {
                        $sq->where('student_code', 'like', $like)
                            ->orWhere('first_name', 'like', $like)
                            ->orWhere('last_name', 'like', $like);
                    });
                })
                ->orderBy('student_code')
                ->get();

            foreach ($students as $student) {
                $primaryGuardian = $student->guardians->first();
                $guardianEmail = ($primaryGuardian !== null && $primaryGuardian->user !== null)
                    ? $primaryGuardian->user->email
                    : '';

                $kindValue = $student->kind instanceof StudentKind ? $student->kind->value : (string) $student->kind;
                $statusValue = $student->status instanceof StudentStatus ? $student->status->value : (string) $student->status;

                $rows[] = [
                    $student->student_code,
                    $student->first_name,
                    $student->last_name,
                    $student->dob->format('Y-m-d'),
                    $kindValue,
                    $statusValue,
                    (string) ($student->gender ?? ''),
                    $student->user !== null ? $student->user->email : '',
                    $guardianEmail,
                ];
            }
        } elseif ($entity === 'parents') {
            $guardians = Guardian::withoutGlobalScope(InstitutionScope::class)
                ->with([
                    'user',
                    'students' => static fn ($q) => $q->withoutGlobalScope(InstitutionScope::class),
                ])
                ->where('institution_id', $institutionId)
                ->when($cleanSearch !== '', function ($q) use ($cleanSearch): void {
                    $like = "%{$cleanSearch}%";
                    $q->whereHas('user', static function ($uq) use ($like): void {
                        $uq->where('name', 'like', $like)
                            ->orWhere('email', 'like', $like)
                            ->orWhere('phone', 'like', $like);
                    });
                })
                ->orderBy('id')
                ->get();

            foreach ($guardians as $guardian) {
                $user = $guardian->user;
                $firstStudent = $guardian->students->first();

                $rows[] = [
                    $user !== null ? $user->name : '',
                    $user !== null ? $user->email : '',
                    $user !== null ? (string) ($user->phone ?? '') : '',
                    $guardian->relationship,
                    (string) ($guardian->address ?? ''),
                    $firstStudent !== null ? $firstStudent->student_code : '',
                ];
            }
        } elseif ($entity === 'classes') {
            $classes = SchoolClass::withoutGlobalScope(InstitutionScope::class)
                ->with(['teacher', 'academicYear', 'batch'])
                ->where('institution_id', $institutionId)
                ->when($cleanStatus !== '' && $cleanStatus !== 'all', fn ($q) => $q->where('status', $cleanStatus))
                ->when($cleanSearch !== '', function ($q) use ($cleanSearch): void {
                    $like = "%{$cleanSearch}%";
                    $q->where(function ($sq) use ($like): void {
                        $sq->where('title', 'like', $like)
                            ->orWhere('subject', 'like', $like)
                            ->orWhere('room', 'like', $like);
                    });
                })
                ->orderBy('title')
                ->get();

            foreach ($classes as $class) {
                $kindValue = $class->kind instanceof ClassKind ? $class->kind->value : (string) $class->kind;

                $rows[] = [
                    $class->title,
                    (string) ($class->subject ?? ''),
                    $kindValue,
                    number_format((float) $class->fee_amount, 2, '.', ''),
                    (string) $class->capacity,
                    $class->teacher !== null ? $class->teacher->email : '',
                    $class->academicYear !== null ? $class->academicYear->name : '',
                    $class->batch !== null ? $class->batch->name : '',
                    (string) ($class->room ?? ''),
                    $class->status,
                ];
            }
        } elseif ($entity === 'enrollments') {
            $enrollments = Enrollment::withoutGlobalScope(InstitutionScope::class)
                ->with([
                    'student' => static fn ($q) => $q->withoutGlobalScope(InstitutionScope::class),
                    'schoolClass' => static fn ($q) => $q->withoutGlobalScope(InstitutionScope::class),
                ])
                ->where('institution_id', $institutionId)
                ->when($cleanStatus !== '' && $cleanStatus !== 'all', fn ($q) => $q->where('status', $cleanStatus))
                ->when($cleanSearch !== '', function ($q) use ($cleanSearch): void {
                    $like = "%{$cleanSearch}%";
                    $q->where(function ($sq) use ($like): void {
                        $sq->whereHas('student', static function ($stq) use ($like): void {
                            $stq->withoutGlobalScope(InstitutionScope::class)
                                ->where('student_code', 'like', $like)
                                ->orWhere('first_name', 'like', $like)
                                ->orWhere('last_name', 'like', $like);
                        })->orWhereHas('schoolClass', static function ($cq) use ($like): void {
                            $cq->withoutGlobalScope(InstitutionScope::class)
                                ->where('title', 'like', $like);
                        });
                    });
                })
                ->latest('id')
                ->get();

            foreach ($enrollments as $enrollment) {
                $statusValue = $enrollment->status instanceof EnrollmentStatus
                    ? $enrollment->status->value
                    : (string) $enrollment->status;

                $rows[] = [
                    $enrollment->student !== null ? $enrollment->student->student_code : '',
                    $enrollment->schoolClass !== null ? $enrollment->schoolClass->title : '',
                    $statusValue,
                    (string) ($enrollment->source ?? 'admin'),
                    (string) ($enrollment->notes ?? ''),
                ];
            }
        }

        return $this->streamRowsAsCsv(
            headings: $schema['headings'],
            rows: $rows,
            filename: "{$entity}-export-".now()->format('Ymd-His').'.csv',
        );
    }

    /**
     * Parse an uploaded CSV file and run full dry-run row validation for preview (§13).
     *
     * @return array{
     *     entity: string,
     *     headings: list<string>,
     *     missing_columns: list<string>,
     *     rows: list<array{
     *         row_number: int,
     *         values: array<string, string>,
     *         valid: bool,
     *         errors: list<string>
     *     }>,
     *     summary: array{total: int, valid: int, invalid: int}
     * }
     */
    public function buildValidationPreview(string $entity, string $filePath, int $institutionId): array
    {
        $schema = $this->getSchema($entity);
        $parsed = $this->parseCsvFile($filePath);

        if ($parsed['headings'] === []) {
            throw new InvalidArgumentException((string) __('The uploaded CSV file is empty or has no header row.'));
        }

        $missingColumns = array_values(array_diff($schema['required'], $parsed['headings']));
        if ($missingColumns !== []) {
            return [
                'entity' => $entity,
                'headings' => $schema['headings'],
                'missing_columns' => $missingColumns,
                'rows' => [],
                'summary' => ['total' => 0, 'valid' => 0, 'invalid' => 0],
            ];
        }

        if (count($parsed['rows']) > self::MAX_ROWS) {
            throw new InvalidArgumentException((string) __('CSV files are limited to :max rows per import.', ['max' => self::MAX_ROWS]));
        }

        $validatedRows = $this->validateParsedRows($entity, $parsed['rows'], $institutionId);

        $validCount = 0;
        $invalidCount = 0;
        foreach ($validatedRows as $row) {
            if ($row['valid']) {
                $validCount++;
            } else {
                $invalidCount++;
            }
        }

        return [
            'entity' => $entity,
            'headings' => $schema['headings'],
            'missing_columns' => [],
            'rows' => $validatedRows,
            'summary' => [
                'total' => count($validatedRows),
                'valid' => $validCount,
                'invalid' => $invalidCount,
            ],
        ];
    }

    /**
     * Commit validated CSV rows into the institution inside an atomic transaction (§13, §14).
     *
     * @param  list<array{
     *     row_number: int,
     *     values: array<string, string>,
     *     valid: bool,
     *     errors: list<string>
     * }>  $previewRows
     * @return array{
     *     imported: int,
     *     skipped: int,
     *     failed_rows: list<array{row_number: int, values: array<string, string>, errors: list<string>}>
     * }
     */
    public function commitImport(
        string $entity,
        array $previewRows,
        int $institutionId,
        User $actor,
        bool $skipInvalidRows = true,
    ): array {
        $this->getSchema($entity);

        if (! $skipInvalidRows) {
            foreach ($previewRows as $row) {
                if (! $row['valid']) {
                    throw new InvalidArgumentException((string) __('Fix validation errors or enable "Import valid rows only" before committing.'));
                }
            }
        }

        $rawCandidateRows = [];
        $failedRows = [];

        foreach ($previewRows as $row) {
            if (! $row['valid']) {
                $failedRows[] = [
                    'row_number' => $row['row_number'],
                    'values' => $row['values'],
                    'errors' => $row['errors'],
                ];

                continue;
            }
            $rawCandidateRows[] = [
                'row_number' => $row['row_number'],
                'values' => $row['values'],
            ];
        }

        if ($rawCandidateRows === []) {
            return [
                'imported' => 0,
                'skipped' => count($failedRows),
                'failed_rows' => $failedRows,
            ];
        }

        $importedCount = 0;

        DB::transaction(function () use ($entity, $rawCandidateRows, $institutionId, $actor, &$importedCount, &$failedRows): void {
            // Re-validate inside transaction to eliminate TOCTOU race conditions
            $revalidated = $this->validateParsedRows($entity, $rawCandidateRows, $institutionId);

            foreach ($revalidated as $row) {
                if (! $row['valid']) {
                    $failedRows[] = [
                        'row_number' => $row['row_number'],
                        'values' => $row['values'],
                        'errors' => $row['errors'],
                    ];

                    continue;
                }

                $this->persistSingleRow($entity, $row['values'], $institutionId, $actor);
                $importedCount++;
            }

            if ($importedCount > 0) {
                activity()
                    ->causedBy($actor)
                    ->withProperties([
                        'institution_id' => $institutionId,
                        'entity' => $entity,
                        'imported_count' => $importedCount,
                        'skipped_count' => count($failedRows),
                    ])
                    ->event('bulk_csv.imported')
                    ->log("Bulk CSV import completed for {$entity}: {$importedCount} imported");
            }
        });

        usort($failedRows, static fn (array $a, array $b): int => $a['row_number'] <=> $b['row_number']);

        return [
            'imported' => $importedCount,
            'skipped' => count($failedRows),
            'failed_rows' => $failedRows,
        ];
    }

    /**
     * Stream invalid or rejected CSV rows back to the admin with an added `validation_errors` column.
     *
     * @param  list<array{row_number: int, values: array<string, string>, errors: list<string>}>  $failedRows
     */
    public function downloadErrorRowsCsv(string $entity, array $failedRows): StreamedResponse
    {
        $schema = $this->getSchema($entity);
        $headings = array_merge(['row_number'], $schema['headings'], ['validation_errors']);
        $rows = [];

        foreach ($failedRows as $item) {
            $line = [(string) $item['row_number']];
            foreach ($schema['headings'] as $col) {
                $line[] = $item['values'][$col] ?? '';
            }
            $line[] = implode(' | ', $item['errors']);
            $rows[] = $line;
        }

        return $this->streamRowsAsCsv(
            headings: $headings,
            rows: $rows,
            filename: "{$entity}-validation-errors-".now()->format('Ymd-His').'.csv',
        );
    }

    /**
     * Prefix spreadsheet formula triggers so exported CSV cells cannot execute formulas in Excel/Calc.
     */
    public function sanitizeCsvCell(string|int|float|null $value): string
    {
        $str = (string) ($value ?? '');
        if ($str === '') {
            return '';
        }

        $firstChar = $str[0];
        if (in_array($firstChar, ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$str;
        }

        return $str;
    }

    /**
     * @return array{
     *     headings: list<string>,
     *     rows: list<array{row_number: int, values: array<string, string>}>
     * }
     */
    private function parseCsvFile(string $filePath): array
    {
        $handle = fopen($filePath, 'r');
        if ($handle === false) {
            throw new InvalidArgumentException((string) __('Unable to read the uploaded CSV file.'));
        }

        try {
            $rawHeader = fgetcsv($handle);
            if (! is_array($rawHeader) || $rawHeader === [null]) {
                return ['headings' => [], 'rows' => []];
            }

            $headings = [];
            foreach ($rawHeader as $idx => $header) {
                $clean = (string) ($header ?? '');
                if ($idx === 0) {
                    $clean = (string) preg_replace('/^\xEF\xBB\xBF/', '', $clean);
                }
                $clean = strtolower(trim($clean));
                $clean = str_replace([' ', '-'], '_', $clean);
                $headings[] = $clean;
            }

            $rows = [];
            $rowNumber = 1;

            while (($data = fgetcsv($handle)) !== false) {
                $rowNumber++;

                // Skip completely blank lines
                $hasNonEmpty = false;
                foreach ($data as $cell) {
                    if (trim((string) ($cell ?? '')) !== '') {
                        $hasNonEmpty = true;
                        break;
                    }
                }
                if (! $hasNonEmpty) {
                    continue;
                }

                $values = [];
                foreach ($headings as $idx => $colName) {
                    if ($colName === '') {
                        continue;
                    }
                    $values[$colName] = trim((string) ($data[$idx] ?? ''));
                }

                $rows[] = [
                    'row_number' => $rowNumber,
                    'values' => $values,
                ];
            }

            return ['headings' => $headings, 'rows' => $rows];
        } finally {
            fclose($handle);
        }
    }

    /**
     * @param  list<array{row_number: int, values: array<string, string>}>  $parsedRows
     * @return list<array{
     *     row_number: int,
     *     values: array<string, string>,
     *     valid: bool,
     *     errors: list<string>
     * }>
     */
    private function validateParsedRows(string $entity, array $parsedRows, int $institutionId): array
    {
        return match ($entity) {
            'students' => $this->validateStudentRows($parsedRows, $institutionId),
            'parents' => $this->validateParentRows($parsedRows, $institutionId),
            'classes' => $this->validateClassRows($parsedRows, $institutionId),
            'enrollments' => $this->validateEnrollmentRows($parsedRows, $institutionId),
            default => throw new InvalidArgumentException("Unsupported entity: {$entity}"),
        };
    }

    /**
     * @param  list<array{row_number: int, values: array<string, string>}>  $parsedRows
     * @return list<array{row_number: int, values: array<string, string>, valid: bool, errors: list<string>}>
     */
    private function validateStudentRows(array $parsedRows, int $institutionId): array
    {
        $existingCodes = Student::withoutGlobalScope(InstitutionScope::class)
            ->withTrashed()
            ->where('institution_id', $institutionId)
            ->pluck('student_code')
            ->map(static fn (string $c): string => strtolower($c))
            ->flip()
            ->all();

        $existingEmails = User::query()
            ->pluck('email')
            ->map(static fn (string $e): string => strtolower($e))
            ->flip()
            ->all();

        $parentEmails = User::query()
            ->where('institution_id', $institutionId)
            ->role(RoleName::Parent->value)
            ->pluck('email')
            ->map(static fn (string $e): string => strtolower($e))
            ->flip()
            ->all();

        $seenCodes = [];
        $seenEmails = [];
        $results = [];

        foreach ($parsedRows as $row) {
            $v = $row['values'];
            $errors = [];

            $firstName = $v['first_name'] ?? '';
            $lastName = $v['last_name'] ?? '';
            $dobRaw = $v['dob'] ?? '';
            $code = $v['student_code'] ?? '';
            $kind = strtolower($v['kind'] ?? '') ?: StudentKind::Institute->value;
            $status = strtolower($v['status'] ?? '') ?: StudentStatus::Registered->value;
            $email = strtolower($v['email'] ?? '');
            $guardianEmail = strtolower($v['guardian_email'] ?? '');

            if ($firstName === '') {
                $errors[] = (string) __('First name is required.');
            }
            if ($lastName === '') {
                $errors[] = (string) __('Last name is required.');
            }

            if ($dobRaw === '') {
                $errors[] = (string) __('Date of birth (YYYY-MM-DD) is required.');
            } else {
                try {
                    $parsedDob = Carbon::createFromFormat('!Y-m-d', $dobRaw);
                } catch (Throwable) {
                    $parsedDob = null;
                }

                if ($parsedDob === null || $parsedDob->format('Y-m-d') !== $dobRaw) {
                    $errors[] = (string) __('DOB must follow YYYY-MM-DD format.');
                } elseif ($parsedDob->isFuture()) {
                    $errors[] = (string) __('DOB cannot be in the future.');
                }
            }

            if (! in_array($kind, [StudentKind::Institute->value, StudentKind::Nursery->value], true)) {
                $errors[] = (string) __('Kind must be institute or nursery.');
            }

            if (! in_array($status, [
                StudentStatus::Applied->value,
                StudentStatus::LecturerApproved->value,
                StudentStatus::Registered->value,
                StudentStatus::Active->value,
            ], true)) {
                $errors[] = (string) __('Invalid status (allowed: applied, lecturer_approved, registered, active).');
            }

            if ($code !== '') {
                $lowerCode = strtolower($code);
                if (isset($existingCodes[$lowerCode])) {
                    $errors[] = (string) __('Student code already exists in this institution.');
                } elseif (isset($seenCodes[$lowerCode])) {
                    $errors[] = (string) __('Duplicate student code inside CSV file.');
                } else {
                    $seenCodes[$lowerCode] = true;
                }
            }

            if ($email !== '') {
                if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                    $errors[] = (string) __('Invalid student email address.');
                } elseif (isset($existingEmails[$email])) {
                    $errors[] = (string) __('Student email is already registered.');
                } elseif (isset($seenEmails[$email])) {
                    $errors[] = (string) __('Duplicate student email inside CSV file.');
                } else {
                    $seenEmails[$email] = true;
                }
            }

            if ($guardianEmail !== '' && ! isset($parentEmails[$guardianEmail])) {
                $errors[] = (string) __('Guardian email not found among parents in this institution.');
            }

            $v['kind'] = $kind;
            $v['status'] = $status;

            $results[] = [
                'row_number' => $row['row_number'],
                'values' => $v,
                'valid' => $errors === [],
                'errors' => $errors,
            ];
        }

        return $results;
    }

    /**
     * @param  list<array{row_number: int, values: array<string, string>}>  $parsedRows
     * @return list<array{row_number: int, values: array<string, string>, valid: bool, errors: list<string>}>
     */
    private function validateParentRows(array $parsedRows, int $institutionId): array
    {
        $existingEmails = User::query()
            ->pluck('email')
            ->map(static fn (string $e): string => strtolower($e))
            ->flip()
            ->all();

        $studentCodes = Student::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $institutionId)
            ->pluck('student_code')
            ->map(static fn (string $c): string => strtolower($c))
            ->flip()
            ->all();

        $seenEmails = [];
        $results = [];

        foreach ($parsedRows as $row) {
            $v = $row['values'];
            $errors = [];

            $name = $v['name'] ?? '';
            $email = strtolower($v['email'] ?? '');
            $relationship = ($v['relationship'] ?? '') !== '' ? $v['relationship'] : 'guardian';
            $studentCode = strtolower($v['student_code'] ?? '');

            if ($name === '') {
                $errors[] = (string) __('Parent name is required.');
            }

            if ($email === '') {
                $errors[] = (string) __('Parent email is required.');
            } elseif (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                $errors[] = (string) __('Invalid email format.');
            } elseif (isset($existingEmails[$email])) {
                $errors[] = (string) __('Email is already in use by another account.');
            } elseif (isset($seenEmails[$email])) {
                $errors[] = (string) __('Duplicate parent email inside CSV file.');
            } else {
                $seenEmails[$email] = true;
            }

            if ($studentCode !== '' && ! isset($studentCodes[$studentCode])) {
                $errors[] = (string) __('Linked student code not found in this institution.');
            }

            $v['relationship'] = $relationship;

            $results[] = [
                'row_number' => $row['row_number'],
                'values' => $v,
                'valid' => $errors === [],
                'errors' => $errors,
            ];
        }

        return $results;
    }

    /**
     * @param  list<array{row_number: int, values: array<string, string>}>  $parsedRows
     * @return list<array{row_number: int, values: array<string, string>, valid: bool, errors: list<string>}>
     */
    private function validateClassRows(array $parsedRows, int $institutionId): array
    {
        $existingTitles = SchoolClass::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $institutionId)
            ->pluck('title')
            ->map(static fn (string $t): string => strtolower($t))
            ->flip()
            ->all();

        $teacherEmails = User::query()
            ->where('institution_id', $institutionId)
            ->role(RoleName::Teacher->value)
            ->pluck('email')
            ->map(static fn (string $e): string => strtolower($e))
            ->flip()
            ->all();

        $academicYears = AcademicYear::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $institutionId)
            ->get(['name', 'code'])
            ->flatMap(static fn (AcademicYear $y): array => array_filter([strtolower($y->name), $y->code !== null ? strtolower($y->code) : null]))
            ->flip()
            ->all();

        $batches = Batch::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $institutionId)
            ->get(['name', 'code'])
            ->flatMap(static fn (Batch $b): array => array_filter([strtolower($b->name), $b->code !== null ? strtolower($b->code) : null]))
            ->flip()
            ->all();

        $seenTitles = [];
        $results = [];

        foreach ($parsedRows as $row) {
            $v = $row['values'];
            $errors = [];

            $title = $v['title'] ?? '';
            $kind = strtolower($v['kind'] ?? '') ?: ClassKind::InstituteClass->value;
            $feeRaw = ($v['fee_amount'] ?? '') !== '' ? $v['fee_amount'] : '0';
            $capacityRaw = ($v['capacity'] ?? '') !== '' ? $v['capacity'] : '30';
            $teacherEmail = strtolower($v['teacher_email'] ?? '');
            $yearKey = strtolower($v['academic_year'] ?? '');
            $batchKey = strtolower($v['batch'] ?? '');
            $status = strtolower($v['status'] ?? '') ?: 'active';

            if ($title === '') {
                $errors[] = (string) __('Class title is required.');
            } else {
                $lowerTitle = strtolower($title);
                if (isset($existingTitles[$lowerTitle])) {
                    $errors[] = (string) __('Class title already exists in this institution.');
                } elseif (isset($seenTitles[$lowerTitle])) {
                    $errors[] = (string) __('Duplicate class title inside CSV file.');
                } else {
                    $seenTitles[$lowerTitle] = true;
                }
            }

            if (! in_array($kind, [ClassKind::InstituteClass->value, ClassKind::NurseryGroup->value], true)) {
                $errors[] = (string) __('Kind must be institute_class or nursery_group.');
            }

            if (! is_numeric($feeRaw) || (float) $feeRaw < 0) {
                $errors[] = (string) __('Fee amount must be a non-negative number.');
            }

            if (! ctype_digit($capacityRaw)) {
                $errors[] = (string) __('Capacity must be a whole number (>= 0).');
            }

            if ($teacherEmail !== '' && ! isset($teacherEmails[$teacherEmail])) {
                $errors[] = (string) __('Teacher email not found in this institution.');
            }

            if ($yearKey !== '' && ! isset($academicYears[$yearKey])) {
                $errors[] = (string) __('Academic year not found in this institution.');
            }

            if ($batchKey !== '' && ! isset($batches[$batchKey])) {
                $errors[] = (string) __('Batch not found in this institution.');
            }

            if (! in_array($status, ['active', 'inactive', 'archived'], true)) {
                $errors[] = (string) __('Status must be active, inactive, or archived.');
            }

            $v['kind'] = $kind;
            $v['fee_amount'] = number_format((float) (is_numeric($feeRaw) ? $feeRaw : 0), 2, '.', '');
            $v['capacity'] = ctype_digit($capacityRaw) ? $capacityRaw : '30';
            $v['status'] = $status;

            $results[] = [
                'row_number' => $row['row_number'],
                'values' => $v,
                'valid' => $errors === [],
                'errors' => $errors,
            ];
        }

        return $results;
    }

    /**
     * @param  list<array{row_number: int, values: array<string, string>}>  $parsedRows
     * @return list<array{row_number: int, values: array<string, string>, valid: bool, errors: list<string>}>
     */
    private function validateEnrollmentRows(array $parsedRows, int $institutionId): array
    {
        $studentsByCode = Student::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $institutionId)
            ->pluck('id', 'student_code')
            ->all();

        $classesByTitle = SchoolClass::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $institutionId)
            ->pluck('id', 'title')
            ->all();

        $existingPairs = Enrollment::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $institutionId)
            ->whereIn('status', [EnrollmentStatus::Active->value, EnrollmentStatus::Waitlisted->value])
            ->get(['student_id', 'class_id'])
            ->mapWithKeys(static fn (Enrollment $e): array => ["{$e->student_id}:{$e->class_id}" => true])
            ->all();

        // Case-insensitive lookup maps
        $studentLookup = [];
        foreach ($studentsByCode as $code => $id) {
            $studentLookup[strtolower((string) $code)] = (int) $id;
        }
        $classLookup = [];
        foreach ($classesByTitle as $title => $id) {
            $classLookup[strtolower((string) $title)] = (int) $id;
        }

        $seenPairs = [];
        $results = [];

        foreach ($parsedRows as $row) {
            $v = $row['values'];
            $errors = [];

            $studentCode = strtolower($v['student_code'] ?? '');
            $classTitle = strtolower($v['class_title'] ?? '');
            $status = strtolower($v['status'] ?? '') ?: EnrollmentStatus::Active->value;

            $studentId = $studentCode !== '' ? ($studentLookup[$studentCode] ?? null) : null;
            $classId = $classTitle !== '' ? ($classLookup[$classTitle] ?? null) : null;

            if ($studentCode === '') {
                $errors[] = (string) __('Student code is required.');
            } elseif ($studentId === null) {
                $errors[] = (string) __('Student code not found in this institution.');
            }

            if ($classTitle === '') {
                $errors[] = (string) __('Class title is required.');
            } elseif ($classId === null) {
                $errors[] = (string) __('Class title not found in this institution.');
            }

            if (! in_array($status, [EnrollmentStatus::Active->value, EnrollmentStatus::Waitlisted->value], true)) {
                $errors[] = (string) __('Status must be active or waitlisted.');
            }

            if ($studentId !== null && $classId !== null) {
                $pairKey = "{$studentId}:{$classId}";
                if (isset($existingPairs[$pairKey])) {
                    $errors[] = (string) __('Student is already enrolled or waitlisted in this class.');
                } elseif (isset($seenPairs[$pairKey])) {
                    $errors[] = (string) __('Duplicate student/class enrollment inside CSV file.');
                } else {
                    $seenPairs[$pairKey] = true;
                }
            }

            $v['status'] = $status;

            $results[] = [
                'row_number' => $row['row_number'],
                'values' => $v,
                'valid' => $errors === [],
                'errors' => $errors,
            ];
        }

        return $results;
    }

    /**
     * @param  array<string, string>  $values
     */
    private function persistSingleRow(string $entity, array $values, int $institutionId, User $actor): void
    {
        if ($entity === 'students') {
            $studentUserId = null;
            $email = strtolower($values['email'] ?? '');
            if ($email !== '') {
                $user = User::create([
                    'institution_id' => $institutionId,
                    'name' => trim($values['first_name'].' '.$values['last_name']),
                    'email' => $email,
                    'password' => Str::random(24),
                    'status' => 'active',
                    'email_verified_at' => now(),
                ]);
                $user->assignRole(RoleName::Student->value);
                $studentUserId = $user->id;
            }

            $studentCode = ($values['student_code'] ?? '') !== ''
                ? $values['student_code']
                : $this->studentIdGenerator->generate($institutionId);

            $student = Student::create([
                'institution_id' => $institutionId,
                'student_code' => $studentCode,
                'user_id' => $studentUserId,
                'first_name' => $values['first_name'],
                'last_name' => $values['last_name'],
                'dob' => $values['dob'],
                'gender' => ($values['gender'] ?? '') !== '' ? $values['gender'] : null,
                'status' => $values['status'],
                'kind' => $values['kind'],
                'registered_by' => $actor->id,
                'registered_at' => now(),
            ]);

            $guardianEmail = strtolower($values['guardian_email'] ?? '');
            if ($guardianEmail !== '') {
                $parentUser = User::query()
                    ->where('institution_id', $institutionId)
                    ->where('email', $guardianEmail)
                    ->first();

                if ($parentUser !== null) {
                    $guardian = Guardian::withoutGlobalScope(InstitutionScope::class)
                        ->firstOrCreate(
                            [
                                'institution_id' => $institutionId,
                                'user_id' => $parentUser->id,
                            ],
                            [
                                'relationship' => 'guardian',
                            ],
                        );

                    $guardian->students()->syncWithoutDetaching([
                        $student->id => [
                            'institution_id' => $institutionId,
                            'relationship' => $guardian->relationship,
                            'is_primary' => true,
                        ],
                    ]);
                }
            }

            return;
        }

        if ($entity === 'parents') {
            $parentUser = User::create([
                'institution_id' => $institutionId,
                'name' => $values['name'],
                'email' => strtolower($values['email']),
                'phone' => ($values['phone'] ?? '') !== '' ? $values['phone'] : null,
                'password' => Str::random(24),
                'status' => 'active',
                'email_verified_at' => now(),
            ]);
            $parentUser->assignRole(RoleName::Parent->value);

            $relationship = ($values['relationship'] ?? '') !== '' ? $values['relationship'] : 'guardian';

            ParentProfile::create([
                'institution_id' => $institutionId,
                'user_id' => $parentUser->id,
                'relationship' => $relationship,
                'consent_terms' => true,
                'consent_child_safety' => true,
                'consented_at' => now(),
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
            ]);

            $guardian = Guardian::create([
                'institution_id' => $institutionId,
                'user_id' => $parentUser->id,
                'address' => ($values['address'] ?? '') !== '' ? $values['address'] : null,
                'relationship' => $relationship,
            ]);

            $studentCode = $values['student_code'] ?? '';
            if ($studentCode !== '') {
                $student = Student::withoutGlobalScope(InstitutionScope::class)
                    ->where('institution_id', $institutionId)
                    ->whereRaw('LOWER(student_code) = ?', [strtolower($studentCode)])
                    ->first();

                if ($student !== null) {
                    $guardian->students()->syncWithoutDetaching([
                        $student->id => [
                            'institution_id' => $institutionId,
                            'relationship' => $relationship,
                            'is_primary' => true,
                        ],
                    ]);
                }
            }

            return;
        }

        if ($entity === 'classes') {
            $teacherId = null;
            $teacherEmail = strtolower($values['teacher_email'] ?? '');
            if ($teacherEmail !== '') {
                $teacher = User::query()
                    ->where('institution_id', $institutionId)
                    ->where('email', $teacherEmail)
                    ->first();
                $teacherId = $teacher?->id;
            }

            $academicYearId = null;
            $yearKey = strtolower(trim($values['academic_year'] ?? ''));
            if ($yearKey !== '') {
                $year = AcademicYear::withoutGlobalScope(InstitutionScope::class)
                    ->where('institution_id', $institutionId)
                    ->where(static fn ($q) => $q->whereRaw('LOWER(name) = ?', [$yearKey])->orWhereRaw('LOWER(code) = ?', [$yearKey]))
                    ->first();
                $academicYearId = $year?->id;
            }

            $batchId = null;
            $batchKey = strtolower(trim($values['batch'] ?? ''));
            if ($batchKey !== '') {
                $batch = Batch::withoutGlobalScope(InstitutionScope::class)
                    ->where('institution_id', $institutionId)
                    ->where(static fn ($q) => $q->whereRaw('LOWER(name) = ?', [$batchKey])->orWhereRaw('LOWER(code) = ?', [$batchKey]))
                    ->first();
                $batchId = $batch?->id;
            }

            SchoolClass::create([
                'institution_id' => $institutionId,
                'academic_year_id' => $academicYearId,
                'batch_id' => $batchId,
                'teacher_id' => $teacherId,
                'title' => $values['title'],
                'subject' => ($values['subject'] ?? '') !== '' ? $values['subject'] : null,
                'kind' => $values['kind'],
                'fee_amount' => (float) $values['fee_amount'],
                'capacity' => (int) $values['capacity'],
                'room' => ($values['room'] ?? '') !== '' ? $values['room'] : null,
                'status' => $values['status'],
            ]);

            return;
        }

        if ($entity === 'enrollments') {
            $student = Student::withoutGlobalScope(InstitutionScope::class)
                ->where('institution_id', $institutionId)
                ->whereRaw('LOWER(student_code) = ?', [strtolower($values['student_code'])])
                ->first();

            $class = SchoolClass::withoutGlobalScope(InstitutionScope::class)
                ->where('institution_id', $institutionId)
                ->whereRaw('LOWER(title) = ?', [strtolower($values['class_title'])])
                ->first();

            if ($student !== null && $class !== null) {
                $this->enrollmentService->enroll($class, $student, [
                    'override_clash' => true,
                    'source' => ($values['source'] ?? '') !== '' ? $values['source'] : 'csv_import',
                    'notes' => ($values['notes'] ?? '') !== '' ? $values['notes'] : null,
                ]);
            }
        }
    }

    /**
     * @param  list<string>  $headings
     * @param  list<list<string>>  $rows
     */
    private function streamRowsAsCsv(array $headings, array $rows, string $filename): StreamedResponse
    {
        return response()->streamDownload(function () use ($headings, $rows): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, array_map([$this, 'sanitizeCsvCell'], $headings));

            foreach ($rows as $row) {
                fputcsv($handle, array_map([$this, 'sanitizeCsvCell'], $row));
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
