<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\DiscountType;
use App\Enums\EnrollmentStatus;
use App\Enums\FreeCardStatus;
use App\Enums\FreeCardType;
use App\Enums\PaymentStatus;
use App\Models\Discount;
use App\Models\FreeCard;
use App\Models\Institution;
use App\Models\SchoolClass;
use App\Models\Setting;
use App\Models\Student;
use App\Support\Scopes\InstitutionScope;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;

class FeeCalculationService
{
    /**
     * Normalize any month representation ('YYYY-MM', 'YYYY-MM-DD', or Carbon)
     * into the canonical first day of that month at 00:00:00 in the target timezone.
     */
    public function normalizeMonth(CarbonInterface|string $month, ?string $timezone = null): Carbon
    {
        $tz = $timezone !== null && $timezone !== '' ? $timezone : current_timezone();

        if ($month instanceof CarbonInterface) {
            return Carbon::instance($month->toDateTimeImmutable())
                ->setTimezone($tz)
                ->startOfMonth()
                ->startOfDay();
        }

        $trimmed = trim($month);
        if ($trimmed === '') {
            throw new InvalidArgumentException(__('Billing month cannot be empty.'));
        }

        if (preg_match('/^\d{4}-\d{2}$/', $trimmed) === 1) {
            try {
                $parsed = Carbon::createFromFormat('!Y-m', $trimmed, $tz);
            } catch (\Throwable $e) {
                throw new InvalidArgumentException(__('Invalid billing month format ":month". Expected YYYY-MM.', ['month' => $month]), 0, $e);
            }

            if ($parsed === null || $parsed->format('Y-m') !== $trimmed) {
                throw new InvalidArgumentException(__('Invalid billing month value ":month".', ['month' => $month]));
            }

            return $parsed->startOfMonth()->startOfDay();
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $trimmed) === 1) {
            try {
                $parsed = Carbon::createFromFormat('!Y-m-d', $trimmed, $tz);
            } catch (\Throwable $e) {
                throw new InvalidArgumentException(__('Invalid billing date format ":month". Expected YYYY-MM-DD.', ['month' => $month]), 0, $e);
            }

            if ($parsed === null || $parsed->format('Y-m-d') !== $trimmed) {
                throw new InvalidArgumentException(__('Invalid billing date value ":month".', ['month' => $month]));
            }

            return $parsed->startOfMonth()->startOfDay();
        }

