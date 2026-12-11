<?php

namespace App\Services;

use App\Models\AttendancePoint;
use App\Models\LeaveCredit;
use App\Models\LeaveCreditCarryover;
use App\Models\LeaveCreditManualAdjustment;
use App\Models\LeaveRequest;
use App\Models\LeaveRequestDay;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Facades\Activity;

class LeaveCreditService
{
    /**
     * Manager roles that get 1.5 credits per month.
     */
    const MANAGER_ROLES = ['Super Admin', 'Admin', 'Team Lead', 'HR'];

    /**
     * Memoization cache for computed values within a request lifecycle.
     * Keys: 'hire_date:{user_id}', 'regularization_date:{user_id}', 'is_regularized:{user_id}'
     */
    protected array $cache = [];

    /**
     * Employee roles that get 1.25 credits per month.
     */
    const EMPLOYEE_ROLES = ['Agent', 'IT', 'Utility'];

    /**
     * Get monthly credit rate based on user role.
     */
    public function getMonthlyRate(User $user): float
    {
        return in_array($user->role, self::MANAGER_ROLES) ? 1.5 : 1.25;
    }

    /**
     * Check if user is eligible to use leave credits (6 months after hire date).
     *
     * @param  User  $user  The user to check eligibility for
     * @param  Carbon|null  $asOfDate  Optional date to check eligibility as of (defaults to now)
     *                                 This allows checking future eligibility for leave dates
     */
    public function isEligible(User $user, ?Carbon $asOfDate = null): bool
    {
        $eligibilityDate = $this->getEligibilityDate($user);
        if (! $eligibilityDate) {
            return false;
        }

        $checkDate = $asOfDate ?? now();

        return $checkDate->greaterThanOrEqualTo($eligibilityDate);
    }

    /**
     * Get eligibility date (6 months after hire).
     */
    public function getEligibilityDate(User $user): ?Carbon
    {
        // Eligibility date is same as regularization date
        return $this->getRegularizationDate($user);
    }

    /**
     * Get parsed hire date with memoization.
     */
    protected function getHireDate(User $user): ?Carbon
    {
        if (! $user->hired_date) {
            return null;
        }

        $cacheKey = "hire_date:{$user->id}";
        if (! isset($this->cache[$cacheKey])) {
            $this->cache[$cacheKey] = Carbon::parse($user->hired_date);
        }

        return $this->cache[$cacheKey]->copy(); // Return copy to prevent mutation
    }

    /**
     * Clear the memoization cache.
     * Call this when user data changes or between batch operations.
     */
    public function clearCache(): void
    {
        $this->cache = [];
    }

    /**
     * Get current leave credits balance for a user in a specific year.
     *
     * Balance = Monthly credits earned + Carryover received - Credits used
     *
     * Note: For users still in probation who were hired in a previous year,
     * do NOT include carryover credits - their credits are "pending transfer"
     * until they are regularized.
     *
     * Regular carryover credits (max 4, not first regularization) can be used for leave
     * until end of March, after which they expire.
     */
    public function getBalance(User $user, ?int $year = null): float
    {
        $year = $year ?? now()->year;

        // Month 0 is carryover and handled separately. Keep monthly balance isolated.
        $monthlyEarned = (float) LeaveCredit::forUser($user->id)
            ->forYear($year)
            ->where('month', '>', 0)
            ->sum('credits_earned');

        $monthlyUsed = (float) LeaveCredit::forUser($user->id)
            ->forYear($year)
            ->where('month', '>', 0)
            ->sum('credits_used');

        $monthlyBalance = $monthlyEarned - $monthlyUsed;

        // Add only currently usable carryover INTO this year (from previous year)
        $carryoverReceived = $this->getCarryoverCreditsForBalance($user, $year);

        return $monthlyBalance + $carryoverReceived;
    }

    /**
     * Calculate carryover credits to include in balance.
     * Extracted to reduce code duplication between getBalance() and getSummary().
     */
    protected function getCarryoverCreditsForBalance(User $user, int $year): float
    {
        $carryovers = LeaveCreditCarryover::forUser($user->id)
            ->toYear($year)
            ->get();

        if ($carryovers->isEmpty()) {
            return 0;
        }

        $hireDate = $this->getHireDate($user);
        $hireYear = $hireDate?->year;
        $isRegularized = $this->isRegularized($user);

        // Check if we're past March for the carryover year (carryover expires after March)
        $now = now();
        $isPastMarch = ($now->year > $year) || ($now->year === $year && $now->month > 3);

        $monthZeroCredit = LeaveCredit::forUser($user->id)
            ->forYear($year)
            ->where('month', 0)
            ->first();

        $remainingCarryoverBalance = $monthZeroCredit
            ? max(0, (float) $monthZeroCredit->credits_balance)
            : null;

        $carryoverReceived = 0.0;

        foreach ($carryovers as $carryover) {
            // Skip cash-converted carryovers — they are no longer available for leave
            if ($carryover->cash_converted) {
                continue;
            }

            $carryoverAmount = $remainingCarryoverBalance ?? (float) $carryover->carryover_credits;
            if ($carryoverAmount <= 0) {
                continue;
            }

            // If user was hired in the year the carryover is FROM, they need to be regularized first
            if ($hireYear && $carryover->from_year === $hireYear) {
                // First regularization transfer - only include if NOW regularized
                if ($isRegularized) {
                    $carryoverReceived += $carryoverAmount;
                }
            } else {
                // Regular carryover expires after March, but first regularization
                // transfer remains usable because it is not for cash conversion.
                if ($carryover->is_first_regularization) {
                    $carryoverReceived += $carryoverAmount;
                } elseif (! $isPastMarch) {
                    $carryoverReceived += $carryoverAmount;
                }
            }
        }

        return $carryoverReceived;
    }

    /**
     * Get projected leave credits balance for a user at a future date.
     * This calculates the current balance + future accruals up to the target date.
     *
     * Credits accrue at end of each month. So for a leave in Feb 15:
     * - If today is Jan 7, January's credits (accrued Jan 31) should be included
     * - Current balance only has credits up to the last completed month
     *
     * @param  Carbon  $targetDate  The date to project credits to
     * @param  int|null  $year  The credit year to use
     * @return array{current: float, projected: float, months_until: int, future_accrual: float}
     */
    public function getProjectedBalance(User $user, Carbon $targetDate, ?int $year = null): array
    {
        $year = $year ?? now()->year;
        $today = now();
        $currentMonthEnd = $today->copy()->endOfMonth();

        // If target date is within current month, no projection needed — use total balance
        if ($targetDate->lte($currentMonthEnd)) {
            $balance = $this->getBalance($user, $year);

            return [
                'current' => $balance,
                'projected' => $balance,
                'months_until' => 0,
                'future_accrual' => 0,
            ];
        }

        // For future-month leaves, only count credits from months that have accrued
        // by the target date. Credits accrue at month-end, so month M is available
        // only if end-of-month M < targetDate.
        //
        // This prevents over-counting when ensureFutureCreditsExist has pre-created
        // records for later months (e.g., May/Jun records inflating an April balance).
        $allCredits = LeaveCredit::forUser($user->id)
            ->forYear($year)
            ->get()
            ->keyBy('month');

        $monthlyRate = $this->getMonthlyRate($user);
        $accruedBalance = 0;
        $monthsUntil = 0;
        $futureAccrual = 0;

        // Carryover (month 0) — available until March 31 of the credit year
        if (isset($allCredits[0])) {
            $carryoverExpiration = Carbon::create($year, 3, 31)->endOfDay();
            if ($targetDate->lte($carryoverExpiration)) {
                $accruedBalance += $allCredits[0]->credits_balance;
            }
        }

        // Monthly credits (1-12)
        for ($m = 1; $m <= 12; $m++) {
            $monthEnd = Carbon::create($year, $m, 1)->endOfMonth();

            if ($monthEnd->gte($targetDate)) {
                break; // This month and beyond haven't accrued by the target date
            }

            if (isset($allCredits[$m])) {
                // Credit record exists — use its actual balance (may be depleted by prior approvals)
                $accruedBalance += $allCredits[$m]->credits_balance;
            } elseif ($monthEnd->gt($today)) {
                // No record yet, but this month will accrue before the target date
                // and is still in the future — project the accrual
                $monthsUntil++;
                $futureAccrual += $monthlyRate;
            }
            // If monthEnd <= today and no record, the month passed without earning — skip
        }

        $projectedBalance = $accruedBalance + $futureAccrual;

        return [
            'current' => $accruedBalance,
            'projected' => $projectedBalance,
            'months_until' => $monthsUntil,
            'future_accrual' => $futureAccrual,
        ];
    }

    /**
     * Get total days from pending leave requests that require credits.
     * When a year is provided, only counts requests starting in that year.
     */
    public function getPendingCredits(User $user, ?int $year = null, ?int $excludeRequestId = null): float
    {
        $query = LeaveRequest::where('user_id', $user->id)
            ->where('status', 'pending')
            ->whereIn('leave_type', ['VL', 'SL']);

        if ($year !== null) {
            $query->whereYear('start_date', $year);
        }

        if ($excludeRequestId !== null) {
            $query->where('id', '!=', $excludeRequestId);
        }

        return $query->sum('days_requested');
    }

    /**
     * Get detailed leave credits summary for a user.
     */
    public function getSummary(User $user, ?int $year = null): array
    {
        $year = $year ?? now()->year;
        $monthlyRate = $this->getMonthlyRate($user);

        // Get monthly credits earned
        $monthlyEarned = LeaveCredit::getTotalEarned($user->id, $year);

        // Get carryover received INTO this year using the shared helper
        $carryoverReceived = $this->getCarryoverCreditsForBalance($user, $year);

        // Total earned = monthly + carryover (if applicable)
        $totalEarned = $monthlyEarned + $carryoverReceived;

        // Get pending regularization credits for probationary users
        $pendingRegularizationCredits = $this->getPendingRegularizationCredits($user);

        return [
            'year' => $year,
            'is_eligible' => $this->isEligible($user),
            'eligibility_date' => $this->getEligibilityDate($user),
            'monthly_rate' => $monthlyRate,
            'total_earned' => $totalEarned,
            'total_used' => LeaveCredit::getTotalUsed($user->id, $year),
            'balance' => $this->getBalance($user, $year),
            'pending_credits' => $this->getPendingCredits($user, $year),
            'pending_regularization_credits' => $pendingRegularizationCredits,
            'credits_by_month' => LeaveCredit::forUser($user->id)
                ->forYear($year)
                ->orderBy('month')
                ->get(),
        ];
    }

    /**
     * Whether credits for the given year accrue at month-end rather than on the hire day.
     *
     * Month-end accrual starts in January of the calendar year after the one in which
     * the user is regularized.
     */
    public function usesMonthEndAccrual(User $user, int $year): bool
    {
        $regularizationDate = $this->getRegularizationDate($user);

        return $regularizationDate !== null && $year > $regularizationDate->year;
    }

    /**
     * Get the date on which a month's leave credit accrues for a user.
     *
     * Through the end of the calendar year in which the user is regularized, the credit
     * accrues on the hire day of the month (clamped to the month's length, so a hire on
     * the 31st accrues on Feb 28). In later years it accrues on the last day of the month.
     *
     * @return Carbon|null Null when the month earns no credit: no hire date, the hire month, or any earlier month.
     */
    public function getAccrualDate(User $user, int $year, int $month): ?Carbon
    {
        $hireDate = $this->getHireDate($user);
        if (! $hireDate) {
            return null;
        }

        $monthStart = Carbon::create($year, $month, 1);
        if ($monthStart->lte($hireDate->copy()->startOfMonth())) {
            return null;
        }

        if ($this->usesMonthEndAccrual($user, $year)) {
            return $monthStart->endOfMonth()->startOfDay();
        }

        return Carbon::create($year, $month, min($hireDate->day, $monthStart->daysInMonth));
    }

    /**
     * Accrue monthly leave credits for a user.
     *
     * Accrual rules (see getAccrualDate):
     * - Up to December of the year the user is regularized: credits accrue on the hire day
     *   of each month, during probation and after regularization alike.
     * - From January of the following year: credits accrue at end of month.
     * - Hire month does NOT get credit (first accrual is 1 month after hire)
     *
     * Example (hired April 13, 2026, regularized October 13, 2026):
     * - May 13 – Oct 13, 2026: +1.25 each (probation)
     * - Nov 13, Dec 13, 2026: +1.25 each (regularized, still the regularization year)
     * - Jan 31, 2027 onward: +1.25 at end of month
     *
     * Example (hired November 14, 2026, regularized May 14, 2027):
     * - Dec 14, 2026 – May 14, 2027: +1.25 each (probation)
     * - Jun 14 – Dec 14, 2027: +1.25 each (regularized, still the regularization year)
     * - Jan 31, 2028 onward: +1.25 at end of month
     */
    public function accrueMonthly(User $user, ?int $year = null, ?int $month = null): ?LeaveCredit
    {
        $year = $year ?? now()->year;
        $month = $month ?? now()->month;

        $accrualDate = $this->getAccrualDate($user, $year, $month);

        if (! $accrualDate) {
            return null;
        }

        // Check if accrual date has passed (compare dates only, not times)
        if (now()->startOfDay()->lt($accrualDate)) {
            return null;
        }

        // Check if already accrued for this month
        $existing = LeaveCredit::forUser($user->id)
            ->forMonth($year, $month)
            ->first();

        if ($existing) {
            return $existing;
        }

        // Calculate credits to add
        $rate = $this->getMonthlyRate($user);

        // Create new credit record
        $credit = LeaveCredit::create([
            'user_id' => $user->id,
            'credits_earned' => $rate,
            'credits_used' => 0,
            'credits_balance' => $rate,
            'year' => $year,
            'month' => $month,
            'accrued_at' => $accrualDate,
        ]);

        // Log the activity
        $this->logActivity('credit_accrued', $user, $credit, [
            'credits_earned' => $rate,
            'year' => $year,
            'month' => $month,
            'accrual_type' => $this->usesMonthEndAccrual($user, $year) ? 'end_of_month' : 'anniversary',
            'accrued_at' => $accrualDate->format('Y-m-d'),
        ]);

        return $credit;
    }

