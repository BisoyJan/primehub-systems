<?php

namespace App\Models;

use App\Services\LeaveCreditService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class LeaveRequest extends Model
{
    use HasFactory, LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logAll()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    protected $fillable = [
        'user_id',
        'leave_type',
        'start_date',
        'end_date',
        'days_requested',
        'reason',
        'campaign_department',
        'medical_cert_submitted',
        'medical_cert_path',
        'sl_with_undertime',
        'status',
        'reviewed_by',
        'reviewed_at',
        'review_notes',
        'credits_deducted',
        'credits_year',
        'attendance_points_at_request',
        'auto_rejected',
        'auto_rejection_reason',
        // Dual approval fields
        'admin_approved_by',
        'admin_approved_at',
        'admin_review_notes',
        'hr_approved_by',
        'hr_approved_at',
        'hr_review_notes',
        // Team Lead approval fields (for Agent leave requests)
        'requires_tl_approval',
        'tl_approved_by',
        'tl_approved_at',
        'tl_review_notes',
        'tl_rejected',
        // Short notice override fields (Admin/Super Admin can bypass 2-week notice)
        'short_notice_override',
        'short_notice_override_by',
        'short_notice_override_at',
        // Date modification tracking (when approved leave dates are changed)
        'original_start_date',
        'original_end_date',
        'date_modified_by',
        'date_modified_at',
        'date_modification_reason',
        // Auto-cancellation fields (when employee reports to work during leave)
        'auto_cancelled',
        'auto_cancelled_reason',
        'auto_cancelled_at',
        // Cancellation tracking (for admin cancellation of approved leaves)
        'cancelled_by',
        'cancelled_at',
        'cancellation_reason',
        // Denial revert tracking (Super Admin reverting a denied request to pending)
        'reverted_by',
        'reverted_at',
        'revert_reason',
        'reverted_denial_by',
        'reverted_denial_notes',
        // Partial denial fields (when reviewer approves some dates but denies others)
        'has_partial_denial',
        'approved_days',
        'sl_credits_applied',
        'sl_no_credit_reason',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date:Y-m-d',
            'end_date' => 'date:Y-m-d',
            'days_requested' => 'decimal:2',
            'medical_cert_submitted' => 'boolean',
            'sl_with_undertime' => 'boolean',
            'reviewed_at' => 'datetime',
            'credits_deducted' => 'decimal:2',
            'credits_year' => 'integer',
            'attendance_points_at_request' => 'decimal:2',
            'auto_rejected' => 'boolean',
            'admin_approved_at' => 'datetime',
            'hr_approved_at' => 'datetime',
            'requires_tl_approval' => 'boolean',
            // Short notice override
            'short_notice_override' => 'boolean',
            'short_notice_override_at' => 'datetime',
            // Date modification tracking
            'original_start_date' => 'date:Y-m-d',
            'original_end_date' => 'date:Y-m-d',
            'date_modified_at' => 'datetime',
            // Auto-cancellation
            'auto_cancelled' => 'boolean',
            'auto_cancelled_at' => 'datetime',
            // Cancellation tracking
            'cancelled_at' => 'datetime',
            // Denial revert tracking
            'reverted_at' => 'datetime',
            'tl_approved_at' => 'datetime',
            'tl_rejected' => 'boolean',
            // Partial denial
            'has_partial_denial' => 'boolean',
            'approved_days' => 'decimal:2',
            'sl_credits_applied' => 'boolean',
        ];
    }

    /**
     * Leave types that deduct from leave credits.
     */
    const CREDITED_LEAVE_TYPES = ['VL', 'SL'];

    /**
     * Leave types that don't require credits.
     * BL = Bereavement Leave, ML = Maternity Leave
     */
    const NON_CREDITED_LEAVE_TYPES = ['BL', 'SPL', 'LOA', 'LDV', 'UPTO', 'ML', 'IW'];

    /**
     * Leave types that allow uploading supporting documents.
     */
    const DOCUMENT_UPLOAD_LEAVE_TYPES = ['VL', 'SL', 'BL', 'SPL', 'LOA', 'LDV', 'UPTO', 'ML', 'IW'];

    /**
     * Leave types flagged when a whole-day absence precedes the leave.
     */
    const ABSENCE_FLAG_LEAVE_TYPES = ['VL', 'UPTO'];

    /**
     * Request statuses that can carry the absence flag.
     */
    const ABSENCE_FLAG_STATUSES = ['pending', 'approved'];

    /**
     * Days before the leave start date in which a whole-day absence flags the request.
     */
    const ABSENCE_FLAG_WINDOW_DAYS = 30;

    /**
     * Get the user who submitted the leave request.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the user who reviewed the request.
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /**
     * Get the admin who approved the request.
     */
    public function adminApprover(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_approved_by');
    }

    /**
     * Get the HR who approved the request.
     */
    public function hrApprover(): BelongsTo
    {
        return $this->belongsTo(User::class, 'hr_approved_by');
    }

    /**
     * Get the Team Lead who approved the request.
     */
    public function tlApprover(): BelongsTo
    {
        return $this->belongsTo(User::class, 'tl_approved_by');
    }

    /**
     * Get the attendance records associated with this leave request.
     */
    public function attendances()
    {
        return $this->hasMany(Attendance::class);
    }

    /**
     * Get the user who overrode the short notice requirement.
     */
    public function shortNoticeOverrideBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'short_notice_override_by');
    }

    /**
     * Get the user who modified the leave dates.
     */
    public function dateModifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'date_modified_by');
    }

    /**
     * Get the user who cancelled the leave request.
     */
    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    /**
     * Alias for cancelledBy for frontend compatibility.
     */
    public function canceller(): BelongsTo
    {
        return $this->cancelledBy();
    }

    /**
     * Get the Super Admin who reverted the denial of this request.
     */
    public function reverter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reverted_by');
    }

    /**
     * Get the reviewer whose denial was reverted (snapshot of the undone denial).
     */
    public function previousDenier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reverted_denial_by');
    }

    /**
     * Alias for shortNoticeOverrideBy for frontend compatibility.
     */
    public function shortNoticeOverrider(): BelongsTo
    {
        return $this->shortNoticeOverrideBy();
    }

    /**
     * Get the denied dates for partial denial requests.
     */
    public function deniedDates()
    {
        return $this->hasMany(LeaveRequestDeniedDate::class);
    }

    /**
     * Get per-day status records for this leave request (SL per-day tracking).
     */
    public function days(): HasMany
    {
        return $this->hasMany(LeaveRequestDay::class);
    }

    /**
     * Delete per-day status rows dated outside the request's current period,
     * e.g. after its dates were shortened or moved.
     */
    public function pruneDaysOutsidePeriod(): void
    {
        $this->days()
            ->where(function ($query) {
                $query->whereDate('date', '<', $this->start_date)
                    ->orWhereDate('date', '>', $this->end_date);
            })
            ->delete();
    }

    /**
     * Get the uploaded supporting documents for this leave request.
     */
    public function documents(): HasMany
    {
        return $this->hasMany(LeaveRequestDocument::class);
    }

    /**
     * Check if this leave request has per-day status tracking.
     */
    public function hasPerDayStatuses(): bool
    {
        return $this->days()->where('day_status', '!=', LeaveRequestDay::STATUS_PENDING)->exists();
    }

    /**
     * Get count of SL Credited (paid) days.
     */
    public function getCreditedDaysCount(): int
    {
        return $this->days()->credited()->count();
    }

    /**
     * Get count of NCNS days.
     */
    public function getNcnsDaysCount(): int
    {
        return $this->days()->ncns()->count();
    }

    /**
     * Get count of Advised Absence (UPTO) days.
     */
    public function getAdvisedAbsenceDaysCount(): int
    {
        return $this->days()->advisedAbsence()->count();
    }

    /**
     * Check if this leave type requires leave credits (VL/SL).
     */
    public function requiresCredits(): bool
    {
        return in_array($this->leave_type, self::CREDITED_LEAVE_TYPES);
    }

    /**
     * Check if this leave type requires SPL credits.
     */
    public function requiresSplCredits(): bool
    {
        return $this->leave_type === 'SPL';
    }

    /**
     * Check if this leave type requires attendance points validation.
     */
    public function requiresAttendancePointsCheck(): bool
    {
        // Only VL requires ≤6 attendance points (BL is unpredictable like SL)
        return $this->leave_type === 'VL';
    }

    /**
     * Check if this leave type requires 2-week advance notice.
     */
    public function requiresTwoWeekNotice(): bool
    {
        // Only VL requires 2-week notice (SL/BL are unpredictable)
        return $this->leave_type === 'VL';
    }

    /**
     * Check if this leave type requires 30-day absence check.
     */
    public function requiresThirtyDayAbsenceCheck(): bool
    {
        // Only VL requires no absence in last 30 days (BL is unpredictable like SL)
        return $this->leave_type === 'VL';
    }

    /**
     * Scope to filter by status.
     */
    public function scopeByStatus($query, string $status)
    {
        return $query->where('status', $status);
    }

    /**
     * Scope to filter by leave type.
     */
    public function scopeByType($query, string $type)
    {
        return $query->where('leave_type', $type);
    }

    /**
     * Scope to filter by user.
     */
    public function scopeForUser($query, int $userId)
    {
        return $query->where('user_id', $userId);
    }

    /**
     * Scope for cross-year VL requests: filed in one year for leave that starts
     * in a later calendar year (e.g. filed Dec 2026 for Jan–Mar 2027).
     */
    public function scopeCrossYear($query)
    {
        return $query->where('leave_type', 'VL')
            ->whereRaw('YEAR(start_date) > COALESCE(credits_year, YEAR(created_at))');
    }

    /**
     * Scope for pending/approved VL and UPTO requests whose employee has a
     * non-expired whole-day absence in the window before the leave start date.
     */
    public function scopeWithAbsenceBeforeLeave($query)
    {
        return $query->whereIn('leave_requests.status', self::ABSENCE_FLAG_STATUSES)
            ->whereIn('leave_requests.leave_type', self::ABSENCE_FLAG_LEAVE_TYPES)
            ->whereExists(function ($absence) {
                $absence->selectRaw('1')
                    ->from('attendance_points')
                    ->whereColumn('attendance_points.user_id', 'leave_requests.user_id')
                    ->whereIn('attendance_points.point_type', LeaveCreditService::ABSENCE_POINT_TYPES)
                    ->where('attendance_points.is_expired', false)
                    ->whereColumn('attendance_points.shift_date', '<', 'leave_requests.start_date')
                    ->whereRaw(
                        'attendance_points.shift_date >= DATE_SUB(leave_requests.start_date, INTERVAL ? DAY)',
                        [self::ABSENCE_FLAG_WINDOW_DAYS]
                    );
            });
    }

    /**
     * Check if this request's status and leave type can carry the absence flag.
     */
    public function isAbsenceFlagEligible(): bool
    {
        return in_array($this->status, self::ABSENCE_FLAG_STATUSES, true)
            && in_array($this->leave_type, self::ABSENCE_FLAG_LEAVE_TYPES, true);
    }

    /**
     * Scope to filter by date range.
     */
    public function scopeDateRange($query, $startDate, $endDate)
    {
        return $query->whereBetween('start_date', [$startDate, $endDate])
            ->orWhereBetween('end_date', [$startDate, $endDate])
            ->orWhere(function ($q) use ($startDate, $endDate) {
                $q->where('start_date', '<=', $startDate)
                    ->where('end_date', '>=', $endDate);
            });
    }

    /**
     * Scope for pending requests.
     */
    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    /**
     * Scope for approved requests.
     */
    public function scopeApproved($query)
    {
        return $query->where('status', 'approved');
    }

    /**
     * Check if request is pending.
     */
    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    /**
     * Check if request is approved.
     */
    public function isApproved(): bool
    {
        return $this->status === 'approved';
    }

    /**
     * Check if request is denied.
     */
    public function isDenied(): bool
    {
        return $this->status === 'denied';
    }

    /**
     * Check if a previous denial of this request was reverted by Super Admin.
     */
    public function wasDenialReverted(): bool
    {
        return $this->reverted_at !== null;
    }

    /**
     * Check if request can be cancelled by the request owner.
     * Owners can cancel: pending (any date), partially approved (any date),
     * or fully approved leaves whose start_date has not yet passed.
     */
    public function canBeCancelled(): bool
    {
        return $this->isPending()
            || $this->isPartiallyApproved()
            || ($this->isApproved() && ! $this->has_partial_denial && $this->start_date && $this->start_date->startOfDay()->isFuture());
    }

    /**
     * Check if request is partially approved (approved with some dates denied).
     */
    public function isPartiallyApproved(): bool
    {
        return $this->isApproved() && $this->has_partial_denial === true;
    }

    /**
     * Check if admin has approved.
     */
    public function isAdminApproved(): bool
    {
        return $this->admin_approved_by !== null;
    }

    /**
     * Check if HR has approved.
     */
    public function isHrApproved(): bool
    {
        return $this->hr_approved_by !== null;
    }

    /**
     * Check if both Admin and HR have approved (fully approved).
     */
    public function isFullyApproved(): bool
    {
        return $this->isAdminApproved() && $this->isHrApproved();
    }

    /**
     * Check if request has partial approval (only one of Admin/HR approved).
     */
    public function hasPartialApproval(): bool
    {
        return ($this->isAdminApproved() || $this->isHrApproved()) && ! $this->isFullyApproved();
    }

    /**
     * Get the approval status text for display.
     */
    public function getApprovalStatusText(): string
    {
        if ($this->status !== 'pending') {
            return ucfirst($this->status);
        }

        // Check Team Lead approval first for agent requests
        if ($this->requires_tl_approval) {
            if ($this->tl_rejected) {
                return 'Rejected by Team Lead';
            }
            if (! $this->isTlApproved()) {
                return 'Pending Team Lead Approval';
            }
        }

        if ($this->isFullyApproved()) {
            return 'Fully Approved';
        }

        if ($this->isAdminApproved()) {
            return 'Pending HR Approval';
        }

        if ($this->isHrApproved()) {
            return 'Pending Admin Approval';
        }

        return 'Pending Both Approvals';
    }

    /**
     * Check if Team Lead has approved.
     */
    public function isTlApproved(): bool
    {
        return $this->tl_approved_by !== null;
    }

    /**
     * Check if Team Lead has rejected.
     */
    public function isTlRejected(): bool
    {
        return $this->tl_rejected === true;
    }

    /**
     * Check if this request requires Team Lead approval.
     */
    public function requiresTlApproval(): bool
    {
        return $this->requires_tl_approval === true;
    }

    /**
     * Check if request is ready for Admin/HR approval (TL approved or not required).
     */
    public function isReadyForAdminHrApproval(): bool
    {
        if (! $this->requiresTlApproval()) {
            return true;
        }

        return $this->isTlApproved() && ! $this->isTlRejected();
    }

    /**
     * Check if the request is fully approved including TL approval if required.
     */
    public function isCompletelyApproved(): bool
    {
        if ($this->requiresTlApproval() && ! $this->isTlApproved()) {
            return false;
        }

        return $this->isFullyApproved();
    }
}