        throw new InvalidArgumentException(__('Invalid billing month ":month". Expected YYYY-MM or YYYY-MM-DD.', ['month' => $month]));
    }

    /**
     * Resolve the institution timezone for consistent date and grace boundaries.
     */
    public function resolveInstitutionTimezone(?int $institutionId = null): string
    {
        if ($institutionId !== null) {
            $tz = Cache::remember(
                Institution::timezoneCacheKey($institutionId),
                3600,
                static fn (): string => (string) (Institution::where('id', $institutionId)->value('timezone') ?? '')
            );

            if ($tz !== '') {
                return $tz;
            }
        }

        return current_timezone();
    }

    /**
     * Resolve configurable grace days (`fees.grace_days`) for the given institution.
     */
    public function getGraceDays(?int $institutionId = null): int
    {
        if ($institutionId !== null) {
            $setting = Setting::query()
                ->where('institution_id', $institutionId)
                ->where('key', 'fees.grace_days')
                ->first();

            if ($setting !== null) {
                return max(0, (int) $setting->getTypedValue());
            }

            return max(0, (int) config('portal.fees.grace_days', 7));
        }

        return max(0, (int) portal_setting('fees.grace_days', config('portal.fees.grace_days', 7)));
    }

    /**
     * Calculate the exact end timestamp of the grace window for a billing month.
     * Example: If grace_days = 7 and month is Dec 2026, grace runs from Dec 1 00:00:00 through Dec 7 23:59:59.
     */
    public function getGracePeriodEnd(CarbonInterface|string $month, ?int $institutionId = null): Carbon
    {
        $tz = $this->resolveInstitutionTimezone($institutionId);
        $monthStart = $this->normalizeMonth($month, $tz);
        $graceDays = $this->getGraceDays($institutionId);

        if ($graceDays <= 0) {
            return $monthStart->copy()->subSecond();
        }

        return $monthStart->copy()->addDays($graceDays - 1)->endOfDay();
    }

    /**
     * Determine whether a timestamp (defaults to now in institution TZ) lies within the grace window for a billing month.
     */
    public function isWithinGracePeriod(
        CarbonInterface|string $month,
        ?CarbonInterface $asOf = null,
        ?int $institutionId = null
    ): bool {
        $tz = $this->resolveInstitutionTimezone($institutionId);
        $monthStart = $this->normalizeMonth($month, $tz);
        $graceDays = $this->getGraceDays($institutionId);

        if ($graceDays <= 0) {
            return false;
        }

        $checkAt = $asOf !== null
            ? Carbon::instance($asOf->toDateTimeImmutable())->setTimezone($tz)
            : Carbon::now($tz);

        $graceEnd = $this->getGracePeriodEnd($monthStart, $institutionId);

        return $checkAt->betweenIncluded($monthStart->copy()->startOfDay(), $graceEnd);
    }

    /**
     * Generate selectable billing months for a class, honoring AcademicYear date bounds when linked.
     *
     * @return Collection<int, array{
     *     month_key: string,
     *     month_label: string,
     *     month_date: Carbon,
     *     is_current_month: bool,
     *     grace_ends_on: Carbon,
     *     is_within_grace: bool
     * }>
     */
    public function getBillingMonths(
        SchoolClass $schoolClass,
        int $monthsBack = 2,
        int $monthsAhead = 3,
        ?CarbonInterface $asOf = null
    ): Collection {
        $institutionId = (int) $schoolClass->institution_id;
        $tz = $this->resolveInstitutionTimezone($institutionId);
        $now = $asOf !== null
            ? Carbon::instance($asOf->toDateTimeImmutable())->setTimezone($tz)
            : Carbon::now($tz);

        $currentMonthStart = $now->copy()->startOfMonth()->startOfDay();
        $rangeStart = $currentMonthStart->copy()->subMonths(max(0, $monthsBack));
        $rangeEnd = $currentMonthStart->copy()->addMonths(max(0, $monthsAhead));

        $schoolClass->loadMissing('academicYear');
        $academicYear = $schoolClass->academicYear;
        if ($academicYear !== null) {
            $yearStart = $this->normalizeMonth($academicYear->starts_on->toDateString(), $tz);
            $yearEnd = $this->normalizeMonth($academicYear->ends_on->toDateString(), $tz);

            if ($yearStart->greaterThan($rangeStart)) {
                $rangeStart = $yearStart;
            }
            if ($yearEnd->lessThan($rangeEnd)) {
                $rangeEnd = $yearEnd;
            }
        }

        /** @var Collection<int, array{month_key: string, month_label: string, month_date: Carbon, is_current_month: bool, grace_ends_on: Carbon, is_within_grace: bool}> $months */
        $months = collect();

        if ($rangeStart->greaterThan($rangeEnd)) {
            return $months;
        }

        $cursor = $rangeStart->copy();
        while ($cursor->lessThanOrEqualTo($rangeEnd)) {
            $monthDate = Carbon::parse($cursor->toDateString(), $tz)->startOfMonth()->startOfDay();
            $months->push([
                'month_key' => $monthDate->toDateString(),
                'month_label' => $monthDate->format('F Y'),
                'month_date' => $monthDate,
                'is_current_month' => $monthDate->toDateString() === $currentMonthStart->toDateString(),
                'grace_ends_on' => $this->getGracePeriodEnd($monthDate, $institutionId),
                'is_within_grace' => $this->isWithinGracePeriod($monthDate, $now, $institutionId),
            ]);
            $cursor->addMonth();
        }

        return $months;
    }

    /**
     * Find the highest-priority active FreeCard applying to a student, class, and billing month.
     * Full waiver takes priority over Half concession.
     */
    public function getActiveFreeCardForMonth(
        Student $student,
        SchoolClass $schoolClass,
        CarbonInterface|string $month
    ): ?FreeCard {
        if ((int) $student->institution_id !== (int) $schoolClass->institution_id) {
            return null;
        }

        $tz = $this->resolveInstitutionTimezone((int) $student->institution_id);
        $monthStart = $this->normalizeMonth($month, $tz);
        $firstDay = $monthStart->copy()->startOfMonth()->toDateString();
        $lastDay = $monthStart->copy()->endOfMonth()->toDateString();

        $cards = FreeCard::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $student->institution_id)
            ->where('student_id', $student->id)
            ->whereIn('status', [FreeCardStatus::Active->value, FreeCardStatus::UnderReview->value])
            ->whereDate('starts_on', '<=', $lastDay)
            ->where(function ($q) use ($firstDay): void {
                $q->whereNull('expires_on')
                    ->orWhereDate('expires_on', '>=', $firstDay);
            })
            ->where(function ($q) use ($schoolClass): void {
                $q->whereNull('class_id')
                    ->orWhere('class_id', $schoolClass->id);
            })
            ->orderByDesc('starts_on')
            ->get();

        if ($cards->isEmpty()) {
            return null;
        }

        $full = $cards->first(fn (FreeCard $card): bool => $card->isFull());
        if ($full !== null) {
            return $full;
        }

        return $cards->first(fn (FreeCard $card): bool => $card->isHalf()) ?? $cards->first();
    }

    /**
     * Return active Discount records applicable to a student, class, and billing month.
     * Ordered deterministically: percentage discounts before fixed amounts, class-specific before global.
     *
     * @return Collection<int, Discount>
     */
    public function getActiveDiscountsForMonth(
        Student $student,
        SchoolClass $schoolClass,
        CarbonInterface|string $month
    ): Collection {
        if ((int) $student->institution_id !== (int) $schoolClass->institution_id) {
            return collect();
        }

        $tz = $this->resolveInstitutionTimezone((int) $student->institution_id);
        $monthStart = $this->normalizeMonth($month, $tz);

        return Discount::withoutGlobalScope(InstitutionScope::class)
            ->where('institution_id', $student->institution_id)
            ->where('student_id', $student->id)
            ->activeForMonth($monthStart)
            ->where(function ($q) use ($schoolClass): void {
                $q->whereNull('class_id')
                    ->orWhere('class_id', $schoolClass->id);
            })
            ->orderByRaw('CASE WHEN type = ? THEN 0 ELSE 1 END', [DiscountType::Percent->value])
            ->orderByRaw('CASE WHEN class_id IS NOT NULL THEN 0 ELSE 1 END')
            ->orderBy('id')
            ->get();
    }

    /**
     * Calculate exact monthly payable fee for a student in a class, including free cards,
     * half-fee concessions, percentage/fixed discounts, and grace period status (§7.5).
     *
     * @return array{
     *     institution_id: int,
     *     student_id: int,
     *     class_id: int,
     *     class_title: string,
     *     month: Carbon,
     *     month_key: string,
     *     month_label: string,
     *     base_fee: float,
     *     free_card_id: int|null,
     *     free_card_type: string|null,
     *     free_card_discount: float,
     *     discounts: list<array{id: int, category: string, category_label: string, type: string, value: float, amount_deducted: float, reason: string, scope: string}>,
     *     discounts_amount: float,
     *     discount_total: float,
     *     net_amount: float,
     *     grace_days: int,
     *     grace_ends_on: Carbon,
     *     is_within_grace: bool,
     *     is_free_class: bool,
     *     is_free_card: bool,
     *     has_half_fee: bool,
     *     is_exempt: bool,
     *     effective_status: PaymentStatus
     * }
     */
    public function calculateClassFee(
        Student $student,
        SchoolClass $schoolClass,
        CarbonInterface|string $month,
        ?CarbonInterface $asOf = null
    ): array {
        if ((int) $student->institution_id !== (int) $schoolClass->institution_id) {
            throw new InvalidArgumentException(__('Student and class must belong to the same institution to calculate fees.'));
        }

        $institutionId = (int) $student->institution_id;
        $tz = $this->resolveInstitutionTimezone($institutionId);
        $monthStart = $this->normalizeMonth($month, $tz);
        $graceDays = $this->getGraceDays($institutionId);
        $graceEndsOn = $this->getGracePeriodEnd($monthStart, $institutionId);
        $isWithinGrace = $this->isWithinGracePeriod($monthStart, $asOf, $institutionId);

        $baseFee = round(max(0.0, (float) $schoolClass->fee_amount), 2);
        $isFreeClass = $baseFee <= 0.0;

        if ($isFreeClass) {
            return [
                'institution_id' => $institutionId,
                'student_id' => $student->id,
                'class_id' => $schoolClass->id,
                'class_title' => $schoolClass->title,
                'month' => $monthStart,
                'month_key' => $monthStart->toDateString(),
                'month_label' => $monthStart->format('F Y'),
                'base_fee' => 0.0,
                'free_card_id' => null,
                'free_card_type' => null,
                'free_card_discount' => 0.0,
                'discounts' => [],
                'discounts_amount' => 0.0,
                'discount_total' => 0.0,
                'net_amount' => 0.0,
                'grace_days' => $graceDays,
                'grace_ends_on' => $graceEndsOn,
                'is_within_grace' => $isWithinGrace,
                'is_free_class' => true,
                'is_free_card' => false,
                'has_half_fee' => false,
                'is_exempt' => true,
                'effective_status' => PaymentStatus::FreeCard,
            ];
        }

        $freeCard = $this->getActiveFreeCardForMonth($student, $schoolClass, $monthStart);

        // Full Free Card waives 100% of fees immediately
        if ($freeCard !== null && $freeCard->type === FreeCardType::Full) {
            return [
                'institution_id' => $institutionId,
                'student_id' => $student->id,
                'class_id' => $schoolClass->id,
                'class_title' => $schoolClass->title,
                'month' => $monthStart,
                'month_key' => $monthStart->toDateString(),
                'month_label' => $monthStart->format('F Y'),
                'base_fee' => $baseFee,
                'free_card_id' => $freeCard->id,
                'free_card_type' => $freeCard->type->value,
                'free_card_discount' => $baseFee,
                'discounts' => [],
                'discounts_amount' => 0.0,
                'discount_total' => $baseFee,
                'net_amount' => 0.0,
                'grace_days' => $graceDays,
                'grace_ends_on' => $graceEndsOn,
                'is_within_grace' => $isWithinGrace,
                'is_free_class' => false,
                'is_free_card' => true,
                'has_half_fee' => false,
                'is_exempt' => true,
                'effective_status' => PaymentStatus::FreeCard,
            ];
        }

        $freeCardDiscount = 0.0;
        $hasHalfFee = false;

        if ($freeCard !== null) {
            $freeCardDiscount = round($baseFee * $freeCard->type->discountRate(), 2);
            $hasHalfFee = $freeCard->isHalf();
        }

        $remaining = max(0.0, round($baseFee - $freeCardDiscount, 2));
        $appliedDiscounts = [];
        $discountsAmount = 0.0;

        $activeDiscounts = $this->getActiveDiscountsForMonth($student, $schoolClass, $monthStart);
        foreach ($activeDiscounts as $discount) {
            if ($discount->isHalfFee()) {
                $hasHalfFee = true;
            }

            if ($remaining <= 0.0) {
                break;
            }

            $nominal = $discount->computeReduction($baseFee);
            $deducted = round(min($remaining, $nominal), 2);

            if ($deducted <= 0.0) {
                continue;
            }

            $remaining = max(0.0, round($remaining - $deducted, 2));
            $discountsAmount = round($discountsAmount + $deducted, 2);

            $appliedDiscounts[] = [
                'id' => $discount->id,
                'category' => $discount->category->value,
                'category_label' => $discount->category->label(),
                'type' => $discount->type->value,
                'value' => round((float) $discount->value, 2),
                'amount_deducted' => $deducted,
                'reason' => $discount->reason,
                'scope' => $discount->class_id === null ? (string) __('All Classes') : $schoolClass->title,
            ];
        }

        $discountTotal = round(min($baseFee, $freeCardDiscount + $discountsAmount), 2);
        $netAmount = max(0.0, round($baseFee - $discountTotal, 2));
        $isExempt = $netAmount <= 0.0;

        return [
            'institution_id' => $institutionId,
            'student_id' => $student->id,
            'class_id' => $schoolClass->id,
            'class_title' => $schoolClass->title,
            'month' => $monthStart,
            'month_key' => $monthStart->toDateString(),
            'month_label' => $monthStart->format('F Y'),
            'base_fee' => $baseFee,
            'free_card_id' => $freeCard?->id,
            'free_card_type' => $freeCard?->type->value,
            'free_card_discount' => $freeCardDiscount,
            'discounts' => $appliedDiscounts,
            'discounts_amount' => $discountsAmount,
            'discount_total' => $discountTotal,
            'net_amount' => $netAmount,
            'grace_days' => $graceDays,
            'grace_ends_on' => $graceEndsOn,
            'is_within_grace' => $isWithinGrace,
            'is_free_class' => false,
            'is_free_card' => $freeCard !== null,
            'has_half_fee' => $hasHalfFee,
            'is_exempt' => $isExempt,
            'effective_status' => $isExempt ? PaymentStatus::FreeCard : PaymentStatus::Unpaid,
        ];
    }

    /**
     * Calculate aggregated monthly fees across all actively enrolled classes for a student.
     *
     * @return array{
     *     student_id: int,
     *     month: Carbon,
     *     month_key: string,
     *     month_label: string,
     *     base_total: float,
     *     discount_total: float,
     *     net_total: float,
     *     exempt_count: int,
     *     payable_count: int,
     *     items: list<array<string, mixed>>
     * }
     */
    public function calculateStudentMonthlyFees(
        Student $student,
        CarbonInterface|string $month,
        ?CarbonInterface $asOf = null
    ): array {
        $tz = $this->resolveInstitutionTimezone((int) $student->institution_id);
        $monthStart = $this->normalizeMonth($month, $tz);

        $activeClasses = $student->classes()
            ->wherePivot('status', EnrollmentStatus::Active->value)
            ->orderBy('title')
            ->get();

        $baseTotal = 0.0;
        $discountTotal = 0.0;
        $netTotal = 0.0;
        $exemptCount = 0;
        $payableCount = 0;
        $items = [];

        foreach ($activeClasses as $schoolClass) {
            $breakdown = $this->calculateClassFee($student, $schoolClass, $monthStart, $asOf);
            $items[] = $breakdown;
            $baseTotal = round($baseTotal + $breakdown['base_fee'], 2);
            $discountTotal = round($discountTotal + $breakdown['discount_total'], 2);
            $netTotal = round($netTotal + $breakdown['net_amount'], 2);

            if ($breakdown['is_exempt']) {
                $exemptCount++;
            } else {
                $payableCount++;
            }
        }

        return [
            'student_id' => $student->id,
            'month' => $monthStart,
            'month_key' => $monthStart->toDateString(),
            'month_label' => $monthStart->format('F Y'),
            'base_total' => $baseTotal,
            'discount_total' => $discountTotal,
            'net_total' => $netTotal,
            'exempt_count' => $exemptCount,
            'payable_count' => $payableCount,
            'items' => $items,
        ];
    }
}