    /**
     * Backfill missing leave credits for the current year only.
     * Only creates credits from January of current year to avoid database bloat
     * and confusion about expired credits from previous years.
     *
     * Note: Hire month does NOT get credit - first accrual is 1 month after hire.
     * Example: hired July 11 → first credit is August, not July.
     *
     * Useful when adding existing employees or fixing missing accruals.
     */
    public function backfillCredits(User $user): int
    {
        $hireDate = $this->getHireDate($user);
        if (! $hireDate) {
            return 0;
        }

        $today = now()->startOfDay();
        $currentYear = now()->year;
        $accrued = 0;

        // Start from January of current year or the month AFTER hire month (whichever is later)
        $currentDate = Carbon::create($currentYear, 1, 1)->startOfMonth();

        if ($hireDate->year === $currentYear) {
            $currentDate = $hireDate->copy()->addMonth()->startOfMonth();
        }

        if ($currentDate->gt($today)) {
            return 0;
        }

        // Loop through each month and try to accrue
        while ($currentDate->copy()->endOfMonth()->startOfDay()->lte($today) && $currentDate->year === $currentYear) {
            $credit = $this->accrueMonthly($user, $currentDate->year, $currentDate->month);
            if ($credit && $credit->wasRecentlyCreated) {
                $accrued++;
            }
            $currentDate->addMonth()->startOfMonth();
        }

        return $accrued;
    }

    /**
     * Backfill ALL missing leave credits for a user from hire date to now.
     * Unlike backfillCredits which only does current year, this does all years.
     * Optimized to fetch existing credits in bulk instead of per-month queries.
     *
     * @return int Number of credit records created
     */
    public function backfillAllCredits(User $user): int
    {
        $hireDate = $this->getHireDate($user);
        if (! $hireDate) {
            return 0;
        }

        $today = now()->startOfDay();
        $startDate = $hireDate->copy()->addMonth()->startOfMonth();

        if ($startDate->gt($today)) {
            return 0;
        }

        // Fetch ALL existing credits for this user in one query
        $existingCredits = LeaveCredit::forUser($user->id)
            ->select('year', 'month')
            ->get()
            ->map(fn ($c) => "{$c->year}-{$c->month}")
            ->flip()
            ->toArray();

        $accrued = 0;
        $currentDate = $startDate->copy();

        // Iterate through current month — accrueMonthly() handles whether the
        // accrual date (hire day through the regularization year, end-of-month after) has passed.
        while ($currentDate->startOfMonth()->lte($today)) {
            $key = "{$currentDate->year}-{$currentDate->month}";

            // Skip if already exists (checked from pre-fetched data)
            if (! isset($existingCredits[$key])) {
                $credit = $this->accrueMonthly($user, $currentDate->year, $currentDate->month);
                if ($credit) {
                    $accrued++;
                }
            }

            $currentDate->addMonth();
        }

        return $accrued;
    }

    /**
     * Pre-create future credit records for months between now and a target date.
     * Used when approving VL requests for future months — ensures deductCredits
     * can deduct from records that will eventually accrue normally.
     *
     * The monthly accrual job (accrueMonthly) already checks for existing records
     * using firstOrCreate-style logic, so pre-created records won't cause duplicates.
     *
     * @param  Carbon  $targetDate  The date up to which credits should exist
     * @return int Number of credit records pre-created
     */
    public function ensureFutureCreditsExist(User $user, Carbon $targetDate): int
    {
        if (! $user->hired_date) {
            return 0;
        }

        $year = $targetDate->year;
        $rate = $this->getMonthlyRate($user);

        if ($rate <= 0) {
            return 0;
        }

        $today = now();
        $created = 0;

        // Start from current month, iterate until the month of the target date
        $checkDate = $today->copy()->startOfMonth();
        $targetMonth = $targetDate->copy()->startOfMonth();

        while ($checkDate->lte($targetMonth)) {
            $checkYear = $checkDate->year;
            $checkMonth = $checkDate->month;

            // Only create for the target credit year
            if ($checkYear !== $year) {
                $checkDate->addMonth();

                continue;
            }

            // Skip the hire month (no credits earned in the month of hire)
            $hireDate = $this->getHireDate($user);
            if ($hireDate && $checkYear == $hireDate->year && $checkMonth == $hireDate->month) {
                $checkDate->addMonth();

                continue;
            }

            // Check if record already exists
            $existing = LeaveCredit::forUser($user->id)
                ->forMonth($checkYear, $checkMonth)
                ->first();

            if (! $existing) {
                // Pre-create the credit record for this future month
                $accrualDate = $this->getAccrualDate($user, $checkYear, $checkMonth)
                    ?? Carbon::create($checkYear, $checkMonth, 1)->endOfMonth();

                LeaveCredit::create([
                    'user_id' => $user->id,
                    'credits_earned' => $rate,
                    'credits_used' => 0,
                    'credits_balance' => $rate,
                    'year' => $checkYear,
                    'month' => $checkMonth,
                    'accrued_at' => $accrualDate,
                ]);

                $created++;
            }

            $checkDate->addMonth();
        }

        if ($created > 0) {
            \Log::info('Pre-created future credit records for VL approval', [
                'user_id' => $user->id,
                'target_date' => $targetDate->format('Y-m-d'),
                'records_created' => $created,
            ]);
        }

        return $created;
    }

    /**
     * Process monthly accruals for all eligible users.
     * This backfills all missing credits from hire date to now for each user.
     * Optimized with chunking for memory efficiency and cache clearing.
     *
     * @return array{processed: int, skipped: int, total_credits: float}
     */
    public function accrueCreditsForAllUsers(): array
    {
        $processed = 0;
        $skipped = 0;
        $totalCredits = 0;

        // Use chunking to avoid memory issues with large user counts
        User::whereNotNull('hired_date')
            ->where('is_approved', true)
            ->where('is_active', true)
            ->chunk(100, function ($users) use (&$processed, &$skipped, &$totalCredits) {
                foreach ($users as $user) {
                    // Clear memoization cache between users to prevent stale data
                    $this->clearCache();

                    $creditsAdded = $this->backfillAllCredits($user);

                    if ($creditsAdded > 0) {
                        $processed++;
                        $totalCredits += $creditsAdded * $this->getMonthlyRate($user);
                    } else {
                        $skipped++;
                    }
                }
            });

        // Final cache clear
        $this->clearCache();

        return [
            'processed' => $processed,
            'skipped' => $skipped,
            'total_credits' => $totalCredits,
        ];
    }

    /**
     * Deduct leave credits when a leave request is approved.
     */
    public function deductCredits(LeaveRequest $leaveRequest, ?int $year = null): bool
    {
        if (! $leaveRequest->requiresCredits()) {
            return true; // Non-credited leave types don't need deduction
        }

        $year = $year ?? $leaveRequest->start_date->year;
        $daysToDeduct = $leaveRequest->days_requested;
        $userId = $leaveRequest->user_id;

        $leaveStartDate = $leaveRequest->start_date;
        $canUseCarryover = $this->canUseCarryoverForLeaveDate($userId, $year, $leaveStartDate);

        // Ensure carryover credit record exists for this year (month 0)
        // Only create if carryover is still valid
        if ($canUseCarryover) {
            $this->ensureCarryoverCreditRecord($userId, $year);
        }

        // Get all credit records for this year ordered by month (0 = carryover first)
        // This ensures carryover is deducted first before monthly accruals (FIFO)
        $creditsQuery = LeaveCredit::forUser($userId)
            ->forYear($year);

        if (! $canUseCarryover) {
            $creditsQuery->where('month', '>', 0);
        }

        $credits = $creditsQuery->orderBy('month')->get();

        // Calculate total available credits
        $totalAvailableCredits = $credits->sum('credits_balance');

        if ($totalAvailableCredits <= 0) {
            // No credits available at all
            \Log::warning('No leave credits available for deduction', [
                'user_id' => $userId,
                'leave_request_id' => $leaveRequest->id,
                'year' => $year,
                'days_requested' => $daysToDeduct,
                'carryover_expired' => ! $canUseCarryover,
            ]);

            $leaveRequest->update([
                'credits_deducted' => 0,
                'credits_year' => $year,
            ]);

            return false;
        }

        $remainingToDeduct = $daysToDeduct;
        $actuallyDeducted = 0;

        // Note: No DB::beginTransaction() here - the caller (controller) handles the transaction
        // This allows proper nesting when called from within an existing transaction
        try {
            // Deduct from carryover first (month 0), then monthly accruals (1, 2, 3...)
            /** @var LeaveCredit $credit */
            foreach ($credits as $credit) {
                if ($remainingToDeduct <= 0) {
                    break;
                }

                $availableInThisMonth = $credit->credits_balance;
                $deductFromThisMonth = min($remainingToDeduct, $availableInThisMonth);

                if ($deductFromThisMonth > 0) {
                    $credit->credits_used += $deductFromThisMonth;
                    $credit->credits_balance -= $deductFromThisMonth;
                    $credit->save();

                    $remainingToDeduct -= $deductFromThisMonth;
                    $actuallyDeducted += $deductFromThisMonth;
                }
            }

            // Update leave request with actual deduction info
            $leaveRequest->update([
                'credits_deducted' => $actuallyDeducted,
                'credits_year' => $year,
            ]);

            // Log the activity
            $this->logActivity('credits_deducted', $leaveRequest->user, $leaveRequest, [
                'credits_deducted' => $actuallyDeducted,
                'leave_request_id' => $leaveRequest->id,
                'year' => $year,
                'leave_type' => $leaveRequest->leave_type,
            ]);

            return true;
        } catch (\Exception $e) {
            \Log::error('Failed to deduct leave credits', [
                'user_id' => $leaveRequest->user_id,
                'leave_request_id' => $leaveRequest->id,
                'error' => $e->getMessage(),
            ]);
            throw $e; // Re-throw to let the caller handle the transaction rollback
        }
    }

    /**
     * Ensure a LeaveCredit record exists for carryover credits (month 0) for the given year.
     * This creates a LeaveCredit record with the carryover amount if one doesn't exist.
     */
    protected function ensureCarryoverCreditRecord(int $userId, int $year): void
    {
        // Check if carryover credit record already exists for this year
        $existingCarryoverCredit = LeaveCredit::forUser($userId)
            ->forYear($year)
            ->where('month', 0)
            ->first();

        if ($existingCarryoverCredit) {
            return; // Already exists
        }

        // Get the carryover amount from LeaveCreditCarryover table
        $carryover = LeaveCreditCarryover::forUser($userId)
            ->toYear($year)
            ->first();

        if (! $carryover || $carryover->carryover_credits <= 0) {
            return; // No carryover to create
        }

        // Don't create carryover credit record if it has been cash-converted
        if ($carryover->cash_converted) {
            return;
        }

        // Create LeaveCredit record for month 0 (carryover)
        LeaveCredit::create([
            'user_id' => $userId,
            'year' => $year,
            'month' => 0, // 0 represents carryover
            'credits_earned' => $carryover->carryover_credits,
            'credits_used' => 0,
            'credits_balance' => $carryover->carryover_credits,
            'accrued_at' => "{$year}-01-01", // Carryover is available from start of year
        ]);

        \Log::info('Created carryover credit record', [
            'user_id' => $userId,
            'year' => $year,
            'carryover_credits' => $carryover->carryover_credits,
        ]);
    }

    /**
     * Restore leave credits when a leave request is cancelled.
     * Uses LIFO (Last-In-First-Out) order - restores to most recent months first,
     * which is the reverse of the deduction order (FIFO).
     */
    public function restoreCredits(LeaveRequest $leaveRequest): bool
    {
        if (! $leaveRequest->credits_deducted || ! $leaveRequest->credits_year) {
            return true; // Nothing to restore
        }

        $year = $leaveRequest->credits_year;
        $daysToRestore = $leaveRequest->credits_deducted;

        // Get all credit records for this year ordered by month (descending - LIFO)
        // This reverses the deduction order, restoring to most recent months first
        $credits = LeaveCredit::forUser($leaveRequest->user_id)
            ->forYear($year)
            ->orderBy('month', 'desc')
            ->get();

        $remainingToRestore = $daysToRestore;

        // Note: No DB::beginTransaction() here - the caller (controller) handles the transaction
        try {
            /** @var LeaveCredit $credit */
            foreach ($credits as $credit) {
                if ($remainingToRestore <= 0) {
                    break;
                }

                $usedInThisMonth = $credit->credits_used;
                $restoreToThisMonth = min($remainingToRestore, $usedInThisMonth);

                if ($restoreToThisMonth > 0) {
                    $credit->credits_used -= $restoreToThisMonth;
                    $credit->credits_balance += $restoreToThisMonth;
                    $credit->save();

                    $remainingToRestore -= $restoreToThisMonth;
                }
            }

            // Log the activity
            $this->logActivity('credits_restored', $leaveRequest->user, $leaveRequest, [
                'credits_restored' => $daysToRestore,
                'leave_request_id' => $leaveRequest->id,
                'year' => $year,
                'leave_type' => $leaveRequest->type,
            ]);

            return true;
        } catch (\Exception $e) {
            \Log::error('Failed to restore leave credits', [
                'user_id' => $leaveRequest->user_id,
                'leave_request_id' => $leaveRequest->id,
                'error' => $e->getMessage(),
            ]);
            throw $e; // Re-throw to let the caller handle the transaction rollback
        }
    }

