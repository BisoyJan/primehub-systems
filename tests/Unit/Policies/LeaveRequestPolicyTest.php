<?php

namespace Tests\Unit\Policies;

use App\Models\Campaign;
use App\Models\EmployeeSchedule;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Policies\LeaveRequestPolicy;
use App\Services\PermissionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class LeaveRequestPolicyTest extends TestCase
{
    use RefreshDatabase;

    protected LeaveRequestPolicy $policy;

    protected PermissionService $permissionService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->permissionService = app(PermissionService::class);
        $this->policy = new LeaveRequestPolicy($this->permissionService);
    }

    #[Test]
    public function super_admin_can_view_any_leave_requests(): void
    {
        $superAdmin = User::factory()->create(['role' => 'Super Admin']);

        $this->assertTrue($this->policy->viewAny($superAdmin));
    }

    #[Test]
    public function admin_can_view_any_leave_requests(): void
    {
        $admin = User::factory()->create(['role' => 'Admin']);

        $this->assertTrue($this->policy->viewAny($admin));
    }

    #[Test]
    public function agent_can_view_any_leave_requests(): void
    {
        $agent = User::factory()->create(['role' => 'Agent']);

        $this->assertTrue($this->policy->viewAny($agent));
    }

    #[Test]
    public function user_can_view_their_own_leave_request(): void
    {
        $user = User::factory()->create(['role' => 'Agent']);
        $leaveRequest = LeaveRequest::factory()->create(['user_id' => $user->id]);

        $this->assertTrue($this->policy->view($user, $leaveRequest));
    }

    #[Test]
    public function agent_cannot_view_other_users_leave_request(): void
    {
        $agent = User::factory()->create(['role' => 'Agent']);
        $otherUser = User::factory()->create(['role' => 'Agent']);
        $leaveRequest = LeaveRequest::factory()->create(['user_id' => $otherUser->id]);

        $this->assertFalse($this->policy->view($agent, $leaveRequest));
    }

    #[Test]
    public function admin_can_view_all_leave_requests(): void
    {
        $admin = User::factory()->create(['role' => 'Admin']);
        $otherUser = User::factory()->create(['role' => 'Agent']);
        $leaveRequest = LeaveRequest::factory()->create(['user_id' => $otherUser->id]);

        $this->assertTrue($this->policy->view($admin, $leaveRequest));
    }

    #[Test]
    public function hr_can_view_all_leave_requests(): void
    {
        $hr = User::factory()->create(['role' => 'HR']);
        $otherUser = User::factory()->create(['role' => 'Agent']);
        $leaveRequest = LeaveRequest::factory()->create(['user_id' => $otherUser->id]);

        $this->assertTrue($this->policy->view($hr, $leaveRequest));
    }

    #[Test]
    public function agent_can_create_leave_requests(): void
    {
        $agent = User::factory()->create(['role' => 'Agent']);

        $this->assertTrue($this->policy->create($agent));
    }

    #[Test]
    public function owner_can_update_own_pending_request_until_hr_or_admin_approves(): void
    {
        $agent = User::factory()->create(['role' => 'Agent']);
        $hr = User::factory()->create(['role' => 'HR']);
        $admin = User::factory()->create(['role' => 'Admin']);

        $tlApproved = LeaveRequest::factory()->tlApproved()->create(['user_id' => $agent->id]);
        $hrApproved = LeaveRequest::factory()->hrApproved($hr)->create(['user_id' => $agent->id]);
        $adminApproved = LeaveRequest::factory()->adminApproved($admin)->create(['user_id' => $agent->id]);

        $this->assertTrue($this->policy->update($agent, $tlApproved));
        $this->assertFalse($this->policy->update($agent, $hrApproved));
        $this->assertFalse($this->policy->update($agent, $adminApproved));
        $this->assertTrue($this->policy->update($hr, $hrApproved));
        $this->assertTrue($this->policy->update($admin, $hrApproved));
    }

    #[Test]
    public function team_lead_can_update_managed_agents_pending_request_until_hr_or_admin_approves(): void
    {
        [$tl, $managedAgent] = $this->createTeamLeadWithManagedAgent();
        $unmanagedAgent = User::factory()->create(['role' => 'Agent', 'is_approved' => true]);
        $hr = User::factory()->create(['role' => 'HR']);

        $managedPending = LeaveRequest::factory()->tlApproved()->create(['user_id' => $managedAgent->id]);
        $managedHrApproved = LeaveRequest::factory()->hrApproved($hr)->create(['user_id' => $managedAgent->id]);
        $managedApproved = LeaveRequest::factory()->create(['user_id' => $managedAgent->id, 'status' => 'approved']);
        $unmanagedPending = LeaveRequest::factory()->create(['user_id' => $unmanagedAgent->id, 'status' => 'pending']);

        $this->assertTrue($this->policy->update($tl, $managedPending));
        $this->assertFalse($this->policy->update($tl, $managedHrApproved));
        $this->assertFalse($this->policy->update($tl, $managedApproved));
        $this->assertFalse($this->policy->update($tl, $unmanagedPending));

        foreach (['VL', 'SL', 'BL', 'SPL', 'LOA', 'LDV', 'UPTO', 'ML', 'IW'] as $leaveType) {
            $request = LeaveRequest::factory()->create([
                'user_id' => $managedAgent->id,
                'status' => 'pending',
                'leave_type' => $leaveType,
            ]);

            $this->assertTrue($this->policy->update($tl, $request), "Team Lead should edit {$leaveType}");
        }
    }

    #[Test]
    public function admin_can_approve_leave_requests(): void
    {
        $admin = User::factory()->create(['role' => 'Admin']);

        $this->assertTrue($this->policy->approve($admin));
    }

    #[Test]
    public function agent_cannot_approve_leave_requests(): void
    {
        $agent = User::factory()->create(['role' => 'Agent']);

        $this->assertFalse($this->policy->approve($agent));
    }

    #[Test]
    public function admin_can_deny_leave_requests(): void
    {
        $admin = User::factory()->create(['role' => 'Admin']);

        $this->assertTrue($this->policy->deny($admin));
    }

    #[Test]
    public function user_can_cancel_their_own_pending_leave_request(): void
    {
        $user = User::factory()->create(['role' => 'Agent']);
        $leaveRequest = LeaveRequest::factory()->create([
            'user_id' => $user->id,
            'status' => 'pending',
        ]);

        $this->assertTrue($this->policy->cancel($user, $leaveRequest));
    }

    #[Test]
    public function user_cannot_cancel_other_users_leave_request(): void
    {
        $user = User::factory()->create(['role' => 'Agent']);
        $otherUser = User::factory()->create(['role' => 'Agent']);
        $leaveRequest = LeaveRequest::factory()->create([
            'user_id' => $otherUser->id,
            'status' => 'pending',
        ]);

        $this->assertFalse($this->policy->cancel($user, $leaveRequest));
    }

    #[Test]
    public function user_cannot_cancel_approved_leave_request_with_past_start_date(): void
    {
        $user = User::factory()->create(['role' => 'Agent']);
        $leaveRequest = LeaveRequest::factory()->create([
            'user_id' => $user->id,
            'status' => 'approved',
            'start_date' => now()->subDays(3),
            'end_date' => now()->addDays(2),
        ]);

        $this->assertFalse($this->policy->cancel($user, $leaveRequest));
    }

    #[Test]
    public function agent_can_cancel_own_approved_leave_with_future_start_date(): void
    {
        $user = User::factory()->create(['role' => 'Agent']);
        $leaveRequest = LeaveRequest::factory()->create([
            'user_id' => $user->id,
            'status' => 'approved',
            'has_partial_denial' => false,
            'start_date' => now()->addDays(5),
            'end_date' => now()->addDays(7),
        ]);

        $this->assertTrue($this->policy->cancel($user, $leaveRequest));
    }

    #[Test]
    public function agent_cannot_cancel_own_approved_leave_on_start_date(): void
    {
        $user = User::factory()->create(['role' => 'Agent']);
        $leaveRequest = LeaveRequest::factory()->create([
            'user_id' => $user->id,
            'status' => 'approved',
            'has_partial_denial' => false,
            'start_date' => now()->startOfDay(),
            'end_date' => now()->addDays(3),
        ]);

        $this->assertFalse($this->policy->cancel($user, $leaveRequest));
    }

    #[Test]
    public function user_cannot_cancel_denied_leave_request(): void
    {
        $user = User::factory()->create(['role' => 'Agent']);
        $leaveRequest = LeaveRequest::factory()->create([
            'user_id' => $user->id,
            'status' => 'denied',
        ]);

        $this->assertFalse($this->policy->cancel($user, $leaveRequest));
    }

    #[Test]
    public function admin_can_cancel_any_pending_leave_request(): void
    {
        $admin = User::factory()->create(['role' => 'Admin']);
        $otherUser = User::factory()->create(['role' => 'Agent']);
        $leaveRequest = LeaveRequest::factory()->create([
            'user_id' => $otherUser->id,
            'status' => 'pending',
        ]);

        $this->assertTrue($this->policy->cancel($admin, $leaveRequest));
    }

    #[Test]
    public function user_can_cancel_own_partially_approved_leave_request(): void
    {
        $user = User::factory()->create(['role' => 'Agent']);
        $leaveRequest = LeaveRequest::factory()->create([
            'user_id' => $user->id,
            'status' => 'approved',
            'has_partial_denial' => true,
            'approved_days' => 3,
            'start_date' => now()->addDays(5),
            'end_date' => now()->addDays(7),
        ]);

        $this->assertTrue($this->policy->cancel($user, $leaveRequest));
    }

    #[Test]
    public function user_can_cancel_partially_approved_leave_request_that_has_started(): void
    {
        $user = User::factory()->create(['role' => 'Agent']);
        $leaveRequest = LeaveRequest::factory()->create([
            'user_id' => $user->id,
            'status' => 'approved',
            'has_partial_denial' => true,
            'approved_days' => 3,
            'start_date' => now()->subDays(1),
            'end_date' => now()->addDays(3),
        ]);

        $this->assertTrue($this->policy->cancel($user, $leaveRequest));
    }

    #[Test]
    public function user_cannot_cancel_other_users_partially_approved_leave_request(): void
    {
        $user = User::factory()->create(['role' => 'Agent']);
        $otherUser = User::factory()->create(['role' => 'Agent']);
        $leaveRequest = LeaveRequest::factory()->create([
            'user_id' => $otherUser->id,
            'status' => 'approved',
            'has_partial_denial' => true,
            'approved_days' => 3,
            'start_date' => now()->addDays(5),
            'end_date' => now()->addDays(7),
        ]);

        $this->assertFalse($this->policy->cancel($user, $leaveRequest));
    }

    // --- Past-date cancellation tests ---

    #[Test]
    public function agent_can_cancel_own_past_date_pending_leave_request(): void
    {
        $user = User::factory()->create(['role' => 'Agent']);
        $leaveRequest = LeaveRequest::factory()->create([
            'user_id' => $user->id,
            'status' => 'pending',
            'start_date' => now()->subDays(10),
            'end_date' => now()->subDays(7),
        ]);

        $this->assertTrue($this->policy->cancel($user, $leaveRequest));
    }

    #[Test]
    public function agent_can_cancel_own_past_date_partially_approved_leave_request(): void
    {
        $user = User::factory()->create(['role' => 'Agent']);
        $leaveRequest = LeaveRequest::factory()->create([
            'user_id' => $user->id,
            'status' => 'approved',
            'has_partial_denial' => true,
            'approved_days' => 3,
            'start_date' => now()->subDays(10),
            'end_date' => now()->subDays(7),
        ]);

        $this->assertTrue($this->policy->cancel($user, $leaveRequest));
    }

    #[Test]
    public function agent_cannot_cancel_own_past_date_fully_approved_leave_request(): void
    {
        $user = User::factory()->create(['role' => 'Agent']);
        $leaveRequest = LeaveRequest::factory()->create([
            'user_id' => $user->id,
            'status' => 'approved',
            'has_partial_denial' => false,
            'start_date' => now()->subDays(10),
            'end_date' => now()->subDays(7),
        ]);

        $this->assertFalse($this->policy->cancel($user, $leaveRequest));
    }

    #[Test]
    public function admin_cannot_cancel_past_date_approved_leave_request(): void
    {
        $admin = User::factory()->create(['role' => 'Admin']);
        $otherUser = User::factory()->create(['role' => 'Agent']);
        $leaveRequest = LeaveRequest::factory()->create([
            'user_id' => $otherUser->id,
            'status' => 'approved',
            'start_date' => now()->subDays(10),
            'end_date' => now()->subDays(7),
        ]);

        $this->assertFalse($this->policy->cancel($admin, $leaveRequest));
    }

    #[Test]
    public function admin_can_cancel_future_date_approved_leave_request(): void
    {
        $admin = User::factory()->create(['role' => 'Admin']);
        $otherUser = User::factory()->create(['role' => 'Agent']);
        $leaveRequest = LeaveRequest::factory()->create([
            'user_id' => $otherUser->id,
            'status' => 'approved',
            'start_date' => now()->addDays(3),
            'end_date' => now()->addDays(5),
        ]);

        $this->assertTrue($this->policy->cancel($admin, $leaveRequest));
    }

    #[Test]
    public function hr_cannot_cancel_past_date_approved_leave_request(): void
    {
        $hr = User::factory()->create(['role' => 'HR']);
        $otherUser = User::factory()->create(['role' => 'Agent']);
        $leaveRequest = LeaveRequest::factory()->create([
            'user_id' => $otherUser->id,
            'status' => 'approved',
            'start_date' => now()->subDays(10),
            'end_date' => now()->subDays(7),
        ]);

        $this->assertFalse($this->policy->cancel($hr, $leaveRequest));
    }

    #[Test]
    public function hr_can_cancel_future_date_approved_leave_request(): void
    {
        $hr = User::factory()->create(['role' => 'HR']);
        $otherUser = User::factory()->create(['role' => 'Agent']);
        $leaveRequest = LeaveRequest::factory()->create([
            'user_id' => $otherUser->id,
            'status' => 'approved',
            'start_date' => now()->addDays(3),
            'end_date' => now()->addDays(5),
        ]);

        $this->assertTrue($this->policy->cancel($hr, $leaveRequest));
    }

    #[Test]
    public function team_lead_cannot_cancel_past_date_approved_leave_request(): void
    {
        $tl = User::factory()->create(['role' => 'Team Lead']);
        $otherUser = User::factory()->create(['role' => 'Agent']);
        $leaveRequest = LeaveRequest::factory()->create([
            'user_id' => $otherUser->id,
            'status' => 'approved',
            'start_date' => now()->subDays(10),
            'end_date' => now()->subDays(7),
        ]);

        $this->assertFalse($this->policy->cancel($tl, $leaveRequest));
    }

    #[Test]
    public function hr_can_cancel_past_date_pending_leave_request(): void
    {
        $hr = User::factory()->create(['role' => 'HR']);
        $otherUser = User::factory()->create(['role' => 'Agent']);
        $leaveRequest = LeaveRequest::factory()->create([
            'user_id' => $otherUser->id,
            'status' => 'pending',
            'start_date' => now()->subDays(10),
            'end_date' => now()->subDays(7),
        ]);

        $this->assertTrue($this->policy->cancel($hr, $leaveRequest));
    }

    #[Test]
    public function cancel_approved_denies_hr_for_past_date(): void
    {
        $hr = User::factory()->create(['role' => 'HR']);
        $otherUser = User::factory()->create(['role' => 'Agent']);
        $leaveRequest = LeaveRequest::factory()->create([
            'user_id' => $otherUser->id,
            'status' => 'approved',
            'start_date' => now()->subDays(10),
            'end_date' => now()->subDays(7),
        ]);

        $this->assertFalse($this->policy->cancelApproved($hr, $leaveRequest));
    }

    #[Test]
    public function cancel_approved_allows_hr_for_future_date(): void
    {
        $hr = User::factory()->create(['role' => 'HR']);
        $otherUser = User::factory()->create(['role' => 'Agent']);
        $leaveRequest = LeaveRequest::factory()->create([
            'user_id' => $otherUser->id,
            'status' => 'approved',
            'start_date' => now()->addDays(3),
            'end_date' => now()->addDays(5),
        ]);

        $this->assertTrue($this->policy->cancelApproved($hr, $leaveRequest));
    }

    #[Test]
    public function cancel_approved_denies_team_lead_for_past_date(): void
    {
        $tl = User::factory()->create(['role' => 'Team Lead']);
        $otherUser = User::factory()->create(['role' => 'Agent']);
        $leaveRequest = LeaveRequest::factory()->create([
            'user_id' => $otherUser->id,
            'status' => 'approved',
            'start_date' => now()->subDays(10),
            'end_date' => now()->subDays(7),
        ]);

        $this->assertFalse($this->policy->cancelApproved($tl, $leaveRequest));
    }

    #[Test]
    public function cancel_approved_allows_team_lead_for_future_date(): void
    {
        [$tl, $otherUser] = $this->createTeamLeadWithManagedAgent();
        $leaveRequest = LeaveRequest::factory()->create([
            'user_id' => $otherUser->id,
            'status' => 'approved',
            'start_date' => now()->addDays(3),
            'end_date' => now()->addDays(5),
        ]);

        $this->assertTrue($this->policy->cancelApproved($tl, $leaveRequest));
    }

    #[Test]
    public function team_lead_cancel_is_limited_to_own_and_managed_agents(): void
    {
        [$tl, $managedAgent] = $this->createTeamLeadWithManagedAgent();
        $unmanagedAgent = User::factory()->create(['role' => 'Agent', 'is_approved' => true]);

        $managedPending = LeaveRequest::factory()->create(['user_id' => $managedAgent->id, 'status' => 'pending']);
        $ownOngoingApproved = LeaveRequest::factory()->create([
            'user_id' => $tl->id,
            'status' => 'approved',
            'start_date' => now()->subDay(),
            'end_date' => now()->addDays(2),
        ]);
        $unmanagedPending = LeaveRequest::factory()->create(['user_id' => $unmanagedAgent->id, 'status' => 'pending']);
        $unmanagedApproved = LeaveRequest::factory()->create([
            'user_id' => $unmanagedAgent->id,
            'status' => 'approved',
            'start_date' => now()->addDays(3),
            'end_date' => now()->addDays(5),
        ]);

        $this->assertTrue($this->policy->cancel($tl, $managedPending));
        $this->assertTrue($this->policy->cancel($tl, $ownOngoingApproved));
        $this->assertFalse($this->policy->cancel($tl, $unmanagedPending));
        $this->assertFalse($this->policy->cancel($tl, $unmanagedApproved));
        $this->assertFalse($this->policy->cancelApproved($tl, $unmanagedApproved));
    }

    /**
     * @return array{0: User, 1: User}
     */
    private function createTeamLeadWithManagedAgent(): array
    {
        $campaign = Campaign::factory()->create();

        $teamLead = User::factory()->create(['role' => 'Team Lead', 'is_approved' => true]);
        $teamLead->campaigns()->sync([$campaign->id]);

        $agent = User::factory()->create(['role' => 'Agent', 'is_approved' => true]);
        EmployeeSchedule::factory()->create([
            'user_id' => $agent->id,
            'campaign_id' => $campaign->id,
            'is_active' => true,
        ]);

        return [$teamLead, $agent];
    }

    #[Test]
    public function cancel_approved_denies_agent(): void
    {
        $agent = User::factory()->create(['role' => 'Agent']);
        $leaveRequest = LeaveRequest::factory()->create([
            'user_id' => $agent->id,
            'status' => 'approved',
            'start_date' => now()->subDays(10),
            'end_date' => now()->subDays(7),
        ]);

        $this->assertFalse($this->policy->cancelApproved($agent, $leaveRequest));
    }

    // ==========================================
    // Delete Policy Tests
    // ==========================================

    #[Test]
    public function user_can_delete_own_cancelled_leave_request(): void
    {
        $agent = User::factory()->create(['role' => 'Agent']);
        $leaveRequest = LeaveRequest::factory()->create([
            'user_id' => $agent->id,
            'status' => 'cancelled',
        ]);

        $this->assertTrue($this->policy->delete($agent, $leaveRequest));
    }

    #[Test]
    public function user_can_delete_own_denied_leave_request(): void
    {
        $agent = User::factory()->create(['role' => 'Agent']);
        $leaveRequest = LeaveRequest::factory()->create([
            'user_id' => $agent->id,
            'status' => 'denied',
        ]);

        $this->assertTrue($this->policy->delete($agent, $leaveRequest));
    }

    #[Test]
    public function user_cannot_delete_own_pending_leave_request(): void
    {
        $agent = User::factory()->create(['role' => 'Agent']);
        $leaveRequest = LeaveRequest::factory()->create([
            'user_id' => $agent->id,
            'status' => 'pending',
        ]);

        $this->assertFalse($this->policy->delete($agent, $leaveRequest));
    }

    #[Test]
    public function user_cannot_delete_own_approved_leave_request(): void
    {
        $agent = User::factory()->create(['role' => 'Agent']);
        $leaveRequest = LeaveRequest::factory()->create([
            'user_id' => $agent->id,
            'status' => 'approved',
        ]);

        $this->assertFalse($this->policy->delete($agent, $leaveRequest));
    }

    #[Test]
    public function user_cannot_delete_other_users_cancelled_leave_request(): void
    {
        $agent = User::factory()->create(['role' => 'Agent']);
        $otherUser = User::factory()->create(['role' => 'Agent']);
        $leaveRequest = LeaveRequest::factory()->create([
            'user_id' => $otherUser->id,
            'status' => 'cancelled',
        ]);

        $this->assertFalse($this->policy->delete($agent, $leaveRequest));
    }

    #[Test]
    public function admin_can_delete_any_leave_request(): void
    {
        $admin = User::factory()->create(['role' => 'Admin']);
        $otherUser = User::factory()->create(['role' => 'Agent']);
        $leaveRequest = LeaveRequest::factory()->create([
            'user_id' => $otherUser->id,
            'status' => 'pending',
        ]);

        $this->assertTrue($this->policy->delete($admin, $leaveRequest));
    }

    #[Test]
    public function hr_can_delete_any_leave_request(): void
    {
        $hr = User::factory()->create(['role' => 'HR']);
        $otherUser = User::factory()->create(['role' => 'Agent']);
        $leaveRequest = LeaveRequest::factory()->create([
            'user_id' => $otherUser->id,
            'status' => 'pending',
        ]);

        $this->assertTrue($this->policy->delete($hr, $leaveRequest));
    }

    #[Test]
    public function team_lead_cannot_delete_leave_requests(): void
    {
        $tl = User::factory()->create(['role' => 'Team Lead']);
        $otherUser = User::factory()->create(['role' => 'Agent']);
        $leaveRequest = LeaveRequest::factory()->create([
            'user_id' => $otherUser->id,
            'status' => 'cancelled',
        ]);

        $this->assertFalse($this->policy->delete($tl, $leaveRequest));
    }

    // ─── revertDenial ────────────────────────────────────────────────────

    #[Test]
    public function super_admin_can_revert_future_denied_leave_request(): void
    {
        $superAdmin = User::factory()->create(['role' => 'Super Admin']);
        $leaveRequest = LeaveRequest::factory()->denied()->create([
            'start_date' => now()->addDays(5),
            'end_date' => now()->addDays(6),
        ]);

        $this->assertTrue($this->policy->revertDenial($superAdmin, $leaveRequest));
    }

    #[Test]
    public function super_admin_cannot_revert_denied_leave_request_with_past_end_date(): void
    {
        $superAdmin = User::factory()->create(['role' => 'Super Admin']);
        $leaveRequest = LeaveRequest::factory()->denied()->create([
            'start_date' => now()->subDays(6),
            'end_date' => now()->subDays(5),
        ]);

        $this->assertFalse($this->policy->revertDenial($superAdmin, $leaveRequest));
    }

    #[Test]
    public function super_admin_cannot_revert_non_denied_leave_request(): void
    {
        $superAdmin = User::factory()->create(['role' => 'Super Admin']);

        foreach (['pending', 'approved', 'cancelled'] as $status) {
            $leaveRequest = LeaveRequest::factory()->create([
                'status' => $status,
                'start_date' => now()->addDays(5),
                'end_date' => now()->addDays(6),
            ]);

            $this->assertFalse($this->policy->revertDenial($superAdmin, $leaveRequest), "Expected false for status {$status}");
        }
    }

    #[Test]
    public function non_super_admin_roles_cannot_revert_denied_leave_request(): void
    {
        $leaveRequest = LeaveRequest::factory()->denied()->create([
            'start_date' => now()->addDays(5),
            'end_date' => now()->addDays(6),
        ]);

        foreach (['Admin', 'HR', 'Team Lead', 'Agent', 'IT', 'Utility'] as $role) {
            $user = User::factory()->create(['role' => $role]);

            $this->assertFalse($this->policy->revertDenial($user, $leaveRequest), "Expected false for role {$role}");
        }
    }
}
