<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\KnowledgeBaseRevision;
use App\Models\LeaveRequest;
use App\Models\Notification;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class NotificationService
{
    public function notifyKnowledgeBaseSubmission(KnowledgeBaseRevision $revision, User $actor): void
    {
        $permissions = app(PermissionService::class);
        $roles = array_values(array_filter(config('permissions.roles'), fn (string $role): bool => in_array('knowledge_base.approve', $permissions->getPermissionsForRole($role), true)));
        $ids = User::where('is_approved', true)->whereIn('role', $roles)->whereKeyNot($actor->id)->pluck('id')->all();
        $this->createForMultipleUsers($ids, 'system', 'Knowledge Base review requested', $revision->title, [
            'link' => route('knowledge-base.revisions.show', [$revision->article_id, $revision->id]),
        ]);
    }

    public function notifyKnowledgeBaseReview(KnowledgeBaseRevision $revision, User $actor, string $result): void
    {
        $ids = array_values(array_unique(array_filter([$revision->submitted_by, $revision->article->owner_id],
            fn (?int $id): bool => $id !== null && $id !== $actor->id)));
        $this->createForMultipleUsers($ids, 'system', 'Knowledge Base article '.$result, $revision->title, [
            'link' => route('knowledge-base.revisions.show', [$revision->article_id, $revision->id]),
        ]);
    }

    /**
     * Tell the readers a restricted article is addressed to that it is available to them.
     *
     * @param  array<int, int>  $userIds
     */
    public function notifyKnowledgeBaseAudience(KnowledgeBaseRevision $revision, array $userIds): void
    {
        $this->createForMultipleUsers(array_values(array_unique($userIds)), 'system', 'Knowledge Base article shared with you', $revision->title, [
            'link' => route('knowledge-base.show', $revision->article_id),
        ]);
    }

    /**
     * Check if a user has opted in to receive a specific notification type.
     */
    public function shouldNotify(User|int $user, string $type): bool
    {
        $userModel = $user instanceof User ? $user : User::find($user);

        if (! $userModel) {
            return false;
        }

        $preferences = $userModel->notification_preferences;

        // If no preferences set, default to receiving all notifications
        if (empty($preferences)) {
            return true;
        }

        return $preferences[$type] ?? true;
    }

    /**
     * Create a notification for a user.
     */
    public function create(User|int $user, string $type, string $title, string $message, ?array $data = null): ?Notification
    {
        $userId = $user instanceof User ? $user->id : $user;

        // Check user preferences before creating notification
        if (! $this->shouldNotify($user, $type)) {
            return null;
        }

        try {
            return Notification::create([
                'user_id' => $userId,
                'type' => $type,
                'title' => $title,
                'message' => $message,
                'data' => $data,
            ]);
        } catch (\Exception $e) {
            Log::error('NotificationService::create failed', [
                'user_id' => $userId,
                'type' => $type,
                'title' => $title,
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    /**
     * Create notifications for multiple users within a database transaction.
     */
    public function createForMultipleUsers(array $userIds, string $type, string $title, string $message, ?array $data = null): void
    {
        if (empty($userIds)) {
            return;
        }

        DB::transaction(function () use ($userIds, $type, $title, $message, $data) {
            foreach ($userIds as $userId) {
                $this->create($userId, $type, $title, $message, $data);
            }
        });
    }

    /**
     * Notify about maintenance due.
     */
    public function notifyMaintenanceDue(User|int $user, string $stationName, string $dueDate): ?Notification
    {
        return $this->create(
            $user,
            'maintenance_due',
            'Maintenance Due',
            "Station {$stationName} is due for maintenance on {$dueDate}.",
            ['station' => $stationName, 'due_date' => $dueDate]
        );
    }

    /**
     * Notify about new leave request.
     */
    public function notifyLeaveRequest(User|int $user, string $requesterName, string $leaveType, int $requestId): ?Notification
    {
        return $this->create(
            $user,
            'leave_request',
            'New Leave Request',
            "{$requesterName} has submitted a {$leaveType} request for your review.",
            ['requester' => $requesterName, 'type' => $leaveType, 'request_id' => $requestId]
        );
    }

    /**
     * Notify about leave request status change.
     */
    public function notifyLeaveRequestStatusChange(User|int $user, string $status, string $leaveType, int $requestId): ?Notification
    {
        $statusText = ucfirst($status);

        return $this->create(
            $user,
            'leave_request',
            "Leave Request {$statusText}",
            "Your {$leaveType} request has been {$status}.",
            [
                'status' => $status,
                'type' => $leaveType,
                'request_id' => $requestId,
                'link' => route('leave-requests.show', $requestId),
            ]
        );
    }

    /**
     * Notify about new IT concern.
     */
    public function notifyItConcern(User|int $user, string $stationName, string $category, int $concernId): ?Notification
    {
        return $this->create(
            $user,
            'it_concern',
            'New IT Concern',
            "A new {$category} issue has been reported for {$stationName}.",
            ['station' => $stationName, 'category' => $category, 'concern_id' => $concernId]
        );
    }

    /**
     * Notify about IT concern status change.
     */
    public function notifyItConcernStatusChange(User|int $user, string $status, string $stationName, int $concernId): ?Notification
    {
        $statusText = ucfirst(str_replace('_', ' ', $status));

        return $this->create(
            $user,
            'it_concern',
            "IT Concern {$statusText}",
            "Your IT concern for {$stationName} has been marked as {$statusText}.",
            ['status' => $status, 'station' => $stationName, 'concern_id' => $concernId]
        );
    }

    /**
     * Notify about new medication request.
     */
    public function notifyMedicationRequest(User|int $user, string $requesterName, int $requestId): ?Notification
    {
        return $this->create(
            $user,
            'medication_request',
            'New Medication Request',
            "{$requesterName} has submitted a medication request for review.",
            ['requester' => $requesterName, 'request_id' => $requestId]
        );
    }

    /**
     * Notify about PC assignment.
     */
    public function notifyPcAssignment(User|int $user, string $pcNumber, string $stationName): ?Notification
    {
        return $this->create(
            $user,
            'pc_assignment',
            'PC Assignment',
            "PC {$pcNumber} has been assigned to station {$stationName}.",
            ['pc' => $pcNumber, 'station' => $stationName]
        );
    }

    /**
     * Notify about system message.
     */
    public function notifySystemMessage(User|int $user, string $title, string $message, ?array $data = null): ?Notification
    {
        return $this->create(
            $user,
            'system',
            $title,
            $message,
            $data
        );
    }

    /**
     * Send system message to all users.
     */
    public function notifyAllUsers(string $title, string $message, ?array $data = null, string $type = 'system'): void
    {
        $userIds = User::where('is_approved', true)->pluck('id')->toArray();
        $this->createForMultipleUsers($userIds, $type, $title, $message, $data);
    }

    /**
     * Send notification to users with specific role.
     */
    public function notifyUsersByRole(string $role, string $type, string $title, string $message, ?array $data = null): void
    {
        $userIds = User::where('role', $role)->where('is_approved', true)->pluck('id')->toArray();
        $this->createForMultipleUsers($userIds, $type, $title, $message, $data);
    }

    /**
     * Send notification to users with specific role, excluding a specific user.
     *
     * @return int Number of users notified.
     */
    public function notifyUsersByRoleExcluding(string $role, string $type, string $title, string $message, ?array $data = null, ?int $excludeUserId = null): int
    {
        $query = User::where('role', $role)->where('is_approved', true);

        if ($excludeUserId) {
            $query->where('id', '!=', $excludeUserId);
        }

        $userIds = $query->pluck('id')->toArray();
        $this->createForMultipleUsers($userIds, $type, $title, $message, $data);

        return count($userIds);
    }

    /**
     * Send notification to users with specific role in a specific campaign, excluding a specific user.
     *
     * @return int Number of users notified.
     */
    public function notifyUsersByRoleAndCampaign(string $role, int $campaignId, string $type, string $title, string $message, ?array $data = null, ?int $excludeUserId = null): int
    {
        $query = User::where('role', $role)
            ->where('is_approved', true);

        // Team Leads are assigned to campaigns via the `campaign_user` pivot
        // (User::campaigns()), not via employee_schedules like other roles.
        if ($role === 'Team Lead') {
            $query->whereHas('campaigns', function ($q) use ($campaignId) {
                $q->where('campaigns.id', $campaignId);
            });
        } else {
            $query->whereHas('activeSchedule', function ($q) use ($campaignId) {
                $q->where('campaign_id', $campaignId);
            });
        }

        if ($excludeUserId) {
            $query->where('id', '!=', $excludeUserId);
        }

        $userIds = $query->pluck('id')->toArray();
        $this->createForMultipleUsers($userIds, $type, $title, $message, $data);

        return count($userIds);
    }

    /**
     * Notify about attendance status.
     */
    public function notifyAttendanceStatus(User|int $user, string $status, string $date, ?float $points = null): ?Notification
    {
        $statusText = ucfirst(str_replace('_', ' ', $status));
        $message = "Your attendance for {$date} has been verified as {$statusText}.";

        if ($points !== null && $points > 0) {
            $message .= " You have incurred {$points} attendance point(s).";
        }

        return $this->create(
            $user,
            'attendance_status',
            'Attendance Verified',
            $message,
            [
                'status' => $status,
                'date' => $date,
                'points' => $points,
                'link' => route('attendance-points.show', $user instanceof User ? $user->id : $user),
            ]
        );
    }

    /**
     * Notify about manual attendance point entry.
     */
    public function notifyManualAttendancePoint(User|int $user, string $pointType, string $date, float $points): ?Notification
    {
        // Format point type for display
        $typeText = match ($pointType) {
            'whole_day_absence' => 'Whole Day Absence',
            'half_day_absence' => 'Half-Day Absence',
            'tardy' => 'Tardy',
            'undertime' => 'Undertime',
            'undertime_more_than_hour' => 'Undertime (>1 Hour)',
            default => ucfirst(str_replace('_', ' ', $pointType))
        };

        $message = "A manual attendance point has been recorded for {$date}.";
        $message .= " Violation Type: {$typeText}.";
        $message .= " Points: {$points}.";

        return $this->create(
            $user,
            'attendance_status',
            'Manual Attendance Point Added',
            $message,
            [
                'point_type' => $pointType,
                'date' => $date,
                'points' => $points,
                'is_manual' => true,
                'link' => route('attendance-points.show', $user instanceof User ? $user->id : $user),
            ]
        );
    }

    /**
     * Notify about attendance point expiration (SRO or GBRO).
     */
    public function notifyAttendancePointExpired(User|int $user, string $pointType, string $shiftDate, float $points, string $expirationType): ?Notification
    {
        // Format point type for display
        $typeText = match ($pointType) {
            'whole_day_absence' => 'Whole Day Absence',
            'half_day_absence' => 'Half-Day Absence',
            'tardy' => 'Tardy',
            'undertime' => 'Undertime',
            'undertime_more_than_hour' => 'Undertime (>1 Hour)',
            default => ucfirst(str_replace('_', ' ', $pointType))
        };

        // Format expiration type
        $expirationText = match ($expirationType) {
            'gbro' => 'Good Behavior Roll Off (GBRO)',
            'sro' => 'Standard Roll Off (SRO)',
            default => 'expiration'
        };

        $title = 'Attendance Point Expired';
        $message = "Your {$typeText} violation from {$shiftDate} ({$points} pts) has expired via {$expirationText}.";

        if ($expirationType === 'gbro') {
            $message .= ' Congratulations on maintaining good attendance!';
        }

        return $this->create(
            $user,
            'attendance_status',
            $title,
            $message,
            [
                'point_type' => $pointType,
                'shift_date' => $shiftDate,
                'points' => $points,
                'expiration_type' => $expirationType,
                'link' => route('attendance-points.show', $user instanceof User ? $user->id : $user),
            ]
        );
    }

    /**
     * Notify IT roles about a new IT concern.
     */
    public function notifyItRolesAboutNewConcern(string $stationNumber, string $siteName, string $agentName, string $category, string $priority, string $description, int $concernId): void
    {
        $title = 'New IT Concern Reported';
        $message = "{$agentName} reported a {$priority} priority {$category} issue at {$siteName} - Station {$stationNumber}.";

        $data = [
            'station_number' => $stationNumber,
            'site_name' => $siteName,
            'agent_name' => $agentName,
            'category' => $category,
            'priority' => $priority,
            'description' => $description,
            'concern_id' => $concernId,
            'link' => route('it-concerns.show', $concernId),
        ];

        $this->notifyUsersByRole('IT', 'it_concern', $title, $message, $data);
        // Also notify Super Admin
        $this->notifyUsersByRole('Super Admin', 'it_concern', $title, $message, $data);
    }

    /**
     * Notify IT roles about an IT concern update by agent.
     */
    public function notifyItRolesAboutConcernUpdate(string $stationNumber, string $siteName, string $agentName, int $concernId): void
    {
        $title = 'IT Concern Updated';
        $message = "{$agentName} updated the IT concern for Station {$stationNumber} at {$siteName}.";

        $data = [
            'station_number' => $stationNumber,
            'site_name' => $siteName,
            'agent_name' => $agentName,
            'concern_id' => $concernId,
            'link' => route('it-concerns.show', $concernId),
        ];

        $this->notifyUsersByRole('IT', 'it_concern', $title, $message, $data);
        $this->notifyUsersByRole('Super Admin', 'it_concern', $title, $message, $data);
    }

    /**
     * Notify IT roles about an IT concern cancellation by agent.
     */
    public function notifyItRolesAboutConcernCancellation(string $stationNumber, string $siteName, string $agentName, int $concernId): void
    {
        $title = 'IT Concern Cancelled';
        $message = "{$agentName} cancelled their IT concern for Station {$stationNumber} at {$siteName}.";

        $data = [
            'station_number' => $stationNumber,
            'site_name' => $siteName,
            'agent_name' => $agentName,
            'concern_id' => $concernId,
            'link' => route('it-concerns.show', $concernId),
        ];

        $this->notifyUsersByRole('IT', 'it_concern', $title, $message, $data);
        $this->notifyUsersByRole('Super Admin', 'it_concern', $title, $message, $data);
    }

    /**
     * Notify HR roles about a new leave request.
     */
    public function notifyHrRolesAboutNewLeaveRequest(string $requesterName, string $leaveType, string $startDate, string $endDate, int $requestId): void
    {
        $title = 'New Leave Request';
        $message = "{$requesterName} has submitted a {$leaveType} request from {$startDate} to {$endDate}.";

        $data = [
            'requester' => $requesterName,
            'type' => $leaveType,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'request_id' => $requestId,
            'link' => route('leave-requests.show', $requestId),
        ];

        $this->notifyUsersByRole('HR', 'leave_request', $title, $message, $data);
        $this->notifyUsersByRole('Admin', 'leave_request', $title, $message, $data);
        $this->notifyUsersByRole('Super Admin', 'leave_request', $title, $message, $data);
    }

    /**
     * Notify HR roles about a leave request cancellation.
     */
    public function notifyHrRolesAboutLeaveCancellation(string $requesterName, string $leaveType, string $startDate, string $endDate): void
    {
        $title = 'Leave Request Cancelled';
        $message = "{$requesterName} has cancelled their {$leaveType} request from {$startDate} to {$endDate}.";

        $data = [
            'requester' => $requesterName,
            'type' => $leaveType,
            'start_date' => $startDate,
            'end_date' => $endDate,
        ];

        $this->notifyUsersByRole('HR', 'leave_request', $title, $message, $data);
        $this->notifyUsersByRole('Admin', 'leave_request', $title, $message, $data);
        $this->notifyUsersByRole('Super Admin', 'leave_request', $title, $message, $data);
    }

    /**
     * Notify HR roles that a pending leave request changed after they approved it,
     * so their approval was reset and it needs to be reviewed again.
     */
    public function notifyHrRolesAboutLeaveRequestChange(string $requesterName, string $leaveType, string $startDate, string $endDate, int $requestId): void
    {
        $title = 'Leave Request Changed - Re-approval Needed';
        $message = "{$requesterName}'s pending {$leaveType} request was changed to {$startDate} to {$endDate}. Earlier HR/Admin approval was reset; please review it again.";

        $data = [
            'requester' => $requesterName,
            'type' => $leaveType,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'request_id' => $requestId,
            'link' => route('leave-requests.show', $requestId),
        ];

        $this->notifyUsersByRole('HR', 'leave_request', $title, $message, $data);
        $this->notifyUsersByRole('Admin', 'leave_request', $title, $message, $data);
        $this->notifyUsersByRole('Super Admin', 'leave_request', $title, $message, $data);
    }

    /**
     * Notify Admin roles that HR has approved a leave request (pending Admin approval).
     */
    public function notifyAdminAboutHrApproval(string $requesterName, string $leaveType, string $hrApproverName, int $requestId): void
    {
        $title = 'Leave Request - HR Approved';
        $message = "{$hrApproverName} (HR) has approved {$requesterName}'s {$leaveType} request. Awaiting your approval.";

        $data = [
            'requester' => $requesterName,
            'type' => $leaveType,
            'hr_approver' => $hrApproverName,
            'request_id' => $requestId,
            'link' => route('leave-requests.show', $requestId),
        ];

        $this->notifyUsersByRole('Admin', 'leave_request', $title, $message, $data);
        $this->notifyUsersByRole('Super Admin', 'leave_request', $title, $message, $data);
    }

    /**
     * Notify HR roles that Admin has approved a leave request (pending HR approval).
     */
    public function notifyHrAboutAdminApproval(string $requesterName, string $leaveType, string $adminApproverName, int $requestId): void
    {
        $title = 'Leave Request - Admin Approved';
        $message = "{$adminApproverName} (Admin) has approved {$requesterName}'s {$leaveType} request. Awaiting your approval.";

        $data = [
            'requester' => $requesterName,
            'type' => $leaveType,
            'admin_approver' => $adminApproverName,
            'request_id' => $requestId,
            'link' => route('leave-requests.show', $requestId),
        ];

        $this->notifyUsersByRole('HR', 'leave_request', $title, $message, $data);
    }

    /**
     * Notify the employee that their leave request has been fully approved (by both Admin and HR).
     */
    public function notifyLeaveRequestFullyApproved(int $userId, string $leaveType, int $requestId): ?Notification
    {
        return $this->create(
            $userId,
            'leave_request',
            'Leave Request Fully Approved',
            "Your {$leaveType} request has been approved by both Admin and HR.",
            [
                'status' => 'approved',
                'type' => $leaveType,
                'request_id' => $requestId,
                'link' => route('leave-requests.show', $requestId),
            ]
        );
    }

    /**
     * Notify the employee that their VL request was submitted with insufficient credits.
     * Informational only — the request is still pending, but some days may become UPTO.
     */
    public function notifyLeaveRequestInsufficientVlCredits(int $userId, float $daysRequested, int $requestId): ?Notification
    {
        return $this->create(
            $userId,
            'leave_request',
            'VL Request — Insufficient Credits',
            "Your VL request for {$daysRequested} day(s) was submitted. Note: You have insufficient VL credits. Some days may be converted to UPTO (Unpaid Time Off) upon approval.",
            [
                'status' => 'pending',
                'type' => 'VL',
                'days_requested' => $daysRequested,
                'request_id' => $requestId,
                'link' => route('leave-requests.show', $requestId),
            ]
        );
    }

    /**
     * Notify the employee that their leave request was approved with UPTO conversion.
     * Some days used credits, while remaining days were converted to UPTO (unpaid).
     */
    public function notifyLeaveRequestApprovedWithUptoConversion(int $userId, string $leaveType, int $creditedDays, int $uptoDays, int $totalDays, int $requestId): ?Notification
    {
        return $this->create(
            $userId,
            'leave_request',
            'Leave Approved — Partial UPTO Conversion',
            "Your {$leaveType} request was approved. {$creditedDays} of {$totalDays} day(s) used {$leaveType} credits; {$uptoDays} day(s) were converted to UPTO (Unpaid Time Off).",
            [
                'status' => 'approved',
                'type' => $leaveType,
                'credited_days' => $creditedDays,
                'upto_days' => $uptoDays,
                'total_days' => $totalDays,
                'request_id' => $requestId,
                'link' => route('leave-requests.show', $requestId),
            ]
        );
    }

    /**
     * Notify Team Lead about a new leave request from their campaign agent.
     */
    public function notifyTeamLeadAboutNewLeaveRequest(int $teamLeadId, string $agentName, string $leaveType, string $startDate, string $endDate, int $requestId): ?Notification
    {
        return $this->create(
            $teamLeadId,
            'leave_request',
            'New Leave Request - Requires Your Approval',
            "{$agentName} from your campaign has submitted a {$leaveType} request from {$startDate} to {$endDate}. Please review and approve.",
            [
                'agent_name' => $agentName,
                'type' => $leaveType,
                'start_date' => $startDate,
                'end_date' => $endDate,
                'request_id' => $requestId,
                'requires_tl_approval' => true,
                'link' => route('leave-requests.show', $requestId),
            ]
        );
    }

    /**
     * Notify agent that their leave request has been approved by Team Lead.
     */
    public function notifyAgentAboutTLApproval(int $userId, string $leaveType, string $teamLeadName, int $requestId): ?Notification
    {
        return $this->create(
            $userId,
            'leave_request',
            'Leave Request Approved by Team Lead',
            "Your {$leaveType} request has been approved by {$teamLeadName}. It is now pending Admin/HR approval.",
            [
                'status' => 'tl_approved',
                'type' => $leaveType,
                'team_lead' => $teamLeadName,
                'request_id' => $requestId,
                'link' => route('leave-requests.show', $requestId),
            ]
        );
    }

    /**
     * Notify agent that their leave request has been rejected by Team Lead.
     */
    public function notifyAgentAboutTLRejection(int $userId, string $leaveType, string $teamLeadName, int $requestId): ?Notification
    {
        return $this->create(
            $userId,
            'leave_request',
            'Leave Request Rejected by Team Lead',
            "Your {$leaveType} request has been rejected by {$teamLeadName}.",
            [
                'status' => 'tl_rejected',
                'type' => $leaveType,
                'team_lead' => $teamLeadName,
                'request_id' => $requestId,
                'link' => route('leave-requests.show', $requestId),
            ]
        );
    }

    /**
     * Notify employee that Super Admin reverted the denial of their leave request.
     */
    public function notifyLeaveRequestDenialReverted(int $userId, string $leaveType, string $revertedByName, int $requestId): ?Notification
    {
        return $this->create(
            $userId,
            'leave_request',
            'Leave Request Denial Reverted',
            "The denial of your {$leaveType} request has been reverted by {$revertedByName}. It is now pending review again.",
            [
                'status' => 'denial_reverted',
                'type' => $leaveType,
                'reverted_by' => $revertedByName,
                'request_id' => $requestId,
                'link' => route('leave-requests.show', $requestId),
            ]
        );
    }

    /**
     * Notify the original reviewer (TL/HR/Admin) that their denial was reverted by Super Admin.
     */
    public function notifyReviewerAboutDenialRevert(int $reviewerId, string $employeeName, string $leaveType, string $revertedByName, int $requestId): ?Notification
    {
        return $this->create(
            $reviewerId,
            'leave_request',
            'Leave Denial Reverted by Super Admin',
            "{$revertedByName} reverted your denial of {$employeeName}'s {$leaveType} request. It is pending review again.",
            [
                'status' => 'denial_reverted',
                'type' => $leaveType,
                'employee' => $employeeName,
                'reverted_by' => $revertedByName,
                'request_id' => $requestId,
                'link' => route('leave-requests.show', $requestId),
            ]
        );
    }

    /**
     * Notify Admin/HR that Team Lead has approved an agent's leave request.
     */
    public function notifyAdminHrAboutTLApproval(string $agentName, string $leaveType, string $teamLeadName, int $requestId): void
    {
        $title = 'Leave Request - Team Lead Approved';
        $message = "{$teamLeadName} (Team Lead) has approved {$agentName}'s {$leaveType} request. Awaiting your approval.";

        $data = [
            'agent_name' => $agentName,
            'type' => $leaveType,
            'team_lead' => $teamLeadName,
            'request_id' => $requestId,
            'link' => route('leave-requests.show', $requestId),
        ];

        $this->notifyUsersByRole('Admin', 'leave_request', $title, $message, $data);
        $this->notifyUsersByRole('Super Admin', 'leave_request', $title, $message, $data);
        $this->notifyUsersByRole('HR', 'leave_request', $title, $message, $data);
    }

    /**
     * Notify relevant roles about a new medication request.
     *
     * For agents: Team Lead notification is scoped to the agent's campaign.
     *   - If no Team Lead exists in the campaign, Super Admin is already notified globally.
     *   - If the agent has no active campaign, all Team Leads are notified (fallback).
     * For non-agent roles: Team Lead notification is skipped entirely.
     * HR, Admin, and Super Admin are always notified globally (excluding the requester).
     */
    public function notifyHrRolesAboutNewMedicationRequest(
        string $requesterName,
        string $medicationType,
        int $requestId,
        int $requestingUserId = 0,
        string $requesterRole = 'Agent',
        ?int $campaignId = null,
    ): void {
        $title = 'New Medication Request';
        $message = "{$requesterName} has requested {$medicationType}.";

        $data = [
            'requester' => $requesterName,
            'medication_type' => $medicationType,
            'request_id' => $requestId,
            'link' => route('medication-requests.show', $requestId),
        ];

        $excludeId = $requestingUserId ?: null;

        // Team Lead notification logic
        if ($requesterRole === 'Agent') {
            if ($campaignId) {
                // Scope Team Lead notification to the requester's campaign
                $this->notifyUsersByRoleAndCampaign('Team Lead', $campaignId, 'medication_request', $title, $message, $data, $excludeId);
            } else {
                // No active campaign — fallback to notifying all Team Leads
                $this->notifyUsersByRoleExcluding('Team Lead', 'medication_request', $title, $message, $data, $excludeId);
            }
        }
        // Non-agent roles: skip Team Lead notification entirely

        // Always notify HR, Admin, and Super Admin globally (excluding the requester)
        $this->notifyUsersByRoleExcluding('HR', 'medication_request', $title, $message, $data, $excludeId);
        $this->notifyUsersByRoleExcluding('Admin', 'medication_request', $title, $message, $data, $excludeId);
        $this->notifyUsersByRoleExcluding('Super Admin', 'medication_request', $title, $message, $data, $excludeId);
    }

    /**
     * Notify about medication request status change.
     */
    public function notifyMedicationRequestStatusChange(User|int $user, string $status, string $medicationType, int $requestId): ?Notification
    {
        $statusText = ucfirst($status);

        return $this->create(
            $user,
            'medication_request',
            "Medication Request {$statusText}",
            "Your request for {$medicationType} has been {$status}.",
            [
                'status' => $status,
                'medication_type' => $medicationType,
                'request_id' => $requestId,
                'link' => route('medication-requests.show', $requestId),
            ]
        );
    }

    /**
     * Notify HR roles about a medication request cancellation.
     */
    public function notifyHrRolesAboutMedicationRequestCancellation(string $requesterName, string $medicationType): void
    {
        $title = 'Medication Request Cancelled';
        $message = "{$requesterName} has cancelled their request for {$medicationType}.";

        $data = [
            'requester' => $requesterName,
            'medication_type' => $medicationType,
        ];

        $this->notifyUsersByRole('HR', 'medication_request', $title, $message, $data);
        $this->notifyUsersByRole('Admin', 'medication_request', $title, $message, $data);
        $this->notifyUsersByRole('Super Admin', 'medication_request', $title, $message, $data);
    }

    /**
     * Notify admin roles about an account deletion request.
     */
    public function notifyAccountDeletionRequest(string $accountName, string $deletedByName, int $accountId): void
    {
        $title = 'Account Deletion Request';
        $message = "{$deletedByName} has marked the account '{$accountName}' for deletion. Please review and confirm.";

        $data = [
            'account_name' => $accountName,
            'deleted_by' => $deletedByName,
            'account_id' => $accountId,
            'link' => route('accounts.index', ['status' => 'pending_deletion']),
        ];

        $this->notifyUsersByRole('Super Admin', 'account_deletion', $title, $message, $data);
        $this->notifyUsersByRole('Admin', 'account_deletion', $title, $message, $data);
        $this->notifyUsersByRole('IT', 'account_deletion', $title, $message, $data);
    }

    /**
     * Notify admin roles about an account reactivation.
     */
    public function notifyAccountReactivated(string $accountName, int $accountId): void
    {
        $title = 'Account Reactivated';
        $message = "The account '{$accountName}' has been reactivated by the user.";

        $data = [
            'account_name' => $accountName,
            'account_id' => $accountId,
            'link' => route('accounts.index'),
        ];

        $this->notifyUsersByRole('Super Admin', 'account_reactivation', $title, $message, $data);
        $this->notifyUsersByRole('Admin', 'account_reactivation', $title, $message, $data);
        $this->notifyUsersByRole('IT', 'account_reactivation', $title, $message, $data);
    }

    /**
     * Notify a user that their account has been restored by an admin.
     */
    public function notifyAccountRestored(User|int $user): ?Notification
    {
        return $this->create(
            $user,
            'account_restored',
            'Account Restored',
            'Your account has been restored by an administrator. You can now continue using the system.',
            null
        );
    }

    /**
     * Notify user that their approved leave request dates have been modified by admin.
     */
    public function notifyLeaveRequestDateChanged(
        User|int $user,
        string $leaveType,
        string $originalStartDate,
        string $originalEndDate,
        string $newStartDate,
        string $newEndDate,
        string $modifiedByName,
        string $reason,
        int $requestId
    ): Notification {
        return $this->create(
            $user,
            'leave_request',
            'Leave Request Dates Modified',
            "Your approved {$leaveType} leave has been modified by {$modifiedByName}. Original dates: {$originalStartDate} to {$originalEndDate}. New dates: {$newStartDate} to {$newEndDate}. Reason: {$reason}",
            [
                'leave_type' => $leaveType,
                'original_start_date' => $originalStartDate,
                'original_end_date' => $originalEndDate,
                'new_start_date' => $newStartDate,
                'new_end_date' => $newEndDate,
                'modified_by' => $modifiedByName,
                'reason' => $reason,
                'request_id' => $requestId,
                'link' => route('leave-requests.show', $requestId),
            ]
        );
    }

    /**
     * Notify user that their approved leave request has been cancelled by admin.
     */
    public function notifyLeaveRequestCancelledByAdmin(
        User|int $user,
        string $leaveType,
        string $startDate,
        string $endDate,
        string $cancelledByName,
        string $reason,
        int $requestId
    ): Notification {
        return $this->create(
            $user,
            'leave_request',
            'Approved Leave Request Cancelled',
            "Your approved {$leaveType} leave ({$startDate} to {$endDate}) has been cancelled by {$cancelledByName}. Reason: {$reason}. Your leave credits have been restored.",
            [
                'leave_type' => $leaveType,
                'start_date' => $startDate,
                'end_date' => $endDate,
                'cancelled_by' => $cancelledByName,
                'reason' => $reason,
                'request_id' => $requestId,
                'link' => route('leave-requests.show', $requestId),
            ]
        );
    }

    /**
     * Notify user that their approved leave request was auto-cancelled due to attendance.
     */
    public function notifyLeaveRequestAutoCancelled(
        User|int $user,
        string $leaveType,
        string $startDate,
        string $endDate,
        string $reason,
        int $requestId
    ): Notification {
        return $this->create(
            $user,
            'leave_request',
            'Leave Request Auto-Cancelled',
            "Your approved {$leaveType} leave ({$startDate} to {$endDate}) has been automatically cancelled. Reason: {$reason}. Your leave credits have been restored.",
            [
                'leave_type' => $leaveType,
                'start_date' => $startDate,
                'end_date' => $endDate,
                'reason' => $reason,
                'request_id' => $requestId,
                'link' => route('leave-requests.show', $requestId),
            ]
        );
    }

    /**
     * Notify HR/Admin about leave attendance conflict for review.
     * Called when employee has biometric activity during approved leave.
     *
     * @param  User  $employee  The employee with the leave
     * @param  LeaveRequest  $leaveRequest  The approved leave request
     * @param  Carbon  $activityDate  The date with biometric activity
     * @param  int  $scanCount  Number of biometric scans
     * @param  string  $scanTimes  Comma-separated scan times
     * @param  float  $workDuration  Estimated work duration in hours
     * @param  bool  $isMultiDayLeave  Whether this is a multi-day leave
     */
    public function notifyLeaveAttendanceConflict(
        User $employee,
        LeaveRequest $leaveRequest,
        Carbon $activityDate,
        int $scanCount,
        string $scanTimes,
        float $workDuration,
        bool $isMultiDayLeave
    ): void {
        $leaveType = str_replace('_', ' ', ucfirst($leaveRequest->leave_type));
        $startDate = Carbon::parse($leaveRequest->start_date)->format('M d, Y');
        $endDate = Carbon::parse($leaveRequest->end_date)->format('M d, Y');
        $activityDateFormatted = $activityDate->format('M d, Y');

        $title = 'Leave Attendance Conflict - Review Required';

        $message = "{$employee->name} has biometric activity during approved {$leaveType} leave.\n\n".
            "Leave Period: {$startDate} to {$endDate}\n".
            "Activity Date: {$activityDateFormatted}\n".
            "Scans: {$scanCount} ({$scanTimes})\n".
            "Est. Duration: {$workDuration} hours\n\n".
            "Please review and decide:\n".
            "• If accidental clock-in: No action needed\n".
            "• If partial work day: Consider adjusting leave\n".
            '• If full work day: Cancel leave to restore credits';

        $data = [
            'employee_id' => $employee->id,
            'employee_name' => $employee->name,
            'leave_request_id' => $leaveRequest->id,
            'leave_type' => $leaveType,
            'leave_start' => $startDate,
            'leave_end' => $endDate,
            'activity_date' => $activityDateFormatted,
            'scan_count' => $scanCount,
            'scan_times' => $scanTimes,
            'work_duration_hours' => $workDuration,
            'is_multi_day_leave' => $isMultiDayLeave,
            'link' => route('leave-requests.show', $leaveRequest->id),
        ];

        // Notify HR users
        $this->notifyUsersByRole('HR', 'leave_request', $title, $message, $data);

        // Also notify IT (admins)
        $this->notifyUsersByRole('IT', 'leave_request', $title, $message, $data);
    }

    /**
     * Notify about undertime approval request.
     * Sent to Super Admin, Admin, and HR when a Team Lead requests undertime approval.
     */
    public function notifyUndertimeApprovalRequest(
        Attendance $attendance,
        User $requester,
        User $employee
    ): void {
        $date = $attendance->shift_date->format('M d, Y');
        $undertimeMinutes = $attendance->undertime_minutes;
        $undertimeFormatted = $this->formatMinutesToHoursMinutes($undertimeMinutes);

        $title = 'Undertime Approval Request';
        $message = "{$requester->name} is requesting undertime approval for {$employee->name}.\n\n".
            "Date: {$date}\n".
            "Undertime: {$undertimeFormatted}\n\n".
            'Please review and decide whether to generate points, skip points, or apply lunch time credit.';

        $data = [
            'attendance_id' => $attendance->id,
            'employee_id' => $employee->id,
            'employee_name' => $employee->name,
            'requester_id' => $requester->id,
            'requester_name' => $requester->name,
            'date' => $date,
            'undertime_minutes' => $undertimeMinutes,
            'link' => route('attendance.review'),
        ];

        // Notify Super Admin, Admin, and HR
        $this->notifyUsersByRole('Super Admin', 'undertime_approval', $title, $message, $data);
        $this->notifyUsersByRole('Admin', 'undertime_approval', $title, $message, $data);
        $this->notifyUsersByRole('HR', 'undertime_approval', $title, $message, $data);
    }

    /**
     * Notify user about undertime approval decision.
     * Sent to the Team Lead who requested and the employee.
     */
    public function notifyUndertimeApprovalDecision(
        Attendance $attendance,
        User $approver,
        User $employee,
        User $requester,
        string $status,
        string $reason,
        ?string $notes = null
    ): void {
        $date = $attendance->shift_date->format('M d, Y');
        $undertimeMinutes = $attendance->undertime_minutes;
        $undertimeFormatted = $this->formatMinutesToHoursMinutes($undertimeMinutes);

        $statusText = $status === 'approved' ? 'Approved' : 'Rejected';
        $reasonText = match ($reason) {
            'generate_points' => 'Points will be generated',
            'skip_points' => 'Points will not be generated',
            'lunch_used' => 'Lunch time applied as work hours',
            default => ucfirst(str_replace('_', ' ', $reason)),
        };

        $title = "Undertime {$statusText}";
        $message = "Undertime for {$employee->name} on {$date} has been {$status}.\n\n".
            "Undertime: {$undertimeFormatted}\n".
            "Decision: {$reasonText}";

        if ($notes) {
            $message .= "\nNotes: {$notes}";
        }

        $data = [
            'attendance_id' => $attendance->id,
            'employee_id' => $employee->id,
            'employee_name' => $employee->name,
            'approver_id' => $approver->id,
            'approver_name' => $approver->name,
            'date' => $date,
            'status' => $status,
            'reason' => $reason,
            'notes' => $notes,
            'undertime_minutes' => $undertimeMinutes,
            'link' => route('attendance.review'),
        ];

        // Notify the Team Lead who requested
        if ($requester->id !== $employee->id) {
            $this->create($requester, 'undertime_approval', $title, $message, $data);
        }

        // Notify the employee
        $this->create($employee, 'undertime_approval', $title, $message, $data);
    }

    /**
     * Helper to format minutes to hours and minutes string.
     */
    private function formatMinutesToHoursMinutes(int $minutes): string
    {
        $hours = intdiv($minutes, 60);
        $mins = $minutes % 60;

        if ($hours > 0 && $mins > 0) {
            return "{$hours}h {$mins}m";
        } elseif ($hours > 0) {
            return "{$hours}h";
        } else {
            return "{$mins}m";
        }
    }

    // ─── Coaching Notifications ─────────────────────────────────────

    /**
     * Notify coachee that a new coaching session was created for them.
     */
    public function notifyCoachingSessionCreated(int $coacheeId, string $coachName, string $sessionDate, int $sessionId): ?Notification
    {
        return $this->create(
            $coacheeId,
            'coaching_session',
            'New Coaching Session',
            "You have a new coaching session from {$coachName} dated {$sessionDate}.",
            [
                'session_id' => $sessionId,
                'coach_name' => $coachName,
                'session_date' => $sessionDate,
                'link' => route('coaching.sessions.show', $sessionId),
            ]
        );
    }

    /**
     * Notify coach that coachee acknowledged a coaching session.
     */
    public function notifyCoachingAcknowledged(int $coachId, string $coacheeName, string $sessionDate, int $sessionId): ?Notification
    {
        return $this->create(
            $coachId,
            'coaching_acknowledged',
            'Coaching Acknowledged',
            "{$coacheeName} acknowledged coaching dated {$sessionDate}.",
            [
                'session_id' => $sessionId,
                'coachee_name' => $coacheeName,
                'session_date' => $sessionDate,
                'link' => route('coaching.sessions.show', $sessionId),
            ]
        );
    }

    public function notifyConfidentialCoachingComment(string $coacheeName, string $sessionDate, int $sessionId): void
    {
        $data = [
            'session_id' => $sessionId,
            'coachee_name' => $coacheeName,
            'session_date' => $sessionDate,
            'link' => route('coaching.sessions.show', $sessionId),
        ];

        $this->notifyUsersByRole(
            'Super Admin',
            'coaching_confidential_comment',
            'Confidential Coaching Comment',
            "{$coacheeName} left a confidential comment on their coaching session dated {$sessionDate}.",
            $data,
        );
    }

    /**
     * Notify coach that coaching session was reviewed by compliance.
     */
    public function notifyCoachingReviewed(int $coachId, string $coacheeName, string $sessionDate, string $complianceStatus, int $sessionId): ?Notification
    {
        $statusLabel = $complianceStatus === 'Verified' ? 'Verified' : 'Rejected';

        return $this->create(
            $coachId,
            'coaching_reviewed',
            "Coaching {$statusLabel}",
            "Coaching session for {$coacheeName} dated {$sessionDate} has been {$statusLabel}.",
            [
                'session_id' => $sessionId,
                'coachee_name' => $coacheeName,
                'session_date' => $sessionDate,
                'compliance_status' => $complianceStatus,
                'link' => route('coaching.sessions.show', $sessionId),
            ]
        );
    }

    /**
     * Notify admins that an agent/TL acknowledged a coaching session (ready for review).
     */
    public function notifyAdminsCoachingReadyForReview(string $coacheeName, string $coachName, string $sessionDate, int $sessionId): void
    {
        $data = [
            'session_id' => $sessionId,
            'coachee_name' => $coacheeName,
            'coach_name' => $coachName,
            'session_date' => $sessionDate,
            'link' => route('coaching.sessions.show', $sessionId),
        ];

        $this->notifyUsersByRole(
            'Super Admin',
            'coaching_ready_for_review',
            'Coaching Ready for Review',
            "Coaching for {$coacheeName} by {$coachName} dated {$sessionDate} has been acknowledged and is ready for review.",
            $data,
        );

        $this->notifyUsersByRole(
            'Admin',
            'coaching_ready_for_review',
            'Coaching Ready for Review',
            "Coaching for {$coacheeName} by {$coachName} dated {$sessionDate} has been acknowledged and is ready for review.",
            $data,
        );
    }

    /**
     * Notify coachee (agent or TL) that their coaching session was reviewed.
     */
    public function notifyCoacheeCoachingReviewed(int $coacheeId, string $coachName, string $sessionDate, string $complianceStatus, int $sessionId): ?Notification
    {
        $statusLabel = $complianceStatus === 'Verified' ? 'Verified' : 'Rejected';

        return $this->create(
            $coacheeId,
            'coaching_reviewed',
            "Coaching {$statusLabel}",
            "Your coaching session with {$coachName} dated {$sessionDate} has been {$statusLabel}.",
            [
                'session_id' => $sessionId,
                'coach_name' => $coachName,
                'session_date' => $sessionDate,
                'compliance_status' => $complianceStatus,
                'link' => route('coaching.sessions.show', $sessionId),
            ]
        );
    }

    /**
     * Notify coachee about pending coaching acknowledgement reminder.
     */
    public function notifyCoachingPendingReminder(int $coacheeId, array $sessionIds): ?Notification
    {
        $count = count($sessionIds);
        $plural = $count > 1 ? 'sessions' : 'session';

        return $this->create(
            $coacheeId,
            'coaching_pending_reminder',
            'Coaching Acknowledgement Pending',
            "You have {$count} coaching {$plural} that require your acknowledgement.",
            [
                'session_ids' => $sessionIds,
                'count' => $count,
                'link' => route('coaching.sessions.index'),
            ]
        );
    }

    /**
     * Notify coach about unacknowledged coaching sessions.
     */
    public function notifyCoachingUnacknowledgedAlert(int $coachId, string $coacheeName, string $sessionDate, int $sessionId): ?Notification
    {
        return $this->create(
            $coachId,
            'coaching_unacknowledged_alert',
            'Unacknowledged Coaching',
            "Coaching for {$coacheeName} dated {$sessionDate} has not been acknowledged.",
            [
                'session_id' => $sessionId,
                'coachee_name' => $coacheeName,
                'session_date' => $sessionDate,
                'link' => route('coaching.sessions.show', $sessionId),
            ]
        );
    }

    /**
     * Notify a user that their break session ended with overage.
     */
    public function notifyBreakOverage(User|int $user, string $breakType, int $overageSeconds, string $date): ?Notification
    {
        $typeText = ucfirst(str_replace('_', ' ', $breakType));
        $minutes = round($overageSeconds / 60, 1);
        $formattedDate = Carbon::parse($date)->format('M d, Y');

        return $this->create(
            $user,
            'break_overage',
            'Break Overage',
            "Your {$typeText} break on {$formattedDate} exceeded the allowed duration by {$minutes} minute(s).",
            [
                'break_type' => $breakType,
                'overage_seconds' => $overageSeconds,
                'date' => $date,
            ]
        );
    }

    /**
     * Notify admins that an agent's break session ended with overage.
     */
    public function notifyBreakOverageToAdmins(User|int $user, string $breakType, int $overageSeconds, string $date): void
    {
        $agent = $user instanceof User ? $user : User::find($user);
        $agentName = $agent ? "{$agent->first_name} {$agent->last_name}" : 'Unknown';
        $typeText = ucfirst(str_replace('_', ' ', $breakType));
        $minutes = round($overageSeconds / 60, 1);
        $formattedDate = Carbon::parse($date)->format('M d, Y');

        $title = 'Agent Break Overage';
        $message = "{$agentName} exceeded their {$typeText} break on {$formattedDate} by {$minutes} minute(s).";
        $data = [
            'user_id' => $agent?->id,
            'agent_name' => $agentName,
            'break_type' => $breakType,
            'overage_seconds' => $overageSeconds,
            'date' => $date,
        ];

        $this->notifyUsersByRole('Admin', 'break_overage', $title, $message, $data);
        $this->notifyUsersByRole('Super Admin', 'break_overage', $title, $message, $data);
    }

    /**
     * Send a single digest notification to admins summarising multiple agents
     * currently in overbreak. Used when the number of simultaneous overbreaks
     * crosses a threshold (configured by the caller).
     *
     * @param  array<int, array{user_id:int|null, agent_name:string, break_type:string, overage_seconds:int, date:string}>  $rows
     */
    public function notifyBreakOverageDigestToAdmins(array $rows): void
    {
        if (empty($rows)) {
            return;
        }

        $count = count($rows);
        $title = "{$count} agents currently in overbreak";

        $previewNames = array_slice(array_map(fn ($r) => $r['agent_name'], $rows), 0, 3);
        $extra = $count - count($previewNames);
        $namesText = implode(', ', $previewNames).($extra > 0 ? " and {$extra} more" : '');

        $message = "{$namesText} have exceeded their break duration. Review the break dashboard for details.";

        $data = [
            'agent_count' => $count,
            'sessions' => $rows,
            'link' => route('break-timer.dashboard'),
        ];

        $this->notifyUsersByRole('Admin', 'break_overage_digest', $title, $message, $data);
        $this->notifyUsersByRole('Super Admin', 'break_overage_digest', $title, $message, $data);
    }
}
