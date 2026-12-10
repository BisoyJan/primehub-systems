<?php

namespace Tests\Feature\Station;

use App\Models\Campaign;
use App\Models\EmployeeSchedule;
use App\Models\PcSpec;
use App\Models\PcTransfer;
use App\Models\Site;
use App\Models\Station;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class StationCrudTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Site $site;

    private Campaign $campaign;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create([
            'role' => 'Admin',
            'is_approved' => true,
        ]);

        $this->site = Site::factory()->create(['name' => 'Test Site']);
        $this->campaign = Campaign::factory()->create(['name' => 'Test Campaign']);
    }

    #[Test]
    public function station_index_page_can_be_rendered(): void
    {
        $response = $this->actingAs($this->admin)->get(route('stations.index'));

        $response->assertStatus(200);
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Station/Index')
            ->has('stations.data')
            ->has('filters')
            ->has('allStations')
        );
    }

    #[Test]
    public function station_index_displays_stations_with_relationships(): void
    {
        $pcSpec = PcSpec::factory()->create();
        $station = Station::factory()->create([
            'site_id' => $this->site->id,
            'campaign_id' => $this->campaign->id,
            'pc_spec_id' => $pcSpec->id,
            'station_number' => 'TEST001',
        ]);

        $response = $this->actingAs($this->admin)->get(route('stations.index'));

        $response->assertInertia(fn (Assert $page) => $page
            ->component('Station/Index')
            ->has('stations.data', 1)
            ->has('stations.data.0', fn (Assert $item) => $item
                ->where('id', $station->id)
                ->where('station_number', 'TEST001')
                ->has('site')
                ->has('campaign')
                ->has('pc_spec_details')
                ->etc()
            )
        );
    }

    #[Test]
    public function station_create_page_can_be_rendered(): void
    {
        $response = $this->actingAs($this->admin)->get(route('stations.create'));

        $response->assertStatus(200);
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Station/Create')
            ->has('sites')
            ->has('campaigns')
            ->has('pcSpecs')
        );
    }

    #[Test]
    public function station_can_be_created_with_valid_data(): void
    {
        $response = $this->actingAs($this->admin)->post(route('stations.store'), [
            'site_id' => $this->site->id,
            'campaign_id' => $this->campaign->id,
            'station_number' => 'TEST001',
            'status' => 'Active',
            'monitor_type' => 'single',
        ]);

        $this->assertDatabaseHas('stations', [
            'site_id' => $this->site->id,
            'campaign_id' => $this->campaign->id,
            'station_number' => 'TEST001',
            'status' => 'Active',
            'monitor_type' => 'single',
        ]);

        $response->assertSessionHas('flash.message', 'Station saved');
        $response->assertSessionHas('flash.type', 'success');
    }

    #[Test]
    public function station_creation_requires_site_id(): void
    {
        $response = $this->actingAs($this->admin)->post(route('stations.store'), [
            'campaign_id' => $this->campaign->id,
            'station_number' => 'TEST001',
            'status' => 'Active',
            'monitor_type' => 'single',
        ]);

        $response->assertSessionHasErrors('site_id');
    }

    #[Test]
    public function station_creation_allows_empty_campaign_id(): void
    {
        $response = $this->actingAs($this->admin)->post(route('stations.store'), [
            'site_id' => $this->site->id,
            'station_number' => 'TEST001',
            'status' => 'Active',
            'monitor_type' => 'single',
        ]);

        $response->assertSessionDoesntHaveErrors('campaign_id');
    }

    #[Test]
    public function station_number_must_be_unique(): void
    {
        Station::factory()->create([
            'site_id' => $this->site->id,
            'campaign_id' => $this->campaign->id,
            'station_number' => 'TEST001',
        ]);

        $response = $this->actingAs($this->admin)->post(route('stations.store'), [
            'site_id' => $this->site->id,
            'campaign_id' => $this->campaign->id,
            'station_number' => 'TEST001',
            'status' => 'Active',
            'monitor_type' => 'single',
        ]);

        $response->assertSessionHasErrors('station_number');
    }

    #[Test]
    public function station_can_be_created_with_pc_spec(): void
    {
        $pcSpec = PcSpec::factory()->create();

        $response = $this->actingAs($this->admin)->post(route('stations.store'), [
            'site_id' => $this->site->id,
            'campaign_id' => $this->campaign->id,
            'station_number' => 'TEST001',
            'status' => 'Active',
            'monitor_type' => 'single',
            'pc_spec_id' => $pcSpec->id,
        ]);

        $this->assertDatabaseHas('stations', [
            'station_number' => 'TEST001',
            'pc_spec_id' => $pcSpec->id,
        ]);
    }

    #[Test]
    public function station_edit_page_can_be_rendered(): void
    {
        $station = Station::factory()->create([
            'site_id' => $this->site->id,
            'campaign_id' => $this->campaign->id,
        ]);

        $response = $this->actingAs($this->admin)->get(route('stations.edit', $station));

        $response->assertStatus(200);
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Station/Edit')
            ->has('station')
            ->has('sites')
            ->has('campaigns')
        );
    }

    #[Test]
    public function station_can_be_updated(): void
    {
        $station = Station::factory()->create([
            'site_id' => $this->site->id,
            'campaign_id' => $this->campaign->id,
            'station_number' => 'TEST001',
            'status' => 'Active',
        ]);

        $newSite = Site::factory()->create(['name' => 'New Site']);

        $response = $this->actingAs($this->admin)->put(route('stations.update', $station), [
            'site_id' => $newSite->id,
            'campaign_id' => $this->campaign->id,
            'station_number' => 'TEST002',
            'status' => 'Inactive',
            'monitor_type' => 'single',
        ]);

        $this->assertDatabaseHas('stations', [
            'id' => $station->id,
            'site_id' => $newSite->id,
            'station_number' => 'TEST002',
            'status' => 'Inactive',
        ]);
    }

    #[Test]
    public function station_can_be_deleted(): void
    {
        $station = Station::factory()->create([
            'site_id' => $this->site->id,
            'campaign_id' => $this->campaign->id,
        ]);

        $response = $this->actingAs($this->admin)->delete(route('stations.destroy', $station));

        $this->assertDatabaseMissing('stations', ['id' => $station->id]);
        $response->assertSessionHas('flash.message', 'Station deleted');
    }

    #[Test]
    public function multiple_stations_can_be_bulk_deleted(): void
    {
        $stationDeleter = User::factory()->create([
            'role' => 'IT',
            'is_approved' => true,
        ]);

        $stations = Station::factory()->count(3)->create([
            'site_id' => $this->site->id,
            'campaign_id' => $this->campaign->id,
        ]);

        $response = $this->actingAs($stationDeleter)->delete(route('stations.bulkDelete'), [
            'ids' => $stations->pluck('id')->toArray(),
        ]);

        foreach ($stations as $station) {
            $this->assertDatabaseMissing('stations', ['id' => $station->id]);
        }
        $response->assertSessionHas('flash.message', 'Deleted 3 stations.');
    }

    #[Test]
    public function bulk_delete_requires_at_least_one_id(): void
    {
        $stationDeleter = User::factory()->create([
            'role' => 'IT',
            'is_approved' => true,
        ]);

        $response = $this->actingAs($stationDeleter)->delete(route('stations.bulkDelete'), [
            'ids' => [],
        ]);

        $response->assertSessionHasErrors('ids');
    }

    #[Test]
    public function bulk_delete_skips_station_with_transfer_history_by_default(): void
    {
        $stationDeleter = User::factory()->create([
            'role' => 'IT',
            'is_approved' => true,
        ]);

        $station = Station::factory()->create([
            'site_id' => $this->site->id,
            'campaign_id' => $this->campaign->id,
        ]);
        PcTransfer::factory()->create(['to_station_id' => $station->id]);

        $response = $this->actingAs($stationDeleter)->delete(route('stations.bulkDelete'), [
            'ids' => [$station->id],
        ]);

        $this->assertDatabaseHas('stations', ['id' => $station->id]);
        $response->assertSessionHas('flash.message', 'Deleted 0 stations. Skipped 1 station with existing transfer history.');
    }

    #[Test]
    public function bulk_delete_with_force_removes_station_and_its_transfer_history(): void
    {
        $stationDeleter = User::factory()->create([
            'role' => 'IT',
            'is_approved' => true,
        ]);

        $station = Station::factory()->create([
            'site_id' => $this->site->id,
            'campaign_id' => $this->campaign->id,
        ]);
        $transfer = PcTransfer::factory()->create(['to_station_id' => $station->id]);

        $response = $this->actingAs($stationDeleter)->delete(route('stations.bulkDelete'), [
            'ids' => [$station->id],
            'force' => true,
        ]);

        $this->assertDatabaseMissing('stations', ['id' => $station->id]);
        $this->assertDatabaseMissing('pc_transfers', ['id' => $transfer->id]);
        $response->assertSessionHas('flash.message', 'Deleted 1 station.');
    }

    #[Test]
    public function station_index_can_be_filtered_by_site(): void
    {
        $site1 = Site::factory()->create(['name' => 'Site 1']);
        $site2 = Site::factory()->create(['name' => 'Site 2']);

        Station::factory()->create([
            'site_id' => $site1->id,
            'campaign_id' => $this->campaign->id,
            'station_number' => 'SITE1-001',
        ]);

        Station::factory()->create([
            'site_id' => $site2->id,
            'campaign_id' => $this->campaign->id,
            'station_number' => 'SITE2-001',
        ]);

        $response = $this->actingAs($this->admin)->get(route('stations.index', ['site' => $site1->id]));

        $response->assertInertia(fn (Assert $page) => $page
            ->component('Station/Index')
            ->has('stations.data', 1)
            ->where('stations.data.0.station_number', 'SITE1-001')
        );
    }

    #[Test]
    public function station_index_filters_station_number_range_within_the_selected_site(): void
    {
        $otherSite = Site::factory()->create(['name' => 'Other Site']);

        foreach (['5E', '6E', '7E', '8E', '9E'] as $stationNumber) {
            Station::factory()->create(['site_id' => $this->site->id, 'station_number' => $stationNumber]);
        }
        Station::factory()->create(['site_id' => $otherSite->id, 'station_number' => '7E']);

        $response = $this->actingAs($this->admin)->get(route('stations.index', [
            'site' => $this->site->id,
            'station_number_from' => '6E',
            'station_number_to' => '8E',
        ]));

        $response->assertInertia(fn (Assert $page) => $page
            ->component('Station/Index')
            ->where('stations.data', fn ($stations) => collect($stations)
                ->pluck('station_number')
                ->sort()
                ->values()
                ->all() === ['6E', '7E', '8E']
            )
        );
    }

    #[Test]
    public function station_index_ignores_station_number_range_without_a_site(): void
    {
        foreach (['5E', '6E', '7E'] as $stationNumber) {
            Station::factory()->create(['site_id' => $this->site->id, 'station_number' => $stationNumber]);
        }

        $response = $this->actingAs($this->admin)->get(route('stations.index', [
            'station_number_from' => '6',
            'station_number_to' => '6',
        ]));

        $response->assertInertia(fn (Assert $page) => $page
            ->component('Station/Index')
            ->has('stations.data', 3)
            ->where('allStations.0.site_id', $this->site->id)
        );
    }

    #[Test]
    public function station_index_can_be_filtered_by_campaign(): void
    {
        $campaign1 = Campaign::factory()->create(['name' => 'Campaign 1']);
        $campaign2 = Campaign::factory()->create(['name' => 'Campaign 2']);

        Station::factory()->create([
            'site_id' => $this->site->id,
            'campaign_id' => $campaign1->id,
            'station_number' => 'CAMP1-001',
        ]);

        Station::factory()->create([
            'site_id' => $this->site->id,
            'campaign_id' => $campaign2->id,
            'station_number' => 'CAMP2-001',
        ]);

        $response = $this->actingAs($this->admin)->get(route('stations.index', ['campaign' => $campaign1->id]));

        $response->assertInertia(fn (Assert $page) => $page
            ->component('Station/Index')
            ->has('stations.data', 1)
            ->where('stations.data.0.station_number', 'CAMP1-001')
        );
    }

    #[Test]
    public function station_index_can_filter_by_station_ids(): void
    {
        $station1 = Station::factory()->create([
            'site_id' => $this->site->id,
            'campaign_id' => $this->campaign->id,
            'station_number' => 'SEARCH001',
        ]);

        Station::factory()->create([
            'site_id' => $this->site->id,
            'campaign_id' => $this->campaign->id,
            'station_number' => 'OTHER002',
        ]);

        $response = $this->actingAs($this->admin)->get(route('stations.index', ['station_ids' => [$station1->id]]));

        $response->assertInertia(fn (Assert $page) => $page
            ->component('Station/Index')
            ->has('stations.data', 1)
            ->where('stations.data.0.station_number', 'SEARCH001')
        );
    }

    #[Test]
    public function station_index_shows_all_when_no_filters(): void
    {
        Station::factory()->create([
            'site_id' => $this->site->id,
            'campaign_id' => $this->campaign->id,
            'station_number' => 'ST001',
        ]);

        Station::factory()->create([
            'site_id' => $this->site->id,
            'campaign_id' => $this->campaign->id,
            'station_number' => 'ST002',
        ]);

        $response = $this->actingAs($this->admin)->get(route('stations.index'));

        $response->assertInertia(fn (Assert $page) => $page
            ->component('Station/Index')
            ->has('stations.data', 2)
            ->has('allStations', 2)
        );
    }

    #[Test]
    public function unauthorized_users_cannot_access_station_management(): void
    {
        $user = User::factory()->create([
            'role' => 'Agent',
            'is_approved' => true,
        ]);

        // Create schedule for user (required by EnsureUserHasSchedule middleware)
        EmployeeSchedule::factory()->create([
            'user_id' => $user->id,
            'site_id' => Site::factory()->create()->id,
            'campaign_id' => Campaign::factory()->create()->id,
            'is_active' => true,
        ]);

        $response = $this->actingAs($user)->get(route('stations.index'));

        $response->assertStatus(403);
    }
}
