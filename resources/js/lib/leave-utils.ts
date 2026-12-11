import { format, parseISO, subDays } from 'date-fns';

// ─── Shared Interfaces ──────────────────────────────────────────────

export interface PendingRegularizationCredits {
    year: number;
    credits: number;
    months_accrued: number;
    regularization_date: string | null;
    is_pending: boolean;
}

export interface CreditsSummary {
    year: number;
    is_eligible: boolean;
    eligibility_date: string | null;
    monthly_rate: number;
    total_earned: number;
    total_used: number;
    balance: number;
    pending_credits: number;
    pending_regularization_credits?: PendingRegularizationCredits;
}

export interface AttendanceViolation {
    id: number;
    shift_date: string;
    point_type: string;
    points: number;
    violation_details: string;
    expires_at: string;
}

export interface ExistingLeaveRequest {
    id: number;
    leave_type: string;
    start_date: string;
    end_date: string;
    status: string;
    conflict_message: string;
}

export interface CampaignOption {
    name: string;
    allows_weekend_leave: boolean;
}

export interface CampaignConflict {
    id: number;
    user_name: string;
    leave_type: string;
    start_date: string;
    end_date: string;
    status: string;
    created_at: string;
    overlapping_dates: string[];
}

export interface DateSuggestion {
    start_date: string;
    end_date: string;
    conflicts: number;
    label: string;
}

// ─── Pure Date Helpers ──────────────────────────────────────────────

export function getLeaveDateConflict(
    requests: ExistingLeaveRequest[],
    start: string,
    end: string,
): string | undefined {
    if (!start || !end || end < start) return undefined;
    return requests.find(
        (leave) => start <= leave.end_date && end >= leave.start_date,
    )?.conflict_message;
}

/** Leave types flagged when a whole-day absence precedes the leave. */
export const ABSENCE_FLAG_LEAVE_TYPES = ['VL', 'UPTO'];

/** Days before the leave start date in which a whole-day absence flags the request. */
export const ABSENCE_FLAG_WINDOW_DAYS = 30;

/** Whole-day absence dates (yyyy-MM-dd) that fall inside the window before a leave start date. */
export function getAbsencesBeforeLeave(
    absenceDates: string[],
    startDate: string,
): string[] {
    if (!startDate) return [];
    const windowStart = format(
        subDays(parseISO(startDate), ABSENCE_FLAG_WINDOW_DAYS),
        'yyyy-MM-dd',
    );
    return absenceDates.filter(
        (date) => date >= windowStart && date < startDate,
    );
}

/** Check if a date string falls on a weekend (Saturday or Sunday) */
export function isWeekend(dateString: string): boolean {
    if (!dateString) return false;
    const date = parseISO(dateString);
    const day = date.getDay();
    return day === 0 || day === 6;
}

/** Get the full day name for a date string (e.g. "Saturday") */
export function getDayName(dateString: string): string {
    const date = parseISO(dateString);
    return date.toLocaleDateString('en-US', { weekday: 'long' });
}

/** Format decimal leave durations without rounding half days down. */
export function formatLeaveDays(
    value: number | string | null | undefined,
): string {
    const days = Number(value ?? 0);
    if (days === 0.5) return 'Half day';
    return `${days} ${days === 1 ? 'day' : 'days'}`;
}

/** Solo Parent Leave: minimum start date (2 weeks ago) */
export function getSplMinDate(): string {
    const date = new Date();
    date.setDate(date.getDate() - 14);
    return format(date, 'yyyy-MM-dd');
}

/** Solo Parent Leave: maximum end date (1 month ahead) */
export function getSplMaxEndDate(): string {
    const date = new Date();
    date.setMonth(date.getMonth() + 1);
    return format(date, 'yyyy-MM-dd');
}

/** Maternity Leave: maximum end date (1 year ahead) */
export function getMlMaxEndDate(): string {
    const date = new Date();
    date.setFullYear(date.getFullYear() + 1);
    return format(date, 'yyyy-MM-dd');
}