    /**
     * Restore partial leave credits when leave is shortened (e.g., employee reported on last day).
     * Uses LIFO (Last-In-First-Out) order - restores to most recent months first,
     * which is the reverse of the deduction order (FIFO).
     *
     * @param  LeaveRequest  $leaveRequest  The leave request being adjusted
     * @param  float  $daysToRestore  Number of days to restore
     * @param  string  $reason  Reason for the restoration
     */
    public function restorePartialCredits(LeaveRequest $leaveRequest, float $daysToRestore, string $reason = ''): bool
    {
        if (! $leaveRequest->credits_deducted || ! $leaveRequest->credits_year || $daysToRestore <= 0) {
            return true; // Nothing to restore
        }

        // Don't restore more than was deducted
        $daysToRestore = min($daysToRestore, $leaveRequest->credits_deducted);

        $year = $leaveRequest->credits_year;

        // Get all credit records for this year ordered by month (descending - LIFO)
        // This reverses the deduction order, restoring to most recent months first
        $credits = LeaveCredit::forUser($leaveRequest->user_id)
            ->forYear($year)
            ->orderBy('month', 'desc')
            ->get();

        $remainingToRestore = $daysToRestore;

        // Note: No DB::beginTransaction() here - the caller (controller) handles the transaction
        try {
            /** @var LeaveCredit $credit */
            foreach ($credits as $credit) {
                if ($remainingToRestore <= 0) {
                    break;
                }

                $usedInThisMonth = $credit->credits_used;
                $restoreToThisMonth = min($remainingToRestore, $usedInThisMonth);

                if ($restoreToThisMonth > 0) {
                    $credit->credits_used -= $restoreToThisMonth;
                    $credit->credits_balance += $restoreToThisMonth;
                    $credit->save();

                    $remainingToRestore -= $restoreToThisMonth;

                    \Log::info('Partial credits restored', [
                        'leave_request_id' => $leaveRequest->id,
                        'user_id' => $leaveRequest->user_id,
                        'month' => $credit->month,
                        'year' => $credit->year,
                        'restored' => $restoreToThisMonth,
                        'reason' => $reason,
                    ]);
                }
            }

            return true;
        } catch (\Exception $e) {
            \Log::error('Failed to restore partial credits', [
                'error' => $e->getMessage(),
                'leave_request_id' => $leaveRequest->id,
            ]);
            throw $e; // Re-throw to let the caller handle the transaction rollback
        }
    }

    /**
     * Get total attendance points for a user.
     * Only counts active points (not excused, not expired).
     */
    public function getAttendancePoints(User $user): float
    {
        return AttendancePoint::where('user_id', $user->id)
            ->where('is_expired', false)
            ->where('is_excused', false)
            ->sum('points');
    }

    /**
     * AttendancePoint point_types that count as an "absence" for the 30-day rule.
     */
    const ABSENCE_POINT_TYPES = ['whole_day_absence'];

    /**
     * Check if user had any absence-type attendance point in the last 30 days.
     * Only active (not expired) points are considered; excused points are included.
     */
    public function hasRecentAbsence(User $user, ?Carbon $fromDate = null): bool
    {
        $fromDate = $fromDate ?? now();
        $thirtyDaysAgo = $fromDate->copy()->subDays(30);

        return AttendancePoint::where('user_id', $user->id)
            ->where('is_expired', false)
            ->whereIn('point_type', self::ABSENCE_POINT_TYPES)
            ->where('shift_date', '>=', $thirtyDaysAgo)
            ->where('shift_date', '<=', $fromDate)
            ->exists();
    }

    /**
     * Get date when user can apply for leave (30 days after last absence-type point).
     */
    public function getNextEligibleLeaveDate(User $user): ?Carbon
    {
        $lastAbsenceDate = $this->getLastAbsenceDate($user);

        if (! $lastAbsenceDate) {
            return now(); // No absences, can apply anytime
        }

        return $lastAbsenceDate->copy()->addDays(30);
    }

    /**
     * Get the most recent absence-type attendance point date for a user.
     * Only active (not expired) points are considered; excused points are included.
     */
    public function getLastAbsenceDate(User $user): ?Carbon
    {
        $lastPoint = AttendancePoint::where('user_id', $user->id)
            ->where('is_expired', false)
            ->whereIn('point_type', self::ABSENCE_POINT_TYPES)
            ->orderBy('shift_date', 'desc')
            ->first();

        if (! $lastPoint) {
            return null;
        }

        return Carbon::parse($lastPoint->shift_date);
    }

    /**
     * Check if a leave starting on the given date has a whole-day absence in the
     * window before it. Absences on or after the start date are not considered.
     *
     * @param  Carbon  $checkDate  The leave start date
     * @return array{within_window: bool, last_absence_date: string|null, window_end_date: string|null, absence_dates: list<string>}
     */
    public function checkAbsenceWindowForDate(User $user, Carbon $checkDate): array
    {
        $windowDays = LeaveRequest::ABSENCE_FLAG_WINDOW_DAYS;

        $absenceDates = AttendancePoint::where('user_id', $user->id)
            ->where('is_expired', false)
            ->whereIn('point_type', self::ABSENCE_POINT_TYPES)
            ->where('shift_date', '>=', $checkDate->copy()->subDays($windowDays)->toDateString())
            ->where('shift_date', '<', $checkDate->toDateString())
            ->orderBy('shift_date')
            ->pluck('shift_date')
            ->map(fn ($date) => Carbon::parse($date)->toDateString())
            ->unique()
            ->values()
            ->all();

        if (empty($absenceDates)) {
            return [
                'within_window' => false,
                'last_absence_date' => null,
                'window_end_date' => null,
                'absence_dates' => [],
            ];
        }

        $lastAbsenceDate = Carbon::parse(end($absenceDates));

        return [
            'within_window' => true,
            'last_absence_date' => $lastAbsenceDate->toDateString(),
            'window_end_date' => $lastAbsenceDate->copy()->addDays($windowDays)->toDateString(),
            'absence_dates' => $absenceDates,
        ];
    }

    /**
     * Whole-day absence dates inside the window before each request's start date.
     * Only requests eligible for the absence flag are returned, and only when flagged.
     *
     * @param  iterable<LeaveRequest>  $leaveRequests
     * @return array<int, list<string>> Absence dates (Y-m-d) keyed by leave request id
     */
    public function getAbsenceDatesBeforeLeave(iterable $leaveRequests): array
    {
        $eligible = collect($leaveRequests)
            ->filter(fn (LeaveRequest $leaveRequest) => $leaveRequest->isAbsenceFlagEligible());

        if ($eligible->isEmpty()) {
            return [];
        }

        $windowDays = LeaveRequest::ABSENCE_FLAG_WINDOW_DAYS;
        $startDates = $eligible->map(fn (LeaveRequest $leaveRequest) => $leaveRequest->start_date->toDateString());

        $absencesByUser = AttendancePoint::whereIn('user_id', $eligible->pluck('user_id')->unique()->values())
            ->where('is_expired', false)
            ->whereIn('point_type', self::ABSENCE_POINT_TYPES)
            ->where('shift_date', '>=', Carbon::parse($startDates->min())->subDays($windowDays)->toDateString())
            ->where('shift_date', '<', $startDates->max())
            ->orderBy('shift_date')
            ->get(['user_id', 'shift_date'])
            ->groupBy('user_id')
            ->map(fn ($points) => $points
                ->map(fn (AttendancePoint $point) => $point->shift_date->toDateString())
                ->unique()
                ->values());

        $absenceDates = [];

        foreach ($eligible as $leaveRequest) {
            $startDate = $leaveRequest->start_date->toDateString();
            $windowStart = $leaveRequest->start_date->copy()->subDays($windowDays)->toDateString();

            $dates = ($absencesByUser[$leaveRequest->user_id] ?? collect())
                ->filter(fn (string $date) => $date >= $windowStart && $date < $startDate)
                ->values()
                ->all();

            if (! empty($dates)) {
                $absenceDates[$leaveRequest->id] = $dates;
            }
        }

        return $absenceDates;
    }

