<?php

namespace Tests\Feature\DepartmentSpace;

use App\Domain\DepartmentSpace\RoleHomeFrontDesk;
use App\Domain\MyDay\MyRoutineService;
use App\Domain\Queue\Services\QueueEntryService;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Visit\VisitTestCase;

/**
 * CL3 CA home: the Clinic Assistant's My day carries the demo layout and the "Right now" block, built only from the boards' own
 * services; other roles keep the default layout and get no block. Patients show as a short name and a queue number only.
 */
final class RoleHomeFrontDeskTest extends VisitTestCase
{
    public function test_a_ca_gets_the_ca_layout_with_zero_figures_on_an_empty_day(): void
    {
        $ca = $this->actor('ca');
        $this->selectBranch($ca);
        $this->get(route('my-day'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('layout', 'ca')
            ->where('caNow.branchName', $this->branch->name)
            ->where('caNow.waiting.count', 0)
            ->where('caNow.waiting.longestMinutes', null)
            ->where('caNow.waiting.rows', [])
            ->where('caNow.withDoctor.count', 0)
            ->where('caNow.inTreatment.count', 0)
            ->has('caNow.boardHref')
            ->has('leave'));
    }

    public function test_a_waiting_patient_shows_with_a_short_name_and_the_doctor_the_board_prints(): void
    {
        $ca = $this->actor('ca');
        $doctor = $this->actor('resident_doctor');
        $visit = $this->register($ca, $this->patient($ca, ['full_name' => 'Ahmad Ismail bin Ali']), ['visit_type' => 'consultation', 'assigned_doctor_user_id' => $doctor->id, 'visit_reason' => 'Synthetic reason']);
        app(QueueEntryService::class)->enter($ca, $visit, ['expected_branch_id' => $this->branch->id, 'visit_lock_version' => $visit->lock_version]);

        $this->selectBranch($ca);
        $response = $this->get(route('my-day'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('caNow.waiting.count', 1)
            ->where('caNow.waiting.rows.0.doctor', $doctor->name)
            ->where('caNow.waiting.rows.0.minutes', 0)
            ->where('caNow.waiting.averageMinutes', 0));
        $this->assertStringNotContainsString('Ismail', (string) json_encode($response->viewData('page')['props']['caNow']));
    }

    public function test_other_roles_keep_the_default_layout_and_no_ca_block(): void
    {
        foreach (['resident_doctor', 'ca_supervisor', 'director'] as $role) {
            $actor = $this->actor($role);
            $this->selectBranch($actor);
            $this->get(route('my-day'))->assertOk()->assertInertia(fn (Assert $page) => $page
                ->where('layout', 'default')->where('caNow', null)->where('leave', null));
        }
    }

    public function test_a_ticked_routine_item_carries_the_tick_time_in_the_branch_zone(): void
    {
        $ca = $this->actor('ca');
        $this->selectBranch($ca);
        $service = app(MyRoutineService::class);
        $service->add($ca, ['title' => 'Opening checks', 'lock_version' => $service->page($ca)['lockVersion'], 'idempotency_key' => (string) Str::uuid()]);
        $item = $service->page($ca)['items'][0];
        $this->assertNull($item['doneAt']);
        $service->tick($ca, $item['id'], true);
        $ticked = $service->page($ca)['items'][0];
        $this->assertTrue($ticked['done']);
        $this->assertMatchesRegularExpression('/^\d{2}:\d{2}$/', (string) $ticked['doneAt']);
    }

    public function test_each_part_is_null_for_someone_without_that_boards_permission(): void
    {
        $marketing = $this->actor('marketing');
        $this->selectBranch($marketing);
        $block = app(RoleHomeFrontDesk::class)->for($marketing);
        $this->assertNotNull($block);
        foreach (['waiting', 'withDoctor', 'inTreatment', 'dispensary', 'toPay', 'toTriage', 'qr', 'boardHref'] as $part) {
            $this->assertNull($block[$part], $part.' must be left out without its page permission');
        }
    }
}
