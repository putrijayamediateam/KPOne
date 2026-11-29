<?php

namespace Tests\Feature\Compliance;

use App\Domain\Organisation\Compliance\Services\LicenceService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Visit\VisitTestCase;

/** Stage 3: the left navigation of /clinic-compliance shows counts worked out from the licence rows already read. Synthetic data. */
class NavCountsTest extends VisitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(LicenceService::DISK);
        $this->travelTo(CarbonImmutable::parse('2027-03-08 09:00', $this->branch->timezone));
    }

    public function test_nav_counts_cover_every_licence_and_those_needing_attention(): void
    {
        $this->selectBranch($this->actor('director'));
        $this->get(route('clinic-compliance.index'))->assertInertia(fn (Assert $page) => $page->where('compliance.navCounts', ['overview' => 0, 'licences' => 0]));

        // A licence is one record per type and branch, so each date below needs its own type.
        foreach (['2027-03-01' => 'Clinic registration', '2027-04-01' => 'X-ray licence', '2028-03-01' => 'Waste licence'] as $expires => $name) {
            $this->post(route('clinic-compliance.types.save'), ['name' => $name, 'expires' => true, 'warn_from_days' => 60, 'idempotency_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
            $type = (string) DB::table('compliance_licence_types')->where('name', $name)->value('public_id');
            $this->post(route('clinic-compliance.licences.store'), ['type_id' => $type, 'branch_id' => $this->branch->id, 'issued_on' => '2026-01-01', 'expires_on' => $expires, 'reference' => 'LIC-'.$expires, 'idempotency_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        }

        // One expired and one expiring soon need attention; all three licences are counted, on any tab.
        $this->get(route('clinic-compliance.index', ['tab' => 'fridge']))->assertOk()->assertInertia(fn (Assert $page) => $page->where('compliance.navCounts', ['overview' => 2, 'licences' => 3]));
    }

    public function test_a_fridge_only_user_gets_no_counts(): void
    {
        $this->selectBranch($this->actor('ca'));
        $this->get(route('clinic-compliance.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('compliance.navCounts', null));
    }
}
