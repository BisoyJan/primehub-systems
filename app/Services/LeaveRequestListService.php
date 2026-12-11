<?php

namespace App\Services;

use App\Models\LeaveRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class LeaveRequestListService
{
    /**
     * Filter keys accepted by the leave request list and its export.
     */
    public const FILTER_KEYS = ['status', 'type', 'period', 'user_id', 'employee_name', 'campaign_department', 'cross_year', 'date'];

    /**
     * Days ahead that a pending leave counts as "upcoming".
     */
    public const UPCOMING_DAYS = 3;

    /**
     * Requests the user may see, with every filter except cross-year and status applied.
     *
     * @param  array<string, mixed>  $filters
     * @param  array<int>|null  $managedAgentIds  Pre-computed managed agent ids for a Team Lead
     */
    public function baseQuery(User $user, array $filters, ?array $managedAgentIds = null): Builder
    {
        $query = LeaveRequest::query();
        $isAdmin = in_array($user->role, ['Super Admin', 'Admin', 'HR']);
        $isTeamLead = $user->role === 'Team Lead';

        if (! $isAdmin) {
            $managedAgentIds = $isTeamLead
                ? ($managedAgentIds ?? $user->getManagedAgentIds($user->getCampaignIds()))
                : [];

            if (! empty($managedAgentIds)) {
                $query->where(function ($q) use ($user, $managedAgentIds) {
                    $q->where('user_id', $user->id)
                        ->orWhereIn('user_id', $managedAgentIds);
                });
            } else {
                $query->forUser($user->id);
            }
        }

        $types = $this->toList($filters['type'] ?? null);
        if (count($types) > 0) {
            $query->whereIn('leave_type', $types);
        }

        $this->applyPeriod($query, $filters['period'] ?? null);

        if (filled($filters['date'] ?? null)) {
            $query->where('start_date', '<=', $filters['date'])
                ->where('end_date', '>=', $filters['date']);
        }

        if ($isAdmin || $isTeamLead) {
            $userIds = $this->toList($filters['user_id'] ?? null);
            if (count($userIds) > 0) {
                $query->whereIn('user_id', $userIds);
            }

            if (filled($filters['employee_name'] ?? null)) {
                $employeeName = $filters['employee_name'];
                $query->whereHas('user', fn ($q) => $q->searchName($employeeName));
            }
        }

        $campaigns = $this->toList($filters['campaign_department'] ?? null);
        if (count($campaigns) > 0) {
            $query->whereIn('campaign_department', $campaigns);
        }

        return $query;
    }

    /**
     * Limit to cross-year VL requests when the cross-year filter is on.
     *
     * @param  array<string, mixed>  $filters
     */
    public function applyCrossYear(Builder $query, array $filters): Builder
    {
        if (filter_var($filters['cross_year'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $query->crossYear();
        }

        return $query;
    }

    /**
     * Apply a status tab: a plain status, "upcoming", or "has_absence".
     */
    public function applyStatus(Builder $query, ?string $status): Builder
    {
        if (blank($status)) {
            return $query;
        }

        $today = now()->toDateString();

        return match ($status) {
            'upcoming' => $query->where('status', 'pending')
                ->whereBetween('start_date', [$today, now()->addDays(self::UPCOMING_DAYS)->toDateString()]),
            'has_absence' => $query->withAbsenceBeforeLeave()->where('start_date', '>=', $today),
            default => $query->byStatus($status),
        };
    }

    /**
     * Fully filtered query, as shown on the list for the given filters.
     *
     * @param  array<string, mixed>  $filters
     */
    public function filteredQuery(User $user, array $filters): Builder
    {
        $query = $this->applyCrossYear($this->baseQuery($user, $filters), $filters);

        return $this->applyStatus($query, $filters['status'] ?? null);
    }

    protected function applyPeriod(Builder $query, ?string $period): void
    {
        if (blank($period)) {
            return;
        }

        $today = now()->toDateString();

        match ($period) {
            'upcoming' => $query->where('start_date', '>=', $today),
            'past' => $query->where('end_date', '<', $today),
            'this_month' => $this->applyOverlap(
                $query,
                now()->startOfMonth()->toDateString(),
                now()->endOfMonth()->toDateString()
            ),
            'this_week' => $this->applyOverlap(
                $query,
                now()->startOfWeek()->toDateString(),
                now()->endOfWeek()->toDateString()
            ),
            default => null,
        };
    }

    protected function applyOverlap(Builder $query, string $rangeStart, string $rangeEnd): void
    {
        $query->where(function ($q) use ($rangeStart, $rangeEnd) {
            $q->whereBetween('start_date', [$rangeStart, $rangeEnd])
                ->orWhereBetween('end_date', [$rangeStart, $rangeEnd])
                ->orWhere(function ($q2) use ($rangeStart, $rangeEnd) {
                    $q2->where('start_date', '<=', $rangeStart)
                        ->where('end_date', '>=', $rangeEnd);
                });
        });
    }

    /**
     * Normalize a single value, CSV string, or array filter into a list.
     *
     * @return array<int, mixed>
     */
    protected function toList(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }

        return array_filter(explode(',', (string) $value));
    }
}