/** Vacation Leave: rolling max end date for a given filing year.
 *  A request filed during that year may extend through March 31 of the following year.
 *  Defaults to the current year when no filing year is supplied.
 */
export function getVlMaxEndDate(filingYear?: number): string {
    const year = filingYear ?? new Date().getFullYear();
    return format(new Date(year + 1, 2, 31), 'yyyy-MM-dd');
}

// ─── Credit Calculation Helpers ─────────────────────────────────────

/** Check if user will be eligible for leave credits by a given start date */
export function willBeEligibleByStartDate(
    startDate: string,
    isEligible: boolean,
    eligibilityDate: string | null,
): boolean {
    if (isEligible) return true;
    if (!startDate || !eligibilityDate) return false;
    const start = parseISO(startDate);
    const eligibility = parseISO(eligibilityDate);
    return start >= eligibility;
}

/** Calculate projected leave credit balance for a future date.
 *  When creditYear is provided, accrual is capped at December of that year because
 *  a request draws only from its filing-year credit pool (no next-year borrowing).
 */
export function getProjectedBalance(
    startDate: string,
    eligibilityDate: string | null,
    monthlyRate: number,
    pendingRegularization?: PendingRegularizationCredits,
    creditYear?: number,
): number {
    if (!startDate || !eligibilityDate) return 0;

    const start = parseISO(startDate);
    const eligibility = parseISO(eligibilityDate);

    if (start < eligibility) return 0;

    let projectedBalance = 0;
    if (pendingRegularization?.is_pending) {
        projectedBalance += pendingRegularization.credits;
    }

    const eligMonth = eligibility.getMonth();
    const eligYear = eligibility.getFullYear();
    let leaveMonth = start.getMonth();
    let leaveYear = start.getFullYear();

    if (creditYear !== undefined && leaveYear > creditYear) {
        leaveYear = creditYear;
        leaveMonth = 11;
    }

    const monthsOfCredits =
        (leaveYear - eligYear) * 12 + (leaveMonth - eligMonth);
    projectedBalance += Math.max(0, monthsOfCredits) * monthlyRate;

    return projectedBalance;
}

/** Calculate future credits that will accrue between now and the leave start date */
export function calculateFutureCredits(
    startDate: string,
    creditsSummary: CreditsSummary,
): number {
    if (!startDate) return 0;

    if (!creditsSummary.is_eligible && creditsSummary.eligibility_date) {
        const leaveStart = parseISO(startDate);
        const eligibilityDate = parseISO(creditsSummary.eligibility_date);
        if (leaveStart < eligibilityDate) return 0;
    } else if (!creditsSummary.is_eligible) {
        return 0;
    }

    const today = new Date();
    const leaveStart = parseISO(startDate);

    const currentMonth = today.getMonth();
    const currentYear = today.getFullYear();
    const leaveMonth = leaveStart.getMonth();
    const leaveYear = leaveStart.getFullYear();

    // A request draws from the filing-year credit pool, so only accruals that land
    // within the current year (through December) are available to it. Next-year
    // leaves filed this year cannot borrow next-year accrual.
    const effectiveYear = leaveYear > currentYear ? currentYear : leaveYear;
    const effectiveMonth = leaveYear > currentYear ? 11 : leaveMonth;

    let monthsToAccrue = 0;
    if (effectiveYear === currentYear && effectiveMonth > currentMonth) {
        monthsToAccrue = effectiveMonth - currentMonth;
    }

    return monthsToAccrue * creditsSummary.monthly_rate;
}

/** Count leave days between two date strings; weekends excluded unless includeWeekends is true */
export function countWorkingDays(
    startDate: string,
    endDate: string,
    includeWeekends: boolean = false,
): number {
    const start = parseISO(startDate);
    const end = parseISO(endDate);
    let workingDays = 0;
    const currentDate = new Date(start);

    while (currentDate <= end) {
        const dayOfWeek = currentDate.getDay();
        if (includeWeekends || (dayOfWeek >= 1 && dayOfWeek <= 5)) {
            workingDays++;
        }
        currentDate.setDate(currentDate.getDate() + 1);
    }

    return workingDays;
}