    /**
     * Get a user's non-expired whole-day absence dates, oldest first.
     *
     * @return list<string>
     */
    public function getWholeDayAbsenceDates(User $user): array
    {
        return AttendancePoint::where('user_id', $user->id)
            ->where('is_expired', false)
            ->whereIn('point_type', self::ABSENCE_POINT_TYPES)
            ->orderBy('shift_date')
            ->pluck('shift_date')
            ->map(fn ($date) => Carbon::parse($date)->toDateString())
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Calculate number of leave days between two dates.
     * Weekends are excluded unless the employee's campaign allows weekend leave.
     */
    public function calculateDays(Carbon $startDate, Carbon $endDate, bool $includeWeekends = false): float
    {
        $workingDays = 0;
        $currentDate = $startDate->copy();

        // Loop through each day in the range
        while ($currentDate->lte($endDate)) {
            // Weekdays always count; weekends count only when the campaign allows it
            if ($includeWeekends || ($currentDate->dayOfWeek >= Carbon::MONDAY && $currentDate->dayOfWeek <= Carbon::FRIDAY)) {
                $workingDays++;
            }
            $currentDate->addDay();
        }

        return $workingDays;
    }

    /**
     * Validate if a leave request can be submitted based on all business rules.
     * Note: Sick Leave (SL) can be submitted without credits - credits are only deducted
     * if employee is eligible, has sufficient balance, AND submits a medical certificate.
     *
     * @param  array  $data  Request data including 'short_notice_override' flag
     */
    public function validateLeaveRequest(User $user, array $data): array
    {
        $errors = [];
        $leaveType = $data['leave_type'];
        $startDate = Carbon::parse($data['start_date']);
        $endDate = Carbon::parse($data['end_date']);
        $year = $data['credits_year'] ?? now()->year;

        // SPL validation: check solo parent status and credit balance
        if ($leaveType === 'SPL') {
            $splCreditService = app(SplCreditService::class);
            $splErrors = $splCreditService->validateSplRequest($user);
            $errors = array_merge($errors, $splErrors);

            return [
                'valid' => empty($errors),
                'errors' => $errors,
                'insufficient_vl_credits' => false,
            ];
        }

        // Check if short notice override is enabled (Admin/Super Admin bypassing 2-week rule)
        $shortNoticeOverride = $data['short_notice_override'] ?? false;

        // Check if leave dates are within valid credit usage period
        // Credits from year X can only be used until March of year X+1
        // For example: 2025 credits can be used until March 31, 2026
        if (in_array($leaveType, ['VL', 'BL'])) {
            $creditYear = $year;
            $nextYear = $creditYear + 1;
            $maxLeaveDate = Carbon::create($nextYear, 3, 31)->endOfDay(); // March 31 of next year

            if ($startDate->gt($maxLeaveDate) || $endDate->gt($maxLeaveDate)) {
                $errors[] = "Leave dates cannot be beyond March {$nextYear}. Credits from {$creditYear} can only be used until March 31, {$nextYear}.";
            }
        }

        // Check eligibility (6 months rule) for VL only (SL/BL can proceed without blocking eligibility validation)
        // Check if user will be eligible BY the leave start date (not current date)
        if ($leaveType === 'VL') {
            if (! $this->isEligible($user, $startDate)) {
                $eligibilityDate = $this->getEligibilityDate($user);
                $errors[] = "You will not be eligible to use leave credits by the leave start date. You will be eligible on {$eligibilityDate->format('F j, Y')}.";
            }
        }

        // Check 2-week advance notice for VL only (SL/BL are unpredictable)
        // NOTE: Short notice is now informational only (shown as warning on Create/Edit page)
        // Admins can override the 2-week requirement during approval on the Show page
        // The rule is NOT enforced as a blocking validation anymore

        // NOTE: SL has no date restrictions (no minimum backdate, no maximum end date)

        // NOTE: Attendance points > 6 is now informational only (shown in Create page)
        // Reviewers can see the attendance points on the Show page to make approval decisions
        // The rule is NOT enforced as a blocking validation anymore

        // NOTE: 30-day absence rule is now informational only (shown as warning on Create page)
        // Reviewers can see the absence info on the Show page to make approval decisions
        // The rule is NOT enforced as a blocking validation anymore

        // VL credit check is now informational only (no longer blocks submission)
        // Insufficient VL credits are handled at approval time via per-day UPTO conversion
        // SL also handles insufficient credits at approval time (SL→UPTO conversion)
        // BL does not consume credits (non-credited leave type)
        $insufficientVlCredits = false;
        if ($leaveType === 'VL') {
            $daysRequested = $data['days_requested'] ?? $this->calculateDays($startDate, $endDate);
            $projected = $this->getProjectedBalance($user, $startDate, $year);
            $pendingCredits = $this->getPendingCredits($user, $year);
            $availableBalance = max(0, $projected['projected'] - $pendingCredits);

            if ($availableBalance < $daysRequested) {
                $insufficientVlCredits = true;
            }
        }

        return [
            'valid' => empty($errors),
            'errors' => $errors,
            'insufficient_vl_credits' => $insufficientVlCredits,
        ];
    }

    /**
     * Check if a leave request requires short notice (less than 2 weeks advance).
     * Used to determine if override button should be shown to Admin/Super Admin.
     */
    public function requiresShortNoticeOverride(string $leaveType, Carbon $startDate): bool
    {
        // Only VL requires 2-week notice (BL is unpredictable like SL)
        if ($leaveType !== 'VL') {
            return false;
        }

        $twoWeeksFromNow = now()->addWeeks(2)->startOfDay();

        return $startDate->startOfDay()->lt($twoWeeksFromNow);
    }

    /**
     * Determine if credits should be deducted for a Sick Leave request.
     * Credits are deducted only if:
     * 1. Employee is eligible (6+ months)
     * 2. Has sufficient credits
     * 3. Medical certificate is submitted
     */
    public function shouldDeductSlCredits(User $user, LeaveRequest $leaveRequest): bool
    {
        return $this->checkSlCreditDeduction($user, $leaveRequest)['should_deduct'];
    }

    /**
     * Check if SL credits should be deducted and return detailed reason if not.
     * Now supports partial credit usage - if user has some credits but not enough,
     * use available credits and mark remaining days as UPTO.
     *
     * @return array{should_deduct: bool, reason: string|null, convert_to_upto: bool, partial_credit: bool, credits_to_deduct: float, upto_days: float}
     */
    public function checkSlCreditDeduction(User $user, LeaveRequest $leaveRequest): array
    {
        if ($leaveRequest->leave_type !== 'SL') {
            return ['should_deduct' => true, 'reason' => null, 'convert_to_upto' => false, 'partial_credit' => false];
        }

        // Must have medical certificate
        if (! $leaveRequest->medical_cert_submitted) {
            return [
                'should_deduct' => false,
                'reason' => 'No medical certificate submitted',
                'convert_to_upto' => false,
                'partial_credit' => false,
            ];
        }

        // Must be eligible (6+ months) - check eligibility based on leave start date
        $startDate = Carbon::parse($leaveRequest->start_date);
        if (! $this->isEligible($user, $startDate)) {
            $hireDate = $user->hired_date ? Carbon::parse($user->hired_date)->format('M d, Y') : 'unknown';

            return [
                'should_deduct' => false,
                'reason' => "Not eligible for SL credits (less than 6 months of employment, hired: {$hireDate})",
                'convert_to_upto' => false,
                'partial_credit' => false,
            ];
        }

        // Check credits balance
        // First-approved-gets-priority: no pending credit reservation.
        // The first request to be approved uses whatever credits are available,
        // and subsequent approvals see what remains after deduction.
        $year = Carbon::parse($leaveRequest->start_date)->year;
        $balance = $this->getBalance($user, $year);

        // Use approved_days when there's a partial denial, otherwise use days_requested
        $daysRequested = ($leaveRequest->has_partial_denial && $leaveRequest->approved_days !== null)
            ? (float) $leaveRequest->approved_days
            : (float) $leaveRequest->days_requested;

        if ($balance <= 0) {
            // No credits at all - convert entire request to UPTO
            return [
                'should_deduct' => false,
                'reason' => 'No SL credits available (balance: 0 days) - Converted to UPTO',
                'convert_to_upto' => true,
                'partial_credit' => false,
                'credits_to_deduct' => 0,
                'upto_days' => $daysRequested,
            ];
        }

        if ($balance < $daysRequested) {
            // Floor to whole number: only deduct full days (1 credit = 1 day)
            $wholeCredits = (int) floor($balance);

            if ($wholeCredits <= 0) {
                // Fractional balance only (e.g. 0.75) - treat as zero, convert to UPTO
                return [
                    'should_deduct' => false,
                    'reason' => "No whole SL credits available (balance: {$balance} days) - Converted to UPTO",
                    'convert_to_upto' => true,
                    'partial_credit' => false,
                    'credits_to_deduct' => 0,
                    'upto_days' => $daysRequested,
                ];
            }

            $uptoDays = $daysRequested - $wholeCredits;

            return [
                'should_deduct' => true,
                'reason' => "Partial SL credits used (balance: {$balance} days, requested: {$daysRequested} days) - {$wholeCredits} day(s) as SL, {$uptoDays} day(s) as UPTO",
                'convert_to_upto' => false,
                'partial_credit' => true,
                'credits_to_deduct' => $wholeCredits,
                'upto_days' => $uptoDays,
            ];
        }

        // Full credits available - floor to whole number
        $wholeCredits = (int) floor($balance);

        // If requesting exactly the floored balance or less, deduct only whole days requested
        return [
            'should_deduct' => true,
            'reason' => null,
            'convert_to_upto' => false,
            'partial_credit' => false,
            'credits_to_deduct' => (int) $daysRequested,
            'upto_days' => 0,
        ];
    }

    /**
     * Check if VL credits should be deducted at approval time and return detailed info.
     * Now supports partial credit usage — if user has some credits but not enough,
     * use available credits for some days and mark remaining days as UPTO.
     *
     * @return array{should_deduct: bool, reason: string|null, convert_to_upto: bool, partial_credit: bool, credits_to_deduct: int, upto_days: float}
     */
    public function checkVlCreditDeduction(User $user, LeaveRequest $leaveRequest): array
    {
        if ($leaveRequest->leave_type !== 'VL') {
            return ['should_deduct' => true, 'reason' => null, 'convert_to_upto' => false, 'partial_credit' => false, 'credits_to_deduct' => 0, 'upto_days' => 0];
        }

        // Must be eligible (6+ months) - check eligibility based on leave start date
        $startDate = Carbon::parse($leaveRequest->start_date);
        if (! $this->isEligible($user, $startDate)) {
            $hireDate = $user->hired_date ? Carbon::parse($user->hired_date)->format('M d, Y') : 'unknown';

            // Use approved_days when there's a partial denial, otherwise use days_requested
            $daysRequested = ($leaveRequest->has_partial_denial && $leaveRequest->approved_days !== null)
                ? (float) $leaveRequest->approved_days
                : (float) $leaveRequest->days_requested;

            return [
                'should_deduct' => false,
                'reason' => "Not eligible for VL credits (less than 6 months of employment, hired: {$hireDate})",
                'convert_to_upto' => true,
                'partial_credit' => false,
                'credits_to_deduct' => 0,
                'upto_days' => $daysRequested,
            ];
        }

        // Check credits balance — always use actual accrued balance only.
        // Future projected credits are NOT counted; approval is only allowed
        // when the agent has actually accrued enough credits.
        // A request filed in December for January-March of the next year still
        // draws from the current filing year (e.g. Dec 2026 request for Jan 2027
        // uses the 2026 credits pool), so we must use the persisted credits_year
        // instead of the calendar year of the leave start date.
        $year = $leaveRequest->credits_year ?? $startDate->year;
        $balance = $this->getBalance($user, $year);

        // First-approved-gets-priority: no pending credit reservation.
        // The first request to be approved uses whatever credits are available,
        // and subsequent approvals see what remains after deduction.

        // Use approved_days when there's a partial denial, otherwise use days_requested
        $daysRequested = ($leaveRequest->has_partial_denial && $leaveRequest->approved_days !== null)
            ? (float) $leaveRequest->approved_days
            : (float) $leaveRequest->days_requested;

        // Floor to whole number: only deduct full days (1 credit = 1 day)
        $wholeCredits = (int) floor($balance);

        if ($wholeCredits <= 0) {
            // No whole credits at all - convert entire request to UPTO
            return [
                'should_deduct' => false,
                'reason' => "No VL credits available (balance: {$balance} day(s)) — All days will be UPTO (Unpaid Time Off)",
                'convert_to_upto' => true,
                'partial_credit' => false,
                'credits_to_deduct' => 0,
                'upto_days' => $daysRequested,
            ];
        }

        if ($wholeCredits < $daysRequested) {
            // Partial credits — some days VL credited, rest as UPTO
            $uptoDays = $daysRequested - $wholeCredits;

            return [
                'should_deduct' => true,
                'reason' => "Partial VL credits used (balance: {$balance} days, requested: {$daysRequested} days) — {$wholeCredits} day(s) as VL Credited, {$uptoDays} day(s) as UPTO",
                'convert_to_upto' => false,
                'partial_credit' => true,
                'credits_to_deduct' => $wholeCredits,
                'upto_days' => $uptoDays,
            ];
        }

        // Full credits available
        return [
            'should_deduct' => true,
            'reason' => null,
            'convert_to_upto' => false,
            'partial_credit' => false,
            'credits_to_deduct' => (int) $daysRequested,
            'upto_days' => 0,
        ];
    }

    /**
     * Get currently available whole leave credits for the request year.
     */
    public function getAvailableWholeCredits(User $user, Carbon $leaveStartDate): int
    {
        $balance = $this->getBalance($user, $leaveStartDate->year);

        return max(0, (int) floor($balance));
    }

    /**
     * Deduct an explicit amount of leave credits from a user's balance.
     *
     * Unlike deductCredits(), this does not depend on leave type.
     * Returns the actual amount deducted.
     */
    public function deductCreditsByAmount(LeaveRequest $leaveRequest, float $daysToDeduct, ?int $year = null): float
    {
        $daysToDeduct = max(0, $daysToDeduct);
        $year = $year ?? $leaveRequest->start_date->year;
        $userId = $leaveRequest->user_id;

        if ($daysToDeduct <= 0) {
            $leaveRequest->update([
                'credits_deducted' => 0,
                'credits_year' => $year,
            ]);

            return 0;
        }

        $leaveStartDate = $leaveRequest->start_date;
        $canUseCarryover = $this->canUseCarryoverForLeaveDate($userId, $year, $leaveStartDate);

        if ($canUseCarryover) {
            $this->ensureCarryoverCreditRecord($userId, $year);
        }

        $creditsQuery = LeaveCredit::forUser($userId)
            ->forYear($year);

        if (! $canUseCarryover) {
            $creditsQuery->where('month', '>', 0);
        }

        $credits = $creditsQuery->orderBy('month')->get();
        $totalAvailableCredits = (float) $credits->sum('credits_balance');

        if ($totalAvailableCredits <= 0) {
            $leaveRequest->update([
                'credits_deducted' => 0,
                'credits_year' => $year,
            ]);

            return 0;
        }

        $remainingToDeduct = $daysToDeduct;
        $actuallyDeducted = 0.0;

        /** @var LeaveCredit $credit */
        foreach ($credits as $credit) {
            if ($remainingToDeduct <= 0) {
                break;
            }

            $availableInThisMonth = (float) $credit->credits_balance;
            $deductFromThisMonth = min($remainingToDeduct, $availableInThisMonth);

            if ($deductFromThisMonth > 0) {
                $credit->credits_used += $deductFromThisMonth;
                $credit->credits_balance -= $deductFromThisMonth;
                $credit->save();

                $remainingToDeduct -= $deductFromThisMonth;
                $actuallyDeducted += $deductFromThisMonth;
            }
        }

        $leaveRequest->update([
            'credits_deducted' => $actuallyDeducted,
            'credits_year' => $year,
        ]);

        return $actuallyDeducted;
    }

    /**
     * Get the balance a leave starting on the given date can draw from a credit year.
     *
     * Mirrors the pool used by deductCreditsByAmount() without writing anything:
     * monthly credits, plus the carryover while it is still usable on the leave date.
     */
    public function getDeductibleBalance(int $userId, int $year, Carbon $leaveStartDate): float
    {
        $monthlyBalance = (float) LeaveCredit::forUser($userId)
            ->forYear($year)
            ->where('month', '>', 0)
            ->sum('credits_balance');

        if (! $this->canUseCarryoverForLeaveDate($userId, $year, $leaveStartDate)) {
            return $monthlyBalance;
        }

        $carryoverCredit = LeaveCredit::forUser($userId)
            ->forYear($year)
            ->where('month', 0)
            ->first();

        $carryoverBalance = $carryoverCredit
            ? (float) $carryoverCredit->credits_balance
            : (float) LeaveCreditCarryover::forUser($userId)->toYear($year)->value('carryover_credits');

        return $monthlyBalance + $carryoverBalance;
    }

    /**
     * Determine whether prior-year carryover can be used for a leave date.
     *
     * Regular carryover is usable only until Mar 31 of the carryover year.
     * First-regularization carryover remains usable all year and is never cash-converted.
     */
    protected function canUseCarryoverForLeaveDate(int $userId, int $year, Carbon $leaveStartDate): bool
    {
        $carryoverRecord = LeaveCreditCarryover::forUser($userId)
            ->toYear($year)
            ->first();

        if (! $carryoverRecord || $carryoverRecord->carryover_credits <= 0 || $carryoverRecord->cash_converted) {
            return false;
        }

        if ($carryoverRecord->is_first_regularization) {
            return true;
        }

        $carryoverExpirationDate = Carbon::create($year, 3, 31)->endOfDay();

        return $leaveStartDate->lte($carryoverExpirationDate);
    }

    /**
     * Maximum credits that can be carried over to the next year.
     * These can be used for leave requests or conversion until end of March.
     * After March, unused carryover credits expire.
     */
    const MAX_CARRYOVER_CREDITS = 4;

    /**
     * Process year-end carryover for a single user.
     * Unused credits from the previous year (up to max 4) are carried over.
     * These credits can be used for leave requests or conversion until end of March.
     *
     * @param  int  $fromYear  The year to carry over from
     * @param  int|null  $processedBy  User ID who processed this carryover
     * @param  string|null  $notes  Optional notes
     */
    public function processCarryover(User $user, int $fromYear, ?int $processedBy = null, ?string $notes = null): ?LeaveCreditCarryover
    {
        $toYear = $fromYear + 1;

        // Check if already processed for this year transition
        $existing = LeaveCreditCarryover::forUser($user->id)
            ->fromYear($fromYear)
            ->first();

        if ($existing) {
            return $existing; // Already processed
        }

        // Get unused balance from the previous year
        $unusedCredits = $this->getBalance($user, $fromYear);

        if ($unusedCredits <= 0) {
            return null; // No credits to carry over
        }

        // Calculate carryover (max 4 credits)
        $carryoverCredits = min($unusedCredits, self::MAX_CARRYOVER_CREDITS);
        $forfeitedCredits = max(0, $unusedCredits - self::MAX_CARRYOVER_CREDITS);

        return LeaveCreditCarryover::create([
            'user_id' => $user->id,
            'credits_from_previous_year' => $unusedCredits,
            'carryover_credits' => $carryoverCredits,
            'forfeited_credits' => $forfeitedCredits,
            'from_year' => $fromYear,
            'to_year' => $toYear,
            'cash_converted' => false,
            'processed_by' => $processedBy,
            'notes' => $notes,
        ]);
    }

    /**
     * Process year-end carryover for all eligible users.
     *
     * @param  int  $fromYear  The year to carry over from
     * @param  int|null  $processedBy  User ID who triggered this process
     * @return array{processed: int, skipped: int, total_carryover: float, total_forfeited: float}
     */
    public function processAllCarryovers(int $fromYear, ?int $processedBy = null): array
    {
        $users = User::whereNotNull('hired_date')->get();

        $processed = 0;
        $skipped = 0;
        $totalCarryover = 0;
        $totalForfeited = 0;

        foreach ($users as $user) {
            $carryover = $this->processCarryover($user, $fromYear, $processedBy);

            if ($carryover && $carryover->wasRecentlyCreated) {
                $processed++;
                $totalCarryover += $carryover->carryover_credits;
                $totalForfeited += $carryover->forfeited_credits;
            } else {
                $skipped++;
            }
        }

        return [
            'processed' => $processed,
            'skipped' => $skipped,
            'total_carryover' => $totalCarryover,
            'total_forfeited' => $totalForfeited,
        ];
    }

    /**
     * Mark carryover credits as cash converted.
     *
     * @param  int|null  $processedBy  User ID who processed the conversion
     */
    public function markAsCashConverted(LeaveCreditCarryover $carryover, ?int $processedBy = null): bool
    {
        return $carryover->update([
            'cash_converted' => true,
            'cash_converted_at' => now(),
            'processed_by' => $processedBy,
        ]);
    }

    /**
     * Convert a single carryover to cash.
     * This marks the carryover as cash-converted and zeros out the month=0 LeaveCredit balance
     * so these credits can no longer be used for VL/SL applications.
     *
     * Only regular carryovers can be converted (not first-regularization transfers).
     *
     * @param  int|null  $processedBy  User ID who processed the conversion
     * @return array{success: bool, message: string, credits_converted: float}
     */
    public function convertCarryoverToCash(LeaveCreditCarryover $carryover, ?int $processedBy = null): array
    {
        // Validate: must NOT be first regularization
        if ($carryover->is_first_regularization) {
            return [
                'success' => false,
                'message' => 'First regularization carryovers cannot be cash-converted.',
                'credits_converted' => 0,
            ];
        }

        // Validate: regular carryovers can only be converted on/before Mar 31 of the carryover year
        $conversionDeadline = Carbon::create($carryover->to_year, 3, 31)->endOfDay();
        if (now()->gt($conversionDeadline)) {
            return [
                'success' => false,
                'message' => "Cash conversion deadline has passed for {$carryover->to_year} carryover credits (deadline: {$conversionDeadline->format('M d, Y')}).",
                'credits_converted' => 0,
            ];
        }

        // Validate: must NOT already be cash-converted
        if ($carryover->cash_converted) {
            return [
                'success' => false,
                'message' => 'This carryover has already been cash-converted.',
                'credits_converted' => 0,
            ];
        }

        // Validate: must have credits > 0
        if ($carryover->carryover_credits <= 0) {
            return [
                'success' => false,
                'message' => 'No carryover credits available to convert.',
                'credits_converted' => 0,
            ];
        }

        $creditsConverted = (float) $carryover->carryover_credits;
        $userId = $carryover->user_id;
        $toYear = $carryover->to_year;

        DB::beginTransaction();

        try {
            // Mark the carryover as cash-converted
            $this->markAsCashConverted($carryover, $processedBy);

            // Zero out the month=0 LeaveCredit record for this user/year
            $month0Credit = LeaveCredit::forUser($userId)
                ->forYear($toYear)
                ->where('month', 0)
                ->first();

            if ($month0Credit) {
                // If some carryover was already used for leave, keep credits_earned = credits_used
                // and set balance to 0. This preserves the deduction history.
                $alreadyUsed = (float) $month0Credit->credits_used;
                $month0Credit->update([
                    'credits_earned' => $alreadyUsed,
                    'credits_balance' => 0,
                ]);

                // The actual credits converted is the original minus what was already used
                $creditsConverted = max(0, $creditsConverted - $alreadyUsed);
            }

            // Log the activity
            $user = User::find($userId);
            if ($user) {
                $this->logActivity('carryover_cash_converted', $user, $carryover, [
                    'credits_converted' => $creditsConverted,
                    'from_year' => $carryover->from_year,
                    'to_year' => $toYear,
                    'processed_by' => $processedBy,
                ]);
            }

            DB::commit();

            return [
                'success' => true,
                'message' => "Successfully converted {$creditsConverted} carryover credits to cash.",
                'credits_converted' => $creditsConverted,
            ];
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Failed to convert carryover to cash', [
                'carryover_id' => $carryover->id,
                'user_id' => $userId,
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    /**
     * Process bulk cash conversion for all eligible carryovers in a given year.
     * Only converts regular carryovers (not first-regularization transfers).
     *
     * @return array{processed: int, skipped: int, total_converted: float}
     */
    public function processBulkCashConversion(int $toYear, ?int $processedBy = null): array
    {
        $pendingCarryovers = $this->getPendingCashConversions($toYear);

        $processed = 0;
        $skipped = 0;
        $totalConverted = 0;

        foreach ($pendingCarryovers as $carryover) {
            // Skip first-regularization carryovers
            if ($carryover->is_first_regularization) {
                $skipped++;

                continue;
            }

            $result = $this->convertCarryoverToCash($carryover, $processedBy);

            if ($result['success']) {
                $processed++;
                $totalConverted += $result['credits_converted'];
            } else {
                $skipped++;
            }
        }

        return [
            'processed' => $processed,
            'skipped' => $skipped,
            'total_converted' => $totalConverted,
        ];
    }

    /**
     * Get carryover summary for a user (carryover TO a specific year).
     * Use this when you want to see what was carried INTO a year.
     *
     * @param  int|null  $toYear  The year to check carryovers for
     */
    public function getCarryoverSummary(User $user, ?int $toYear = null): array
    {
        $toYear = $toYear ?? now()->year;

        $carryover = LeaveCreditCarryover::forUser($user->id)
            ->toYear($toYear)
            ->first();

        if (! $carryover) {
            return [
                'has_carryover' => false,
                'carryover_credits' => 0,
                'forfeited_credits' => 0,
                'cash_converted' => false,
                'cash_converted_at' => null,
                'from_year' => $toYear - 1,
                'to_year' => $toYear,
            ];
        }

        return [
            'has_carryover' => true,
            'carryover_credits' => (float) $carryover->carryover_credits,
            'credits_from_previous_year' => (float) $carryover->credits_from_previous_year,
            'forfeited_credits' => (float) $carryover->forfeited_credits,
            'cash_converted' => $carryover->cash_converted,
            'cash_converted_at' => $carryover->cash_converted_at?->format('Y-m-d'),
            'from_year' => $carryover->from_year,
            'to_year' => $carryover->to_year,
        ];
    }

    /**
     * Get carryover summary for credits FROM a specific year.
     * Use this when viewing a year and want to see what will be/was carried over from that year.
     *
     * @param  int  $fromYear  The year to check carryovers from
     */
    public function getCarryoverFromYearSummary(User $user, int $fromYear): array
    {
        $carryover = LeaveCreditCarryover::forUser($user->id)
            ->fromYear($fromYear)
            ->first();

        $toYear = $fromYear + 1;

        // Check if carryover is expired (past March of the to_year)
        $now = now();
        $isExpired = ($now->year > $toYear) || ($now->year === $toYear && $now->month > 3);

        if (! $carryover) {
            // Calculate potential carryover if not processed yet
            $balance = $this->getBalance($user, $fromYear);
            $potentialCarryover = min($balance, self::MAX_CARRYOVER_CREDITS);
            $potentialForfeited = max(0, $balance - self::MAX_CARRYOVER_CREDITS);

            return [
                'has_carryover' => false,
                'is_processed' => false,
                'is_first_regularization' => false,
                'is_expired' => false, // Not processed yet, can't be expired
                'carryover_credits' => $potentialCarryover,
                'credits_from_year' => $balance,
                'forfeited_credits' => $potentialForfeited,
                'cash_converted' => false,
                'cash_converted_at' => null,
                'from_year' => $fromYear,
                'to_year' => $toYear,
            ];
        }

        $carryoverExpired = $isExpired && ! $carryover->is_first_regularization && ! $carryover->cash_converted;

        return [
            'has_carryover' => true,
            'is_processed' => true,
            'is_first_regularization' => (bool) $carryover->is_first_regularization,
            'is_expired' => $carryoverExpired,
            'carryover_credits' => (float) $carryover->carryover_credits,
            'credits_from_year' => (float) $carryover->credits_from_previous_year,
            'forfeited_credits' => (float) $carryover->forfeited_credits,
            'cash_converted' => $carryover->cash_converted,
            'cash_converted_at' => $carryover->cash_converted_at?->format('Y-m-d'),
            'from_year' => $carryover->from_year,
            'to_year' => $carryover->to_year,
        ];
    }

    /**
     * Get all pending cash conversions for a specific year.
     *
     * @return Collection
     */
    public function getPendingCashConversions(int $toYear)
    {
        return LeaveCreditCarryover::with(['user', 'processedBy'])
            ->toYear($toYear)
            ->pendingCashConversion()
            ->get();
    }

    /**
     * Get carryover report for all users for a specific year transition.
     */
    public function getCarryoverReport(int $fromYear): array
    {
        $toYear = $fromYear + 1;

        $carryovers = LeaveCreditCarryover::with(['user', 'processedBy'])
            ->fromYear($fromYear)
            ->get();

        $summary = [
            'from_year' => $fromYear,
            'to_year' => $toYear,
            'total_users' => $carryovers->count(),
            'total_carryover_credits' => $carryovers->sum('carryover_credits'),
            'total_forfeited_credits' => $carryovers->sum('forfeited_credits'),
            'pending_cash_conversion' => $carryovers->where('cash_converted', false)->count(),
            'completed_cash_conversion' => $carryovers->where('cash_converted', true)->count(),
        ];

        return [
            'summary' => $summary,
            'carryovers' => $carryovers,
        ];
    }

    // ============================================
    // REGULARIZATION CREDIT TRANSFER METHODS
    // ============================================

    /**
     * Get the regularization date for a user (6 months after hire date).
     * Uses memoization to avoid repeated Carbon parsing.
     */
    public function getRegularizationDate(User $user): ?Carbon
    {
        if (! $user->hired_date) {
            return null;
        }

        $cacheKey = "regularization_date:{$user->id}";
        if (! isset($this->cache[$cacheKey])) {
            $this->cache[$cacheKey] = Carbon::parse($user->hired_date)->addMonths(6);
        }

        return $this->cache[$cacheKey]->copy(); // Return copy to prevent mutation
    }

    /**
     * Check if user is regularized (6 months after hire date has passed).
     * Uses memoization to avoid repeated calculations.
     */
    public function isRegularized(User $user): bool
    {
        $cacheKey = "is_regularized:{$user->id}";
        if (! isset($this->cache[$cacheKey])) {
            $regularizationDate = $this->getRegularizationDate($user);
            $this->cache[$cacheKey] = $regularizationDate
                ? now()->greaterThanOrEqualTo($regularizationDate)
                : false;
        }

        return $this->cache[$cacheKey];
    }

    /**
     * Check if user needs first-time regularization credit transfer.
     * This is for users hired in a previous year who have now been regularized (6 months after hire).
     * The transfer happens when they become regularized, regardless of which day of the year.
     *
     * @param  int|null  $toYear  The year to transfer credits to (defaults to current year)
     */
    public function needsFirstRegularizationTransfer(User $user, ?int $toYear = null): bool
    {
        $toYear = $toYear ?? now()->year;

        $hireDate = $this->getHireDate($user);
        if (! $hireDate) {
            return false;
        }

        $regularizationDate = $this->getRegularizationDate($user);

        // Must be hired in a previous year (credits to transfer from)
        $hiredInPreviousYear = $hireDate->year < $toYear;

        // Must regularize in a later year than hire. Same-year regularization has no
        // cross-year transfer; those users get the regular year-end carryover instead.
        $regularizesAfterHireYear = $regularizationDate->year > $hireDate->year;

        // Must be regularized (6 months have passed since hire)
        $isRegularized = $this->isRegularized($user);

        // Has NOT already had first regularization carryover processed
        $hasNotHadFirstRegularization = ! LeaveCreditCarryover::hasFirstRegularization($user->id);

        return $hiredInPreviousYear && $regularizesAfterHireYear && $isRegularized && $hasNotHadFirstRegularization;
    }

    /**
     * Get accrued credits from hire year that are pending transfer upon regularization.
     * This is for users who:
     * 1. Were hired in the PREVIOUS year
     * 2. Will regularize (or just regularized) in the CURRENT year
     * 3. Haven't had their first regularization transfer processed yet
     *
     * For example, in 2026:
     * - User hired Jul 15, 2025 → Regularizes Jan 15, 2026 → HAS pending transfer
     * - User hired Jan 15, 2025 → Regularized Jul 15, 2025 → NO pending transfer (already regularized in 2025)
     *
     * @return array{year: int, credits: float, months_accrued: int, regularization_date: string|null, is_pending: bool}
     */
    public function getPendingRegularizationCredits(User $user): array
    {
        $defaultResult = [
            'year' => 0,
            'credits' => 0,
            'months_accrued' => 0,
            'regularization_date' => null,
            'is_pending' => false,
        ];

        $hireDate = $this->getHireDate($user);
        if (! $hireDate) {
            return $defaultResult;
        }

        $regularizationDate = $this->getRegularizationDate($user);
        $currentYear = now()->year;
        $hireYear = $hireDate->year;
        $previousYear = $currentYear - 1;
        $regularizationYear = $regularizationDate?->year;

        // Only applicable if:
        // 1. Hired in the PREVIOUS year (e.g., 2025 for current year 2026)
        // 2. Regularization happens in the CURRENT year (e.g., 2026)
        // Users who regularized in their hire year already had their transfer done
        if ($hireYear != $previousYear || $regularizationYear != $currentYear) {
            return array_merge($defaultResult, [
                'year' => $hireYear,
                'regularization_date' => $regularizationDate?->format('Y-m-d'),
            ]);
        }

        // Check if first regularization transfer already happened
        if (LeaveCreditCarryover::hasFirstRegularization($user->id)) {
            return array_merge($defaultResult, [
                'year' => $hireYear,
                'regularization_date' => $regularizationDate?->format('Y-m-d'),
            ]);
        }

        // Calculate credits accrued in hire year (probation period)
        $creditsFromHireYear = LeaveCredit::forUser($user->id)
            ->forYear($hireYear)
            ->sum('credits_balance'); // Use balance (earned - used)

        $monthsAccrued = LeaveCredit::forUser($user->id)
            ->forYear($hireYear)
            ->count();

        // Pending if they have credits from hire year and regularization is this year
        $isPending = $creditsFromHireYear > 0;

        return [
            'year' => $hireYear,
            'credits' => (float) $creditsFromHireYear,
            'months_accrued' => $monthsAccrued,
            'regularization_date' => $regularizationDate?->format('Y-m-d'),
            'is_pending' => $isPending,
        ];
    }

    /**
     * Process first-time regularization credit transfer.
     * Transfers ALL accrued credits from hire year to regularization year (no cap).
     * If a carryover already exists (from year-end processing), update it to be first regularization.
     *
     * @param  int|null  $processedBy  User ID of the admin processing this (null for automatic)
     */
    public function processFirstRegularizationTransfer(User $user, ?int $processedBy = null): ?LeaveCreditCarryover
    {
        if (! $this->needsFirstRegularizationTransfer($user)) {
            return null;
        }

        $hireDate = $this->getHireDate($user);
        $regularizationDate = $this->getRegularizationDate($user);
        $hireYear = $hireDate->year;
        $regularizationYear = $regularizationDate->year;

        // Get total balance from hire year (earned - used)
        $creditsFromHireYear = LeaveCredit::forUser($user->id)
            ->forYear($hireYear)
            ->sum('credits_balance');

        if ($creditsFromHireYear <= 0) {
            return null;
        }

        return DB::transaction(function () use ($user, $hireYear, $regularizationYear, $creditsFromHireYear, $regularizationDate, $processedBy) {
            // Check if carryover already exists (from year-end processing)
            $existingCarryover = LeaveCreditCarryover::forUser($user->id)
                ->fromYear($hireYear)
                ->toYear($regularizationYear)
                ->first();

            if ($existingCarryover) {
                // Update existing carryover to be first regularization (no cap)
                $previousCarryoverCredits = $existingCarryover->carryover_credits;

                $existingCarryover->update([
                    'credits_from_previous_year' => $creditsFromHireYear,
                    'carryover_credits' => $creditsFromHireYear, // ALL credits now (no cap)
                    'forfeited_credits' => 0, // Remove forfeiture for first regularization
                    'is_first_regularization' => true,
                    'regularization_date' => $regularizationDate,
                    'processed_by' => $processedBy,
                    'notes' => "First-time regularization credit transfer (updated). Hired {$hireYear}, regularized {$regularizationYear}. All {$creditsFromHireYear} credits transferred (was {$previousCarryoverCredits}).",
                ]);

                // Note: We do NOT create Month 0 LeaveCredit records anymore.
                // Carryover is tracked in LeaveCreditCarryover table and
                // getBalance() includes carryover_credits automatically.

                \Log::info('First regularization credit transfer updated existing carryover', [
                    'user_id' => $user->id,
                    'user_name' => $user->name,
                    'hire_year' => $hireYear,
                    'regularization_year' => $regularizationYear,
                    'credits_transferred' => $creditsFromHireYear,
                    'previous_credits' => $previousCarryoverCredits,
                    'processed_by' => $processedBy,
                ]);

                // Log the activity
                $this->logActivity('first_regularization_transfer_updated', $user, $existingCarryover, [
                    'hire_year' => $hireYear,
                    'regularization_year' => $regularizationYear,
                    'regularization_date' => $regularizationDate->toDateString(),
                    'credits_transferred' => $creditsFromHireYear,
                    'previous_credits' => $previousCarryoverCredits,
                    'processed_by' => $processedBy,
                ], $processedBy ? User::find($processedBy) : null);

                return $existingCarryover;
            }

            // Create new first regularization carryover record
            // Note: For first regularization, ALL credits transfer (no forfeiture)
            $carryover = LeaveCreditCarryover::create([
                'user_id' => $user->id,
                'credits_from_previous_year' => $creditsFromHireYear,
                'carryover_credits' => $creditsFromHireYear, // ALL credits transfer
                'forfeited_credits' => 0, // No forfeiture for first regularization
                'from_year' => $hireYear,
                'to_year' => $regularizationYear,
                'is_first_regularization' => true,
                'regularization_date' => $regularizationDate,
                'cash_converted' => false,
                'processed_by' => $processedBy,
                'notes' => "First-time regularization credit transfer. Hired {$hireYear}, regularized {$regularizationYear}. All {$creditsFromHireYear} credits transferred.",
            ]);

            // Note: We do NOT create a Month 0 LeaveCredit record anymore.
            // Carryover is tracked in LeaveCreditCarryover table and
            // getBalance() includes carryover_credits automatically.

            \Log::info('First regularization credit transfer processed', [
                'user_id' => $user->id,
                'user_name' => $user->name,
                'hire_year' => $hireYear,
                'regularization_year' => $regularizationYear,
                'credits_transferred' => $creditsFromHireYear,
                'processed_by' => $processedBy,
            ]);

            // Log the activity
            $this->logActivity('first_regularization_transfer', $user, $carryover, [
                'hire_year' => $hireYear,
                'regularization_year' => $regularizationYear,
                'regularization_date' => $regularizationDate->toDateString(),
                'credits_transferred' => $creditsFromHireYear,
                'processed_by' => $processedBy,
            ], $processedBy ? User::find($processedBy) : null);

            return $carryover;
        });
    }

    /**
     * Process carryover credits at year end.
     * For first-time regularization: ALL credits transfer (no cap).
     * For subsequent years: Capped at 4 credits.
     *
     * NOTE: This method will return null and skip processing for probationary employees
     * who will regularize in the next year. They should wait for their first regularization
     * transfer instead of getting a year-end carryover.
     */
    public function processYearEndCarryover(User $user, int $fromYear, ?int $processedBy = null): ?LeaveCreditCarryover
    {
        $toYear = $fromYear + 1;

        // Check if already processed
        $existing = LeaveCreditCarryover::forUser($user->id)
            ->fromYear($fromYear)
            ->toYear($toYear)
            ->first();

        if ($existing) {
            return $existing;
        }

        // IMPORTANT: Skip probationary employees who will regularize in the next year
        // They should wait for their first regularization transfer (which has no cap)
        // instead of getting a year-end carryover (which has max 4 cap)
        if ($this->shouldSkipYearEndCarryover($user, $fromYear)) {
            \Log::info('Skipping year-end carryover for probationary employee', [
                'user_id' => $user->id,
                'user_name' => $user->name,
                'from_year' => $fromYear,
                'reason' => 'Will regularize in '.$toYear.', should wait for first regularization transfer',
            ]);

            return null;
        }

        // Get balance from the year being closed
        $balanceFromYear = $this->getBalance($user, $fromYear);

        if ($balanceFromYear <= 0) {
            return null;
        }

        // Regular year-end carryover: Capped at MAX_CARRYOVER_CREDITS (4)
        // Note: First regularization transfers are handled by processFirstRegularizationTransfer()
        $carryoverCredits = min($balanceFromYear, LeaveCreditCarryover::MAX_CARRYOVER_CREDITS);
        $forfeitedCredits = max(0, $balanceFromYear - LeaveCreditCarryover::MAX_CARRYOVER_CREDITS);

        return DB::transaction(function () use ($user, $fromYear, $toYear, $balanceFromYear, $carryoverCredits, $forfeitedCredits, $processedBy) {
            $carryover = LeaveCreditCarryover::create([
                'user_id' => $user->id,
                'credits_from_previous_year' => $balanceFromYear,
                'carryover_credits' => $carryoverCredits,
                'forfeited_credits' => $forfeitedCredits,
                'from_year' => $fromYear,
                'to_year' => $toYear,
                'is_first_regularization' => false,
                'regularization_date' => null,
                'cash_converted' => false,
                'processed_by' => $processedBy,
                'notes' => $forfeitedCredits > 0
                    ? "Regular carryover. {$carryoverCredits} credits carried over, {$forfeitedCredits} forfeited (max 4)."
                    : "Regular carryover. All {$carryoverCredits} credits carried over.",
            ]);

            // Log the activity
            $this->logActivity('year_end_carryover', $user, $carryover, [
                'from_year' => $fromYear,
                'to_year' => $toYear,
                'credits_from_previous_year' => $balanceFromYear,
                'carryover_credits' => $carryoverCredits,
                'forfeited_credits' => $forfeitedCredits,
                'processed_by' => $processedBy,
            ], $processedBy ? User::find($processedBy) : null);

            // Note: We do NOT create Month 0 LeaveCredit records anymore.
            // Carryover is tracked in LeaveCreditCarryover table and
            // getBalance() includes carryover_credits automatically.

            return $carryover;
        });
    }

    /**
     * Check if a user should be skipped for year-end carryover.
     * Returns true for probationary employees who were hired in the current year
     * but will regularize in the next year (different year regularization).
     *
     * These users should wait for their first regularization transfer which
     * transfers ALL credits without any cap, instead of getting the year-end
     * carryover which caps at 4 credits.
     *
     * @param  int  $fromYear  The year being closed
     */
    public function shouldSkipYearEndCarryover(User $user, int $fromYear): bool
    {
        $hireDate = $this->getHireDate($user);
        if (! $hireDate) {
            return false;
        }

        $hireYear = $hireDate->year;
        $regularizationDate = $this->getRegularizationDate($user);
        $regularizationYear = $regularizationDate?->year;
        $toYear = $fromYear + 1;

        // Skip if:
        // 1. Hired in the year being closed (fromYear)
        // 2. Regularization happens in the next year (toYear)
        // This means they should get first regularization transfer, not year-end carryover
        return $hireYear === $fromYear && $regularizationYear === $toYear;
    }

    /**
     * Get users who need first-time regularization credit transfer.
     * These are users who:
     * 1. Were hired in the PREVIOUS year (e.g., 2025 for current year 2026)
     * 2. Regularize in the CURRENT year (hire + 6 months falls in current year)
     * 3. Have reached their regularization date (6 months passed)
     * 4. Haven't had first regularization processed yet
     *
     * Note: Users who hired and regularized in the SAME year get regular year-end carryover (max 4),
     * not first regularization transfer.
     *
     * @param  int|null  $toYear  The year to transfer credits to (defaults to current year)
     */
    public function getUsersNeedingFirstRegularization(?int $toYear = null): Collection
    {
        $toYear = $toYear ?? now()->year;
        $previousYear = $toYear - 1;
        $today = now();

        return User::whereNotNull('hired_date')
            // Must be active (not terminated)
            ->where('is_active', true)
            // Hired in the PREVIOUS year specifically (e.g., 2025 for 2026)
            ->whereRaw('YEAR(hired_date) = ?', [$previousYear])
            // Regularization falls in the CURRENT year (hire + 6 months is in $toYear)
            ->whereRaw('YEAR(DATE_ADD(hired_date, INTERVAL 6 MONTH)) = ?', [$toYear])
            // Has reached regularization date (6 months have passed since hire)
            ->whereRaw('DATE_ADD(hired_date, INTERVAL 6 MONTH) <= ?', [$today->format('Y-m-d')])
            // Hasn't had first regularization processed yet
            ->whereNotIn('id', function ($query) {
                $query->select('user_id')
                    ->from('leave_credit_carryovers')
                    ->where('is_first_regularization', true);
            })
            ->get();
    }

    /**
     * Get detailed regularization info for a user (for display).
     */
    public function getRegularizationInfo(User $user, ?int $year = null): array
    {
        $year = $year ?? now()->year;
        $regularizationDate = $this->getRegularizationDate($user);
        $isRegularized = $this->isRegularized($user);
        $hireDate = $this->getHireDate($user);

        // Check for existing first regularization carryover
        $firstRegularizationCarryover = LeaveCreditCarryover::forUser($user->id)
            ->where('is_first_regularization', true)
            ->first();

        // Get pending credits if applicable
        $pendingCredits = $this->getPendingRegularizationCredits($user);

        return [
            'hired_date' => $hireDate?->format('Y-m-d'),
            'hire_year' => $hireDate?->year,
            'regularization_date' => $regularizationDate?->format('Y-m-d'),
            'regularization_year' => $regularizationDate?->year,
            'is_regularized' => $isRegularized,
            'days_until_regularization' => $regularizationDate && ! $isRegularized
                ? (int) round(now()->diffInDays($regularizationDate, false))
                : 0,
            'needs_first_transfer' => $this->needsFirstRegularizationTransfer($user, $year),
            'has_first_regularization' => (bool) $firstRegularizationCarryover,
            'first_regularization_credits' => $firstRegularizationCarryover?->carryover_credits ?? 0,
            'pending_credits' => $pendingCredits,
        ];
    }

    /**
     * Handle hire date change for a user.
     * This validates the change and returns warnings about potential impacts.
     *
     * @param  User  $user  The user whose hire date is being changed
     * @param  Carbon  $newHireDate  The new hire date
     * @return array{valid: bool, warnings: array, impacts: array}
     */
    public function validateHireDateChange(User $user, Carbon $newHireDate): array
    {
        $warnings = [];
        $impacts = [];

        $oldHireDate = $user->hired_date ? Carbon::parse($user->hired_date) : null;

        if (! $oldHireDate) {
            // No previous hire date, nothing to validate
            return ['valid' => true, 'warnings' => [], 'impacts' => []];
        }

        // Check for existing leave credits
        $existingCredits = LeaveCredit::forUser($user->id)->count();
        if ($existingCredits > 0) {
            $warnings[] = "User has {$existingCredits} existing leave credit records that may become inconsistent with new hire date.";
            $impacts[] = [
                'type' => 'existing_credits',
                'count' => $existingCredits,
                'description' => 'May need to recalculate credits if hire year changed',
            ];
        }

        // Check for existing carryovers
        $existingCarryovers = LeaveCreditCarryover::forUser($user->id)->count();
        if ($existingCarryovers > 0) {
            $warnings[] = "User has {$existingCarryovers} existing carryover record(s) that may need review.";
            $impacts[] = [
                'type' => 'existing_carryovers',
                'count' => $existingCarryovers,
                'description' => 'Carryover records may reference incorrect years',
            ];
        }

        // Check if regularization status would change
        $oldRegularizationDate = $oldHireDate->copy()->addMonths(6);
        $newRegularizationDate = $newHireDate->copy()->addMonths(6);

        if ($oldRegularizationDate->year !== $newRegularizationDate->year) {
            $warnings[] = "Regularization year would change from {$oldRegularizationDate->year} to {$newRegularizationDate->year}.";

            // Check for first regularization carryover
            $firstRegCarryover = LeaveCreditCarryover::forUser($user->id)
                ->where('is_first_regularization', true)
                ->first();

            if ($firstRegCarryover) {
                $warnings[] = 'IMPORTANT: User already has a first regularization carryover. Year change may invalidate this record.';
                $impacts[] = [
                    'type' => 'first_regularization_affected',
                    'carryover_id' => $firstRegCarryover->id,
                    'from_year' => $firstRegCarryover->from_year,
                    'to_year' => $firstRegCarryover->to_year,
                    'description' => 'First regularization carryover may need to be recalculated or deleted',
                ];
            }
        }

        // Check if year of hire would change
        if ($oldHireDate->year !== $newHireDate->year) {
            $warnings[] = "Hire year would change from {$oldHireDate->year} to {$newHireDate->year}. This significantly impacts credit calculations.";
        }

        return [
            'valid' => true,
            'warnings' => $warnings,
            'impacts' => $impacts,
        ];
    }

    /**
     * Recalculate credits after a hire date change.
     * WARNING: This should only be called after admin confirmation.
     *
     * @param  User  $user  The user to recalculate
     * @param  bool  $deleteExisting  Whether to delete existing credits and start fresh
     * @return array{success: bool, message: string, details: array}
     */
    public function recalculateCreditsForUser(User $user, bool $deleteExisting = false): array
    {
        if (! $user->hired_date) {
            return [
                'success' => false,
                'message' => 'User has no hire date',
                'details' => [],
            ];
        }

        $details = [];

        // The hire date may have just been corrected; drop dates memoised from the old value.
        $this->clearCache();

        if ($deleteExisting) {
            // Delete all credits and carryovers for user (fresh start)
            $deletedCredits = LeaveCredit::forUser($user->id)->delete();
            $deletedCarryovers = LeaveCreditCarryover::forUser($user->id)->delete();

            $details['deleted_credits'] = $deletedCredits;
            $details['deleted_carryovers'] = $deletedCarryovers;

            // Log the deletion
            $this->logActivity('credits_recalculated', $user, null, [
                'action' => 'full_reset',
                'deleted_credits' => $deletedCredits,
                'deleted_carryovers' => $deletedCarryovers,
                'new_hire_date' => Carbon::parse($user->hired_date)->format('Y-m-d'),
            ]);
        }

        // Backfill credits from hire date
        $creditsAdded = $this->backfillAllCredits($user);
        $details['credits_added'] = $creditsAdded;

        // Re-process first regularization transfer before replaying deductions
        // so Jan-Mar leaves can deduct from the carryover row (month 0).
        $firstRegCarryover = null;
        if ($this->needsFirstRegularizationTransfer($user)) {
            $firstRegCarryover = $this->processFirstRegularizationTransfer($user);

            if ($firstRegCarryover) {
                $this->ensureCarryoverCreditRecord($user->id, $firstRegCarryover->to_year);
            }
        }
        $details['first_reg_transfer'] = $firstRegCarryover !== null;

        if ($deleteExisting) {
            // Re-apply manual earnings overrides from Credit Edit History
            $adjustmentsApplied = $this->reapplyManualEarnedAdjustments($user);
            $details['manual_adjustments_reapplied'] = $adjustmentsApplied;

            // Re-apply leave deductions from Leave Usage History
            $deductionsApplied = $this->reapplyLeaveDeductions($user);
            $details['leave_deductions_reapplied'] = $deductionsApplied;
        }

        return [
            'success' => true,
            'message' => $deleteExisting
                ? "Recalculated credits from scratch. Added {$creditsAdded} credit records."
                : "Backfilled missing credits. Added {$creditsAdded} credit records.",
            'details' => $details,
        ];
    }

    /**
     * Re-apply the latest manual earnings adjustments from the activity log
     * after a full credit reset. Only monthly credits are handled here;
     * carryover adjustments are skipped because LeaveCreditCarryover records
     * are rebuilt independently.
     *
     * @return int Number of monthly credit records whose earned amount was restored
     */
    private function reapplyManualEarnedAdjustments(User $user): int
    {
        // Read from the dedicated adjustments table — not from the activity log.
        // This survives the 60-day activitylog:clean purge because the table
        // is never deleted by backfillAllCredits.
        $adjustments = LeaveCreditManualAdjustment::where('user_id', $user->id)->get();

        if ($adjustments->isEmpty()) {
            return 0;
        }

        $applied = 0;
        foreach ($adjustments as $adjustment) {
            $credit = LeaveCredit::forUser($user->id)
                ->where('year', $adjustment->year)
                ->where('month', $adjustment->month)
                ->first();

            if ($credit) {
                // Deductions are re-applied in the next step; balance = earned for now
                $credit->update([
                    'credits_earned' => $adjustment->adjusted_earned,
                    'credits_balance' => $adjustment->adjusted_earned,
                ]);
                $applied++;
            }
        }

        return $applied;
    }

    /**
     * Re-apply credit deductions from approved leave requests after a full reset.
     *
     * Deduction source priority:
     * 1) leave_request_days paid statuses (when available)
     * 2) leave_requests.credits_deducted fallback (legacy records)
     *
     * Applies deductions FIFO across LeaveCredit records ordered by month
     * (carryover month=0 first, then 1–12) using the existing month-priority rules.
     *
     * @return int Number of leave requests whose deductions were re-applied
     */
    private function reapplyLeaveDeductions(User $user): int
    {
        $requests = LeaveRequest::where('user_id', $user->id)
            ->where('status', 'approved')
            ->whereNotNull('credits_year')
            ->with(['days' => function ($query) {
                $query->select(['id', 'leave_request_id', 'day_status', 'is_half_day']);
            }])
            ->orderBy('start_date')
            ->get();

        if ($requests->isEmpty()) {
            return 0;
        }

        // Pre-load all credit records per year, keyed by month for O(1) lookup
        $years = $requests->pluck('credits_year')->unique()->all();
        $creditsByYear = [];
        foreach ($years as $year) {
            $creditsByYear[(int) $year] = LeaveCredit::forUser($user->id)
                ->forYear((int) $year)
                ->orderBy('month')
                ->get()
                ->keyBy('month');
        }

        $applied = 0;

        /** @var LeaveRequest $leaveRequest */
        foreach ($requests as $leaveRequest) {
            $year = (int) $leaveRequest->credits_year;
            $leaveMonth = (int) $leaveRequest->start_date->month;
            $effectiveDeduction = $this->getEffectiveCreditsDeducted($leaveRequest);
            $remaining = $effectiveDeduction;

            if ($remaining <= 0) {
                continue;
            }

            if (! isset($creditsByYear[$year])) {
                continue;
            }

            $credits = $creditsByYear[$year]; // Collection keyed by month

            // Credits accrue at the end of each month, so a leave taken on day D of
            // month L cannot use that month's credit yet — it uses the previous month's
            // (L-1) credit, which is the most recently accrued balance available.
            //
            // Example: SL on Feb 9  → deducts from Jan (Feb not yet accrued)
            //          VL on Mar 13 → deducts from Feb (Mar not yet accrued)
            //          SL on Apr 22 → deducts from Mar (Apr not yet accrued)
            //
            // Priority:
            //  1. Carryover (month 0)  — Jan/Feb/Mar for regular carryover,
            //     or any month for first-regularization carryover
            //  2. Previous month (L-1) — most recently accrued at time of leave
            //  3. Earlier months going backward (L-2, L-3 … 1)
            //  4. Leave's own month (L) — fallback; technically not yet accrued
            //  5. Later months going forward (L+1 … 12) — last resort
            $deductionOrder = [];

            $carryoverRecord = LeaveCreditCarryover::forUser($user->id)
                ->toYear($year)
                ->first();

            $carryoverExpirationDate = Carbon::create($year, 3, 31)->endOfDay();
            $canUseCarryover = false;

            if ($credits->has(0)) {
                if ($carryoverRecord) {
                    $canUseCarryover = ! $carryoverRecord->cash_converted
                        && ($carryoverRecord->is_first_regularization
                            || $leaveRequest->start_date->lte($carryoverExpirationDate));
                } else {
                    // Legacy fallback: if a month-0 row exists without a carryover record,
                    // preserve the historical Jan-Mar replay behavior.
                    $canUseCarryover = $leaveRequest->start_date->lte($carryoverExpirationDate);
                }
            }

            // 1. Carryover first when available for this leave date.
            if ($canUseCarryover && $credits->has(0)) {
                $deductionOrder[] = 0;
            }

            // 2. Previous month — most recently available credit at time of leave
            if ($leaveMonth >= 2 && $credits->has($leaveMonth - 1)) {
                $deductionOrder[] = $leaveMonth - 1;
            }

            // 3. Earlier months going backward (L-2 … 1)
            for ($m = $leaveMonth - 2; $m >= 1; $m--) {
                if ($credits->has($m)) {
                    $deductionOrder[] = $m;
                }
            }

            // 4. Leave's own month as fallback
            if ($credits->has($leaveMonth)) {
                $deductionOrder[] = $leaveMonth;
            }

            // 5. Future months as last resort
            for ($m = $leaveMonth + 1; $m <= 12; $m++) {
                if ($credits->has($m)) {
                    $deductionOrder[] = $m;
                }
            }

            foreach ($deductionOrder as $month) {
                if ($remaining <= 0) {
                    break;
                }

                $credit = $credits->get($month);
                $available = (float) $credit->credits_balance;
                $deduct = min($remaining, $available);

                if ($deduct > 0) {
                    $credit->credits_used = round((float) $credit->credits_used + $deduct, 4);
                    $credit->credits_balance = round((float) $credit->credits_balance - $deduct, 4);
                    $credit->save();
                    $remaining -= $deduct;
                }
            }

            if ((float) $leaveRequest->credits_deducted !== $effectiveDeduction) {
                $leaveRequest->update([
                    'credits_deducted' => $effectiveDeduction,
                    'credits_year' => $year,
                ]);
            }

            $applied++;
        }

        return $applied;
    }

    /**
     * Determine how many leave credits should be deducted when replaying history.
     *
     * Uses paid day statuses when available so recalculation reflects actual
     * approved day assignments, then falls back to stored credits_deducted.
     */
    public function getEffectiveCreditsDeducted(LeaveRequest $leaveRequest): float
    {
        if ($leaveRequest->relationLoaded('days') && $leaveRequest->days->isNotEmpty()) {
            $paidDays = 0.0;

            foreach ($leaveRequest->days as $day) {
                if (! $this->isPaidLeaveCreditDayStatus($leaveRequest, $day->day_status)) {
                    continue;
                }

                // SPL half-day support if historical rows exist in this stream.
                if ($day->day_status === LeaveRequestDay::STATUS_SPL_CREDITED && $day->is_half_day) {
                    $paidDays += 0.5;

                    continue;
                }

                $paidDays += 1.0;
            }

            return round($paidDays, 4);
        }

        return max(0.0, (float) ($leaveRequest->credits_deducted ?? 0));
    }

    /**
     * Determine if a day status consumes leave credits in this service context.
     */
    private function isPaidLeaveCreditDayStatus(LeaveRequest $leaveRequest, string $dayStatus): bool
    {
        return match ($leaveRequest->leave_type) {
            'SL' => $dayStatus === LeaveRequestDay::STATUS_SL_CREDITED,
            'VL' => $dayStatus === LeaveRequestDay::STATUS_VL_CREDITED,
            'LOA' => $dayStatus === LeaveRequestDay::STATUS_LOA_CREDITED,
            default => in_array($dayStatus, [
                LeaveRequestDay::STATUS_SL_CREDITED,
                LeaveRequestDay::STATUS_VL_CREDITED,
                LeaveRequestDay::STATUS_LOA_CREDITED,
                LeaveRequestDay::STATUS_SPL_CREDITED,
            ], true),
        };
    }

    /**
     * Log leave credit activity with standardized format.
     *
     * @param  string  $action  The action being performed
     * @param  User  $user  The user affected
     * @param  mixed  $subject  The model being acted upon (LeaveCredit, LeaveCreditCarryover, etc.)
     * @param  array  $properties  Additional properties to log
     * @param  User|null  $performedBy  The user performing the action (null for system)
     */
    protected function logActivity(
        string $action,
        User $user,
        $subject = null,
        array $properties = [],
        ?User $performedBy = null
    ): void {
        $activity = Activity::causedBy($performedBy)
            ->performedOn($subject ?? $user)
            ->useLog('leave-credits')
            ->event($action)
            ->withProperties(array_merge([
                'user_id' => $user->id,
                'user_name' => $user->name,
            ], $properties));

        $activity->log($this->getActivityDescription($action, $user, $properties));
    }

    /**
     * Generate human-readable activity description.
     */
    protected function getActivityDescription(string $action, User $user, array $properties): string
    {
        return match ($action) {
            'credit_accrued' => sprintf(
                'Leave credit accrued for %s: %.2f credits for %d-%02d',
                $user->name,
                $properties['credits_earned'] ?? 0,
                $properties['year'] ?? 0,
                $properties['month'] ?? 0
            ),
            'credits_deducted' => sprintf(
                'Leave credits deducted for %s: %.2f credits for leave request #%d',
                $user->name,
                $properties['credits_deducted'] ?? 0,
                $properties['leave_request_id'] ?? 0
            ),
            'credits_restored' => sprintf(
                'Leave credits restored for %s: %.2f credits from cancelled leave request #%d',
                $user->name,
                $properties['credits_restored'] ?? 0,
                $properties['leave_request_id'] ?? 0
            ),
            'year_end_carryover' => sprintf(
                'Year-end carryover for %s: %.2f credits from %d to %d (%.2f forfeited)',
                $user->name,
                $properties['carryover_credits'] ?? 0,
                $properties['from_year'] ?? 0,
                $properties['to_year'] ?? 0,
                $properties['forfeited_credits'] ?? 0
            ),
            'first_regularization_transfer' => sprintf(
                'First regularization transfer for %s: %.2f credits from %d to %d (no cap)',
                $user->name,
                $properties['credits_transferred'] ?? 0,
                $properties['hire_year'] ?? 0,
                $properties['regularization_year'] ?? 0
            ),
            'first_regularization_transfer_updated' => sprintf(
                'First regularization transfer updated for %s: %.2f credits from %d to %d (was %.2f)',
                $user->name,
                $properties['credits_transferred'] ?? 0,
                $properties['hire_year'] ?? 0,
                $properties['regularization_year'] ?? 0,
                $properties['previous_credits'] ?? 0
            ),
            'bulk_accrual' => sprintf(
                'Bulk credit accrual: %d users processed, %d credits created',
                $properties['users_processed'] ?? 0,
                $properties['credits_created'] ?? 0
            ),
            'credits_backfilled' => sprintf(
                'Credits backfilled for %s: %d credit records created',
                $user->name,
                $properties['records_created'] ?? 0
            ),
            'credits_recalculated' => sprintf(
                'Leave credits recalculated for %s: %s (deleted %d credits, %d carryovers)',
                $user->name,
                $properties['action'] ?? 'unknown',
                $properties['deleted_credits'] ?? 0,
                $properties['deleted_carryovers'] ?? 0
            ),
            'carryover_manually_adjusted' => sprintf(
                'Carryover manually adjusted for %s: %.2f → %.2f (%d). Reason: %s',
                $user->name,
                $properties['old_carryover'] ?? 0,
                $properties['new_carryover'] ?? 0,
                $properties['year'] ?? 0,
                $properties['reason'] ?? ''
            ),
            'credit_manually_adjusted' => sprintf(
                'Monthly credit manually adjusted for %s: %.2f → %.2f (%d-%02d). Reason: %s',
                $user->name,
                $properties['old_earned'] ?? 0,
                $properties['new_earned'] ?? 0,
                $properties['year'] ?? 0,
                $properties['month'] ?? 0,
                $properties['reason'] ?? ''
            ),
            default => "Leave credit action: {$action} for {$user->name}",
        };
    }

    /**
     * Update carryover credits for a user.
     *
     * Updates the LeaveCreditCarryover record and syncs the month=0 LeaveCredit.
     * If the new value is less than consumed, excess is redistributed via FIFO.
     *
     * @return array{old_value: float, new_value: float, excess_redistributed: float, unabsorbed: float}
     */
    public function updateCarryoverCredits(LeaveCreditCarryover $carryover, float $newCredits, string $reason, ?int $editorId = null): array
    {
        $oldCredits = (float) $carryover->carryover_credits;
        $year = $carryover->to_year;
        $userId = $carryover->user_id;

        // Get month=0 credit record to determine consumed
        $month0 = LeaveCredit::forUser($userId)->forYear($year)->where('month', 0)->first();
        $consumed = $month0 ? (float) $month0->credits_used : 0;

        // Update the carryover record
        $carryover->update([
            'carryover_credits' => $newCredits,
            'forfeited_credits' => max(0, (float) $carryover->credits_from_previous_year - $newCredits),
            'notes' => $reason,
        ]);

        // Handle month=0 LeaveCredit record
        $excessRedistributed = 0;
        $unabsorbed = 0;

        if ($month0) {
            if ($consumed > $newCredits) {
                // Consumed exceeds new value — set earned=new, used=new, balance=0 and redistribute excess
                $excess = $consumed - $newCredits;
                $month0->update([
                    'credits_earned' => $newCredits,
                    'credits_used' => $newCredits,
                    'credits_balance' => 0,
                ]);
                $unabsorbed = $this->redistributeExcessConsumption($userId, $year, $excess);
                $excessRedistributed = $excess - $unabsorbed;
            } else {
                // Normal update: earned=new, used stays, balance=new-used
                $month0->update([
                    'credits_earned' => $newCredits,
                    'credits_balance' => $newCredits - $consumed,
                ]);
            }
        } elseif ($newCredits > 0) {
            // Create month=0 record if it doesn't exist and new credits > 0
            LeaveCredit::create([
                'user_id' => $userId,
                'year' => $year,
                'month' => 0,
                'credits_earned' => $newCredits,
                'credits_used' => 0,
                'credits_balance' => $newCredits,
                'accrued_at' => "{$year}-01-01",
            ]);
        }

        // Log activity
        $user = User::find($userId);
        $editor = $editorId ? User::find($editorId) : null;
        $this->logActivity('carryover_manually_adjusted', $user, $carryover, [
            'old_carryover' => $oldCredits,
            'new_carryover' => $newCredits,
            'year' => $year,
            'reason' => $reason,
            'excess_redistributed' => $excessRedistributed,
            'unabsorbed' => $unabsorbed,
            'editor_id' => $editorId,
        ], $editor);

        return [
            'old_value' => $oldCredits,
            'new_value' => $newCredits,
            'excess_redistributed' => $excessRedistributed,
            'unabsorbed' => $unabsorbed,
        ];
    }

    /**
     * Redistribute excess consumption from carryover/monthly to other monthly records (FIFO).
     *
     * When a credit record is reduced below its consumed amount, the excess
     * must be absorbed by other monthly credit records.
     *
     * @return float Unabsorbed amount (0 = all redistributed)
     */
    public function redistributeExcessConsumption(int $userId, int $year, float $excess): float
    {
        $monthlies = LeaveCredit::forUser($userId)
            ->forYear($year)
            ->where('month', '>', 0)
            ->where('credits_balance', '>', 0)
            ->orderBy('month')
            ->get();

        $remaining = $excess;

        /** @var LeaveCredit $credit */
        foreach ($monthlies as $credit) {
            if ($remaining <= 0) {
                break;
            }

            $canAbsorb = (float) $credit->credits_balance;
            $absorb = min($canAbsorb, $remaining);

            $credit->update([
                'credits_used' => (float) $credit->credits_used + $absorb,
                'credits_balance' => (float) $credit->credits_balance - $absorb,
            ]);

            $remaining -= $absorb;
        }

        return round($remaining, 2);
    }

    /**
     * Update monthly credit earned amount.
     *
     * If new earned is less than used, excess is redistributed to other months.
     *
     * @return array{old_earned: float, new_earned: float, old_balance: float, new_balance: float, excess_redistributed: float, unabsorbed: float}
     */
    public function updateMonthlyCredit(LeaveCredit $credit, float $newEarned, string $reason, ?int $editorId = null): array
    {
        $oldEarned = (float) $credit->credits_earned;
        $used = (float) $credit->credits_used;
        $oldBalance = (float) $credit->credits_balance;

        $excessRedistributed = 0;
        $unabsorbed = 0;

        if ($used > $newEarned) {
            // Consumed exceeds new earned — redistribute excess to OTHER months
            $excess = $used - $newEarned;
            $credit->update([
                'credits_earned' => $newEarned,
                'credits_used' => $newEarned,
                'credits_balance' => 0,
            ]);
            $unabsorbed = $this->redistributeExcessConsumption($credit->user_id, $credit->year, $excess);
            $excessRedistributed = $excess - $unabsorbed;
        } else {
            $credit->update([
                'credits_earned' => $newEarned,
                'credits_balance' => $newEarned - $used,
            ]);
        }

        // Persist the admin's override so recalculate can re-apply it even after
        // activity logs have been purged (activitylog:clean runs every 60 days).
        LeaveCreditManualAdjustment::updateOrCreate(
            ['user_id' => $credit->user_id, 'year' => $credit->year, 'month' => $credit->month],
            ['adjusted_earned' => $newEarned, 'reason' => $reason, 'adjusted_by' => $editorId, 'adjusted_at' => now()]
        );

        // Log activity
        $user = User::find($credit->user_id);
        $editor = $editorId ? User::find($editorId) : null;
        $this->logActivity('credit_manually_adjusted', $user, $credit, [
            'old_earned' => $oldEarned,
            'new_earned' => $newEarned,
            'year' => $credit->year,
            'month' => $credit->month,
            'reason' => $reason,
            'excess_redistributed' => $excessRedistributed,
            'unabsorbed' => $unabsorbed,
            'editor_id' => $editorId,
        ], $editor);

        return [
            'old_earned' => $oldEarned,
            'new_earned' => $newEarned,
            'old_balance' => $oldBalance,
            'new_balance' => (float) $credit->fresh()->credits_balance,
            'excess_redistributed' => $excessRedistributed,
            'unabsorbed' => $unabsorbed,
        ];
    }

    /**
     * Get carryover edit information for the edit dialog.
     *
     * @return array{carryover_id: int|null, current_credits: float, credits_from_prev: float, consumed: float, forfeited: float, is_first_reg: bool, can_edit: bool}
     */
    public function getCarryoverEditInfo(int $userId, int $year): array
    {
        $carryover = LeaveCreditCarryover::forUser($userId)->toYear($year)->first();

        if (! $carryover) {
            return [
                'carryover_id' => null,
                'current_credits' => 0,
                'credits_from_prev' => 0,
                'consumed' => 0,
                'forfeited' => 0,
                'is_first_reg' => false,
                'can_edit' => false,
            ];
        }

        $month0 = LeaveCredit::forUser($userId)->forYear($year)->where('month', 0)->first();

        return [
            'carryover_id' => $carryover->id,
            'current_credits' => (float) $carryover->carryover_credits,
            'credits_from_prev' => (float) $carryover->credits_from_previous_year,
            'consumed' => $month0 ? (float) $month0->credits_used : 0,
            'forfeited' => (float) $carryover->forfeited_credits,
            'is_first_reg' => (bool) $carryover->is_first_regularization,
            'can_edit' => true,
        ];
    }

    /**
     * Get pending leave request info for a user in a specific year.
     *
     * Returns count, total credits, individual request details, the latest
     * start date, and future accrual amount between now and that date.
     * Future accrual helps determine if pending requests would still be
     * covered even after a credit reduction.
     */
    public function getPendingLeaveInfo(int $userId, int $year): array
    {
        $requests = LeaveRequest::where('user_id', $userId)
            ->where('status', 'pending')
            ->whereIn('leave_type', LeaveRequest::CREDITED_LEAVE_TYPES)
            ->whereYear('start_date', $year)
            ->select('id', 'leave_type', 'start_date', 'end_date', 'days_requested')
            ->orderBy('start_date')
            ->get();

        if ($requests->isEmpty()) {
            return [
                'pending_count' => 0,
                'pending_credits' => 0,
                'pending_requests' => [],
                'future_accrual' => 0,
            ];
        }

        $latestStartDate = $requests->max('start_date');
        $user = User::find($userId);

        // Calculate future accrual up to the latest pending leave date
        $futureAccrual = 0;
        if ($user) {
            $projected = $this->getProjectedBalance($user, Carbon::parse($latestStartDate), $year);
            $futureAccrual = $projected['future_accrual'];
        }

        return [
            'pending_count' => $requests->count(),
            'pending_credits' => (float) $requests->sum('days_requested'),
            'pending_requests' => $requests->map(fn ($r) => [
                'id' => $r->id,
                'leave_type' => $r->leave_type,
                'start_date' => $r->start_date->format('Y-m-d'),
                'end_date' => $r->end_date->format('Y-m-d'),
                'days_requested' => (float) $r->days_requested,
            ])->toArray(),
            'future_accrual' => $futureAccrual,
        ];
    }
}
