<?php

namespace App\Policies;

use App\Models\LeaveRequest;
use App\Models\User;
use App\Services\PermissionService;

class LeaveRequestPolicy
{
    protected PermissionService $permissionService;

    public function __construct(PermissionService $permissionService)
    {
        $this->permissionService = $permissionService;
    }

    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $this->permissionService->userHasPermission($user, 'leave.view');
    }

    /**
     * Determine whether the user can view all leave requests.
     */
    public function viewAll(User $user): bool
    {
        return $this->permissionService->userHasPermission($user, 'leave.view_all');
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, LeaveRequest $leaveRequest): bool
    {
        // Users can always view their own requests
        if ($leaveRequest->user_id === $user->id) {
            return true;
        }

        // Team Leads can view leave requests from agents they manage.
        if ($user->role === 'Team Lead') {
            $managedAgentIds = $user->getManagedAgentIds();

            if (in_array((int) $leaveRequest->user_id, $managedAgentIds, true)) {
                return true;
            }
        }

        // Others need view_all permission
        return $this->permissionService->userHasPermission($user, 'leave.view_all');
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $this->permissionService->userHasPermission($user, 'leave.create');
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, LeaveRequest $leaveRequest): bool
    {
        // Super Admin and Admin can update approved leaves (for date changes)
        if (in_array($user->role, ['Super Admin', 'Admin'])) {
            // Can update pending or approved leaves
            if (in_array($leaveRequest->status, ['pending', 'approved'])) {
                return $this->permissionService->userHasPermission($user, 'leave.edit');
            }
        }

        // For non-admins, only pending requests can be updated
        if ($leaveRequest->status !== 'pending') {
            return false;
        }

        // HR with edit permission can update any pending request
        if ($this->permissionService->userHasPermission($user, 'leave.edit') &&
            $user->role === 'HR') {
            return true;
        }

        // Owners and Team Leads (for agents they manage) can update pending requests
        // until HR or Admin has approved; after that only HR/Admin can change it,
        // so the approval is not bypassed.
        if ($leaveRequest->isHrApproved() || $leaveRequest->isAdminApproved()) {
            return false;
        }

        return $leaveRequest->user_id === $user->id
            || $this->isManagingTeamLead($user, $leaveRequest);
    }

    /**
     * Determine whether the user is a Team Lead managing the leave request's owner.
     */
    protected function isManagingTeamLead(User $user, LeaveRequest $leaveRequest): bool
    {
        return $user->role === 'Team Lead'
            && in_array((int) $leaveRequest->user_id, $user->getManagedAgentIds(), true);
    }

    /**
     * Determine whether the user can update approved leaves.
     * Only Super Admin and Admin can do this.
     *
     * Admin: dates only, blocked once the leave's end date has passed.
     * Super Admin: dates, leave type, and reason, with no past-date
     * restriction (can correct already-completed leaves).
     */
    public function updateApproved(User $user, LeaveRequest $leaveRequest): bool
    {
        // Only approved leaves can be edited via this gate
        if ($leaveRequest->status !== 'approved') {
            return false;
        }

        // Only Super Admin and Admin can update approved leaves
        if (! in_array($user->role, ['Super Admin', 'Admin'])) {
            return false;
        }

        if (! $this->permissionService->userHasPermission($user, 'leave.edit')) {
            return false;
        }

        // Admin cannot update once the leave's end date has already passed.
        // Super Admin has no such restriction.
        if ($user->role === 'Admin' && $leaveRequest->end_date && $leaveRequest->end_date->copy()->endOfDay()->isPast()) {
            return false;
        }

        return true;
    }

    /**
     * Determine whether Super Admin can edit denied dates on partial approvals.
     *
     * Scope is intentionally narrow: denied-date selection only, while request
     * is still pending or already approved.
     */
    public function editPartialDenial(User $user, LeaveRequest $leaveRequest): bool
    {
        if (! $leaveRequest->has_partial_denial) {
            return false;
        }

        if (! in_array($leaveRequest->status, ['pending', 'approved'])) {
            return false;
        }

        if ($user->role !== 'Super Admin') {
            return false;
        }

        return $this->permissionService->userHasPermission($user, 'leave.approve');
    }

    /**
     * Determine whether the user can approve leave requests.
     */
    public function approve(User $user): bool
    {
        return $this->permissionService->userHasPermission($user, 'leave.approve');
    }

    /**
     * Determine whether the user can deny leave requests.
     */
    public function deny(User $user): bool
    {
        return $this->permissionService->userHasPermission($user, 'leave.deny');
    }

    /**
     * Determine whether the Team Lead can approve/deny a leave request from any agent.
     */
    public function tlApprove(User $user, LeaveRequest $leaveRequest): bool
    {
        // Only Team Leads can use this method
        if ($user->role !== 'Team Lead') {
            return false;
        }

        // The leave request must require TL approval
        if (! $leaveRequest->requiresTlApproval()) {
            return false;
        }

        // The leave request must not already be processed by TL
        if ($leaveRequest->isTlApproved() || $leaveRequest->isTlRejected()) {
            return false;
        }

        // The leave request must be pending
        if ($leaveRequest->status !== 'pending') {
            return false;
        }

        // Team Lead can only approve requests from managed agents
        $managedAgentIds = $user->getManagedAgentIds();

        return in_array((int) $leaveRequest->user_id, $managedAgentIds, true);
    }

    /**
     * Determine whether the user can cancel the leave request.
     */
    public function cancel(User $user, LeaveRequest $leaveRequest): bool
    {
        // Block cancellation of fully approved leaves with past end dates for ALL roles
        // This prevents rolling back deducted leave credits
        // Partially approved leaves (has_partial_denial) are still cancellable by agents
        if ($leaveRequest->status === 'approved'
            && ! $leaveRequest->has_partial_denial
            && $leaveRequest->end_date
            && $leaveRequest->end_date->endOfDay()->isPast()) {
            return false;
        }

        // Privileged roles: Super Admin, Admin, HR can cancel any leave request (pending or
        // approved with future/current dates) with leave.cancel permission.
        // Team Lead has the same privilege only for their own or managed agents' requests.
        if ($this->hasPrivilegedCancelScope($user, $leaveRequest)) {
            if (in_array($leaveRequest->status, ['pending', 'approved'])) {
                return $this->permissionService->userHasPermission($user, 'leave.cancel');
            }
        }

        // Non-privileged roles: cannot cancel if the leave end date has already passed
        // unless it's pending or partially approved (agents can cancel their own past-date pending/partially approved)
        $isOwnRequest = $leaveRequest->user_id === $user->id;

        // Users can cancel their own pending requests (any date, including past)
        if ($leaveRequest->status === 'pending' && $isOwnRequest) {
            return $this->permissionService->userHasPermission($user, 'leave.cancel');
        }

        // Users can cancel their own partially-approved requests (any date, including past)
        if ($leaveRequest->isPartiallyApproved() && $isOwnRequest) {
            return $this->permissionService->userHasPermission($user, 'leave.cancel');
        }

        // Users can cancel their own fully approved requests if the leave has not yet started
        if ($leaveRequest->isApproved() && $isOwnRequest
            && $leaveRequest->start_date
            && $leaveRequest->start_date->startOfDay()->isFuture()) {
            return $this->permissionService->userHasPermission($user, 'leave.cancel');
        }

        return false;
    }

    /**
     * Determine whether the user can cancel an approved leave request.
     * Super Admin, Admin, HR, and Team Lead can cancel approved leaves (but NOT past-date).
     */
    public function cancelApproved(User $user, LeaveRequest $leaveRequest): bool
    {
        // Only approved leaves can be cancelled with this method
        if ($leaveRequest->status !== 'approved') {
            return false;
        }

        // Block cancellation of approved leaves with past end dates
        // This prevents rolling back deducted leave credits
        if ($leaveRequest->end_date && $leaveRequest->end_date->endOfDay()->isPast()) {
            return false;
        }

        // Super Admin, Admin, HR, and Team Lead (own/managed agents only) can cancel
        // approved leaves (future/current dates only)
        return $this->hasPrivilegedCancelScope($user, $leaveRequest) &&
               $this->permissionService->userHasPermission($user, 'leave.cancel');
    }

    /**
     * Determine whether the user's role may cancel this request as a privileged role.
     * Team Leads are limited to their own requests and those of agents they manage.
     */
    protected function hasPrivilegedCancelScope(User $user, LeaveRequest $leaveRequest): bool
    {
        if (in_array($user->role, ['Super Admin', 'Admin', 'HR'])) {
            return true;
        }

        if ($user->role !== 'Team Lead') {
            return false;
        }

        return (int) $leaveRequest->user_id === (int) $user->id
            || in_array((int) $leaveRequest->user_id, $user->getManagedAgentIds(), true);
    }

    /**
     * Determine whether the user can delete the leave request.
     */
    public function delete(User $user, LeaveRequest $leaveRequest): bool
    {
        // Users can delete their own cancelled or denied leave requests
        if ($leaveRequest->user_id === $user->id && in_array($leaveRequest->status, ['cancelled', 'denied'])) {
            return true;
        }

        // Only admins/HR with delete permission can delete leave requests
        if (! $this->permissionService->userHasPermission($user, 'leave.delete')) {
            return false;
        }

        // Only Super Admin, Admin, and HR can delete
        return in_array($user->role, ['Super Admin', 'Admin', 'HR']);
    }

    /**
     * Determine whether the user can revert a denied leave request back to pending.
     *
     * Super Admin only. Blocked once the leave's end date has passed because the
     * request can no longer be meaningfully re-reviewed.
     */
    public function revertDenial(User $user, LeaveRequest $leaveRequest): bool
    {
        if ($leaveRequest->status !== 'denied') {
            return false;
        }

        if ($user->role !== 'Super Admin') {
            return false;
        }

        if (! $this->permissionService->userHasPermission($user, 'leave.revert_denial')) {
            return false;
        }

        if ($leaveRequest->end_date && $leaveRequest->end_date->copy()->endOfDay()->isPast()) {
            return false;
        }

        return true;
    }
}
