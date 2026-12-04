<?php

namespace Tests\Feature;

use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Visit\VisitTestCase;

/** DS-7: the Panel space shows only what the person's own Panel pages already show. */
class PanelSpaceTest extends VisitTestCase
{
    public function test_a_panel_officer_sees_the_claim_widgets_links_and_primary_action(): void
    {
        $this->selectBranch($this->actor('panel_officer'));

        $this->get('/spaces/panel')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('Spaces/Show')
            ->where('panel.toClaim.total', 0)
            ->where('panel.toClaim.rows', [])
            ->where('panel.followUp.total', 0)
            ->where('panel.primaryAction', ['title' => 'Open Panel Claims', 'href' => '/panel-claims'])
            ->has('panel.links')
            ->where('irisExamples', []));
    }

    public function test_a_report_only_viewer_gets_the_summary_link_and_no_claim_widgets(): void
    {
        // PCA-1: the Director now handles claims, so a report-only viewer is a CA given only the Panel summary report.
        $viewer = $this->actor('ca');
        $viewer->givePermissionTo('reports.panel_summary.view.branch');
        $this->selectBranch($viewer);

        $props = $this->get('/spaces/panel')->assertOk()->viewData('page')['props'];
        $this->assertNull($props['panel']['toClaim']);
        $this->assertNull($props['panel']['followUp']);
        $this->assertNotContains(['title' => 'Panel summary', 'href' => '/reports/panel-summary'], $props['panel']['links']);
        $this->assertSame('/reports/panel-summary', $props['panel']['primaryAction']['href']);
        $this->assertSame('Claims are handled by Panel Officers. This space shows reports and payment corrections.', $props['panel']['note']);
    }

    public function test_a_ca_is_refused_the_space(): void
    {
        $this->selectBranch($this->actor('ca'));
        $this->get('/spaces/panel')->assertForbidden();
    }
}
