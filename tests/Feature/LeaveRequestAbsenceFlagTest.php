<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureUserHasSchedule;
use App\Models\AttendancePoint;
use App\Models\Campaign;
use App\Models\EmployeeSchedule;
use App\Models\LeaveRequest;
use App\Models\Site;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class LeaveRequestAbsenceFlagTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<string> */
    private array $exportJobIds = [];

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->withoutMiddleware([
            ValidateCsrfToken::class,
            EnsureUserHasSchedule::class,
        ]);
        $this->travelTo(Carbon::parse('2026-12-10 09:00:00'));
    }

    protected function tearDown(): void
    {
        foreach ($this->exportJobIds as $jobId) {
            foreach (glob(storage_path("app/temp/leave_requests_export_*_{$jobId}.xlsx")) ?: [] as $file) {
                @unlink($file);
            }
        }

        parent::tearDown();
    }

    private function createUser(string $role): User
    {
        return User::factory()->create([
            'role' => $role,
            'is_approved' => true,
            'hired_date' => now()->subYears(2),
        ]);
    }

    private function createAgent(?Campaign $campaign = null): User
    {
        $agent = $this->createUser('Agent');

        EmployeeSchedule::factory()->create([
            'user_id' => $agent->id,
            'site_id' => Site::factory()->create()->id,
            'campaign_id' => ($campaign ?? Campaign::factory()->create())->id,
            'is_active' => true,
        ]);

        return $agent;
    }

    private function leave(User $user, string $startDate, array $overrides = []): LeaveRequest
    {
        return LeaveRequest::factory()->create(array_merge([
            'user_id' => $user->id,
            'leave_type' => 'VL',
            'status' => 'pending',
            'start_date' => $startDate,
            'end_date' => $startDate,
            'days_requested' => 1,
        ], $overrides));
    }

    private function wholeDayAbsence(User $user, string $date): AttendancePoint
    {
        return AttendancePoint::factory()->ncns()->onDate($date)->create([
            'user_id' => $user->id,
            'attendance_id' => null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function props(TestResponse $response): array
    {
        return json_decode(json_encode($response->viewData('page')), true)['props'];
    }

    /**
     * @return array<int, list<string>> Absence dates keyed by leave request id
     */
    private function indexAbsenceDates(User $actingAs, array $params = []): array
    {
        $response = $this->actingAs($actingAs)->get(route('leave-requests.index', $params))->assertOk();

        return collect($this->props($response)['leaveRequests']['data'])
            ->mapWithKeys(fn (array $row) => [$row['id'] => $row['recent_absence_dates']])
            ->all();
    }

    /**
     * @return list<array<int, mixed>> Data rows of the downloaded export, without the header
     */
    private function exportRows(User $actingAs, array $filters = []): array
    {
        $jobId = $this->actingAs($actingAs)
            ->postJson(route('leave-requests.export.start'), $filters)
            ->assertOk()
            ->json('jobId');
        $this->exportJobIds[] = $jobId;

        $this->getJson(route('leave-requests.export.progress', $jobId))
            ->assertOk()
            ->assertJson([
                'finished' => true,
                'error' => false,
                'downloadUrl' => route('leave-requests.export.download', $jobId, false),
            ]);

        $download = $this->get(route('leave-requests.export.download', $jobId))->assertOk();
        $rows = IOFactory::load($download->baseResponse->getFile()->getPathname())
            ->getActiveSheet()
            ->toArray();

        return array_slice($rows, 1);
    }

    #[Test]
    public function it_flags_a_leave_with_a_whole_day_absence_before_the_leave_start(): void
    {
        $admin = $this->createUser('Admin');
        $agent = $this->createAgent();
        $cleanAgent = $this->createAgent();

        $flagged = $this->leave($agent, '2026-12-15', ['created_at' => '2026-11-20 08:00:00']);
        $this->wholeDayAbsence($agent, '2026-12-06');
        $unflagged = $this->leave($cleanAgent, '2026-12-15');

        $absenceDates = $this->indexAbsenceDates($admin);
        $this->assertSame(['2026-12-06'], $absenceDates[$flagged->id]);
        $this->assertSame([], $absenceDates[$unflagged->id]);

        $this->actingAs($admin)
            ->get(route('leave-requests.index', ['status' => 'has_absence']))
            ->assertInertia(fn ($page) => $page
                ->where('statusCounts.has_absence', 1)
                ->where('statusCounts.all', 2)
                ->has('leaveRequests.data', 1)
                ->where('leaveRequests.data.0.id', $flagged->id)
            );
    }

    #[Test]
    public function it_only_counts_absences_inside_the_thirty_days_before_the_start_date(): void
    {
        $admin = $this->createUser('Admin');
        $absenceDatesByCase = [
            'thirty_days_before' => '2026-11-15',
            'thirty_one_days_before' => '2026-11-14',
            'on_start_date' => '2026-12-15',
        ];

        $leaves = [];
        foreach ($absenceDatesByCase as $case => $absenceDate) {
            $agent = $this->createAgent();
            $this->wholeDayAbsence($agent, $absenceDate);
            $leaves[$case] = $this->leave($agent, '2026-12-15');
        }

        $absenceDates = $this->indexAbsenceDates($admin);

        $this->assertSame(['2026-11-15'], $absenceDates[$leaves['thirty_days_before']->id]);
        $this->assertSame([], $absenceDates[$leaves['thirty_one_days_before']->id]);
        $this->assertSame([], $absenceDates[$leaves['on_start_date']->id]);
        $this->assertSame(
            [$leaves['thirty_days_before']->id],
            array_keys($this->indexAbsenceDates($admin, ['status' => 'has_absence']))
        );
    }

    #[Test]
    public function it_counts_excused_whole_day_absences_but_not_expired_or_partial_ones(): void
    {
        $admin = $this->createUser('Admin');

        $excusedAgent = $this->createAgent();
        AttendancePoint::factory()->ncns()->onDate('2026-12-06')->excused($admin)->create([
            'user_id' => $excusedAgent->id,
            'attendance_id' => null,
        ]);
        $excused = $this->leave($excusedAgent, '2026-12-15');

        $expiredAgent = $this->createAgent();
        AttendancePoint::factory()->ncns()->onDate('2026-12-06')->expiredSro()->create([
            'user_id' => $expiredAgent->id,
            'attendance_id' => null,
        ]);
        $expired = $this->leave($expiredAgent, '2026-12-15');

        $halfDayAgent = $this->createAgent();
        AttendancePoint::factory()->halfDayAbsence()->onDate('2026-12-06')->create([
            'user_id' => $halfDayAgent->id,
            'attendance_id' => null,
        ]);
        $halfDay = $this->leave($halfDayAgent, '2026-12-15');

        $absenceDates = $this->indexAbsenceDates($admin);

        $this->assertSame(['2026-12-06'], $absenceDates[$excused->id]);
        $this->assertSame([], $absenceDates[$expired->id]);
        $this->assertSame([], $absenceDates[$halfDay->id]);
        $this->assertSame([$excused->id], array_keys($this->indexAbsenceDates($admin, ['status' => 'has_absence'])));
    }

    #[Test]
    public function it_only_flags_pending_or_approved_vl_and_upto_requests(): void
    {
        $admin = $this->createUser('Admin');
        $agent = $this->createAgent();
        $this->wholeDayAbsence($agent, '2026-12-06');

        $upto = $this->leave($agent, '2026-12-15', ['leave_type' => 'UPTO', 'status' => 'approved']);
        $sickLeave = $this->leave($agent, '2026-12-16', ['leave_type' => 'SL']);
        $denied = $this->leave($agent, '2026-12-17', ['status' => 'denied']);
        $cancelled = $this->leave($agent, '2026-12-18', ['status' => 'cancelled']);

        $absenceDates = $this->indexAbsenceDates($admin);

        $this->assertSame(['2026-12-06'], $absenceDates[$upto->id]);
        $this->assertSame([], $absenceDates[$sickLeave->id]);
        $this->assertSame([], $absenceDates[$denied->id]);
        $this->assertSame([], $absenceDates[$cancelled->id]);
        $this->assertSame([$upto->id], array_keys($this->indexAbsenceDates($admin, ['status' => 'has_absence'])));
    }

    #[Test]
    public function a_leave_that_already_started_keeps_the_badge_but_leaves_the_has_absence_tab(): void
    {
        $admin = $this->createUser('Admin');
        $agent = $this->createAgent();
        $this->wholeDayAbsence($agent, '2026-12-01');
        $started = $this->leave($agent, '2026-12-08', ['status' => 'approved']);

        $this->assertSame(['2026-12-01'], $this->indexAbsenceDates($admin)[$started->id]);

        $this->actingAs($admin)
            ->get(route('leave-requests.index', ['status' => 'has_absence']))
            ->assertInertia(fn ($page) => $page
                ->where('statusCounts.has_absence', 0)
                ->has('leaveRequests.data', 0)
            );
    }

    #[Test]
    public function an_agent_only_sees_the_flag_on_their_own_requests(): void
    {
        $agent = $this->createAgent();
        $otherAgent = $this->createAgent();
        $this->wholeDayAbsence($agent, '2026-12-06');
        $this->wholeDayAbsence($otherAgent, '2026-12-06');
        $own = $this->leave($agent, '2026-12-15');
        $this->leave($otherAgent, '2026-12-15');

        $this->actingAs($agent)
            ->get(route('leave-requests.index', ['status' => 'has_absence']))
            ->assertInertia(fn ($page) => $page
                ->where('statusCounts.has_absence', 1)
                ->has('leaveRequests.data', 1)
                ->where('leaveRequests.data.0.id', $own->id)
                ->where('leaveRequests.data.0.recent_absence_dates', ['2026-12-06'])
            );
    }

    #[Test]
    public function show_page_reports_absences_before_an_upto_leave_and_ignores_later_ones(): void
    {
        $admin = $this->createUser('Admin');
        $agent = $this->createAgent();
        $this->wholeDayAbsence($agent, '2026-12-06');
        $this->wholeDayAbsence($agent, '2026-12-20');
        $upto = $this->leave($agent, '2026-12-15', ['leave_type' => 'UPTO']);

        $this->actingAs($admin)
            ->get(route('leave-requests.show', $upto))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('absenceWindowInfo.within_window', true)
                ->where('absenceWindowInfo.absence_dates', ['2026-12-06'])
                ->where('absenceWindowInfo.last_absence_date', '2026-12-06')
                ->where('absenceWindowInfo.window_end_date', '2027-01-05')
            );
    }

    #[Test]
    public function show_page_does_not_warn_when_the_only_absence_is_after_the_leave_start(): void
    {
        $admin = $this->createUser('Admin');
        $agent = $this->createAgent();
        $this->wholeDayAbsence($agent, '2026-12-05');
        $vacationLeave = $this->leave($agent, '2026-12-01', ['status' => 'approved']);

        $this->actingAs($admin)
            ->get(route('leave-requests.show', $vacationLeave))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('absenceWindowInfo.within_window', false)
                ->where('absenceWindowInfo.absence_dates', [])
            );
    }

    #[Test]
    public function create_page_receives_the_employees_whole_day_absence_dates(): void
    {
        $agent = $this->createAgent();
        $this->wholeDayAbsence($agent, '2026-12-06');
        AttendancePoint::factory()->halfDayAbsence()->onDate('2026-12-07')->create([
            'user_id' => $agent->id,
            'attendance_id' => null,
        ]);

        $this->actingAs($agent)
            ->get(route('leave-requests.create'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('FormRequest/Leave/Create')
                ->where('wholeDayAbsenceDates', ['2026-12-06'])
            );
    }

    #[Test]
    public function calendar_shows_absence_dates_to_reviewers_and_only_own_dates_to_agents(): void
    {
        $admin = $this->createUser('Admin');
        $campaign = Campaign::factory()->create();
        $agent = $this->createAgent($campaign);
        $teammate = $this->createAgent($campaign);
        $this->wholeDayAbsence($agent, '2026-12-06');
        $this->wholeDayAbsence($teammate, '2026-12-06');
        $own = $this->leave($agent, '2026-12-15');
        $teammateLeave = $this->leave($teammate, '2026-12-16');

        $calendarDates = fn (User $actingAs): array => collect(
            $this->props($this->actingAs($actingAs)->get(route('leave-requests.calendar'))->assertOk())['leaves']
        )->mapWithKeys(fn (array $leave) => [$leave['id'] => $leave['recent_absence_dates']])->all();

        $this->assertSame(
            [$own->id => ['2026-12-06'], $teammateLeave->id => ['2026-12-06']],
            $calendarDates($admin)
        );
        $this->assertSame(
            [$own->id => ['2026-12-06'], $teammateLeave->id => []],
            $calendarDates($agent)
        );
    }

    #[Test]
    public function export_marks_flagged_requests_and_respects_the_has_absence_filter(): void
    {
        $admin = $this->createUser('Admin');
        $agent = $this->createAgent();
        $cleanAgent = $this->createAgent();
        $this->wholeDayAbsence($agent, '2026-12-06');
        $this->leave($agent, '2026-12-15');
        $this->leave($cleanAgent, '2026-12-16');
        $this->leave($cleanAgent, '2026-12-17', ['leave_type' => 'SL']);

        $rows = $this->exportRows($admin);

        $this->assertSame(
            [
                [$agent->name, 'VL', '2026-12-15', 'Yes', '2026-12-06'],
                [$cleanAgent->name, 'VL', '2026-12-16', 'No', null],
                [$cleanAgent->name, 'SL', '2026-12-17', 'N/A', null],
            ],
            array_map(fn (array $row) => [$row[0], $row[2], $row[3], $row[9], $row[10]], $rows)
        );

        $flaggedRows = $this->exportRows($admin, ['status' => 'has_absence']);

        $this->assertCount(1, $flaggedRows);
        $this->assertSame($agent->name, $flaggedRows[0][0]);
    }

    #[Test]
    public function export_is_limited_to_users_who_can_view_all_leave_requests(): void
    {
        $this->actingAs($this->createAgent())
            ->postJson(route('leave-requests.export.start'))
            ->assertForbidden();

        $this->actingAs($this->createUser('Team Lead'))
            ->postJson(route('leave-requests.export.start'))
            ->assertForbidden();
    }

    #[Test]
    public function export_progress_and_download_are_limited_to_the_user_who_started_it(): void
    {
        $admin = $this->createUser('Admin');
        $otherAdmin = $this->createUser('Admin');
        $this->leave($this->createAgent(), '2026-12-15');

        $jobId = $this->actingAs($admin)
            ->postJson(route('leave-requests.export.start'))
            ->assertOk()
            ->json('jobId');
        $this->exportJobIds[] = $jobId;

        $this->actingAs($otherAdmin)
            ->getJson(route('leave-requests.export.progress', $jobId))
            ->assertForbidden();
        $this->actingAs($otherAdmin)
            ->get(route('leave-requests.export.download', $jobId))
            ->assertForbidden();
    }
}
