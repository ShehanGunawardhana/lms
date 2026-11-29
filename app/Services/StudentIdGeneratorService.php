<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Institution;
use App\Models\Student;

class StudentIdGeneratorService
{
    /**
     * Generate an institution-unique student ID according to the configurable format (§7.3).
     *
     * Supported placeholders:
     * - {CODE} or {PREFIX}: Institution abbreviation or code (e.g. 'INS', 'APEX')
     * - {YY}: 2-digit year (e.g. '26')
     * - {YYYY}: 4-digit year (e.g. '2026')
     * - {SEQ5}: 5-digit zero-padded sequence (e.g. '00001')
     * - {SEQ4}: 4-digit zero-padded sequence (e.g. '0001')
     * - {SEQ6}: 6-digit zero-padded sequence (e.g. '000001')
     */
    public function generate(int $institutionId, ?string $customFormat = null): string
    {
        $institution = Institution::find($institutionId);
        $code = 'INS';
        if ($institution !== null && ! empty($institution->slug)) {
            $code = strtoupper(str_replace('-', '', substr((string) $institution->slug, 0, 3)));
        }

        $format = $customFormat ?: (string) config('portal.student.id_format', 'INS-{YY}-{SEQ5}');

        $baseCount = Student::withTrashed()
            ->where('institution_id', $institutionId)
            ->count();

        $seq = $baseCount + 1;

        do {
            $candidate = str_replace(
                ['{CODE}', '{PREFIX}', '{YY}', '{YYYY}', '{SEQ5}', '{SEQ4}', '{SEQ6}'],
                [
                    $code,
                    $code,
                    date('y'),
                    date('Y'),
                    str_pad((string) $seq, 5, '0', STR_PAD_LEFT),
                    str_pad((string) $seq, 4, '0', STR_PAD_LEFT),
                    str_pad((string) $seq, 6, '0', STR_PAD_LEFT),
                ],
                $format
            );

            $exists = Student::withTrashed()
                ->where('institution_id', $institutionId)
                ->where('student_code', $candidate)
                ->exists();

            if ($exists) {
                $seq++;
            }
        } while ($exists);

        return $candidate;
    }

    /**
     * Preview the next student ID that would be generated.
     */
    public function preview(int $institutionId, ?string $customFormat = null): string
    {
        return $this->generate($institutionId, $customFormat);
    }

    /**
     * Check if a student code is unique within the given institution.
     */
    public function isUnique(string $code, int $institutionId, ?int $ignoreStudentId = null): bool
    {
        $query = Student::withTrashed()
            ->where('institution_id', $institutionId)
            ->where('student_code', $code);

        if ($ignoreStudentId !== null) {
            $query->where('id', '!=', $ignoreStudentId);
        }

        return ! $query->exists();
    }
}
