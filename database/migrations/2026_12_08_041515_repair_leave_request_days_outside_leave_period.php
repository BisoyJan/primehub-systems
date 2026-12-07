<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Remove per-day status rows left outside their leave request's period by
     * date edits that did not rebuild them.
     *
     * Pending SL/VL/LOA requests are affected when the dates were edited after
     * an approver pre-assigned the statuses. Their remaining rows and HR/Admin
     * approvals belong to the old dates, so both are cleared for a fresh review.
     */
    public function up(): void
    {
        $strayDays = DB::table('leave_request_days as days')
            ->join('leave_requests as requests', 'requests.id', '=', 'days.leave_request_id')
            ->where(function ($query) {
                $query->whereColumn('days.date', '<', 'requests.start_date')
                    ->orWhereColumn('days.date', '>', 'requests.end_date');
            })
            ->get(['days.id', 'days.leave_request_id', 'requests.status', 'requests.leave_type']);

        if ($strayDays->isEmpty()) {
            return;
        }

        $pendingRequestIds = $strayDays
            ->filter(fn ($day) => $day->status === 'pending' && in_array($day->leave_type, ['SL', 'VL', 'LOA']))
            ->pluck('leave_request_id')
            ->unique()
            ->values();

        DB::transaction(function () use ($strayDays, $pendingRequestIds) {
            DB::table('leave_request_days')->whereIn('id', $strayDays->pluck('id'))->delete();

            if ($pendingRequestIds->isEmpty()) {
                return;
            }

            DB::table('leave_request_days')->whereIn('leave_request_id', $pendingRequestIds)->delete();

            DB::table('leave_requests')->whereIn('id', $pendingRequestIds)->update([
                'hr_approved_by' => null,
                'hr_approved_at' => null,
                'hr_review_notes' => null,
                'admin_approved_by' => null,
                'admin_approved_at' => null,
                'admin_review_notes' => null,
                'updated_at' => now(),
            ]);
        });
    }

    /**
     * The removed rows and approvals were invalid and cannot be restored.
     */
    public function down(): void {}
};
