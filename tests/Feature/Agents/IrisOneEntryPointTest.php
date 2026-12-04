<?php

namespace Tests\Feature\Agents;

use App\Domain\Access\ClinicManagementNavigation;
use App\Domain\Agents\Chat\ChatTools;
use App\Domain\Agents\Chat\SpaceExamples;
use App\Domain\Agents\Connector\ConnectorTools;
use App\Domain\DepartmentSpace\DepartmentSpaceNavigation;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Visit\VisitTestCase;

/** CHAT-IRIS-2 (docs/agents/CHAT-IRIS-2-BRIEF.md): Iris is the one place to ask. Ask KPJaya and the Space quick questions are gone. */
class IrisOneEntryPointTest extends VisitTestCase
{
    public function test_the_ask_kpjaya_page_and_the_space_ask_endpoint_are_gone(): void
    {
        $this->assertFalse(Route::has('agents.assistant'));
        $this->assertFalse(Route::has('spaces.ask'));

        $director = $this->actor('director');
        $this->selectBranch($director);
        $this->get('/agents/assistant')->assertNotFound();
        $this->get('/agents/assistant?question=clinic.patients_seen')->assertNotFound();

        $supervisor = $this->actor('ca_supervisor');
        $this->selectBranch($supervisor);
        foreach (['pharmacy' => 'pharmacy.longest_waiting', 'front_desk' => 'front_desk.waited_over_30', 'stock' => 'stock.held_batches'] as $space => $question) {
            $this->postJson("/spaces/{$space}/ask", ['question' => $question])->assertNotFound();
        }
    }

    public function test_no_clinic_management_row_is_named_ask_kpjaya_for_any_role(): void
    {
        foreach (['director', 'administrator', 'technical_admin', 'finance_officer', 'ca_supervisor', 'branch_manager'] as $role) {
            $actor = $this->actor($role);
            $this->selectBranch($actor);
            $titles = collect(app(ClinicManagementNavigation::class)->groups($actor))->flatMap(fn (array $group): array => array_column((array) $group['links'], 'title'))->all();
            $this->assertNotContains('Ask KPJaya', $titles, $role);
        }
    }

    public function test_a_space_offers_no_iris_examples_while_iris_is_off(): void
    {
        config(['agents.chat_enabled' => false]);
        $this->selectBranch($this->actor('ca_supervisor'));

        $this->get('/spaces/pharmacy')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('irisExamples', [])
            ->where('iris.enabled', false)
            ->missing('questions'));
    }

    public function test_with_iris_on_a_space_offers_at_most_three_examples_each_backed_by_a_question_the_person_may_ask(): void
    {
        config(['agents.chat_enabled' => true]);
        $supervisor = $this->actor('ca_supervisor');
        $this->selectBranch($supervisor);
        $askable = app(ChatTools::class)->askable($supervisor);

        foreach (['pharmacy', 'front_desk', 'stock'] as $space) {
            $expected = [];
            foreach (SpaceExamples::EXAMPLES[$space] as [$tool, $text]) {
                if (in_array($tool, $askable, true)) {
                    $expected[] = $text;
                }
            }
            $expected = array_slice($expected, 0, SpaceExamples::MAX);
            $this->assertNotSame([], $expected, $space);
            $this->get("/spaces/{$space}")->assertOk()->assertInertia(fn (Assert $p) => $p
                ->where('iris.enabled', true)
                ->where('irisExamples', $expected));
        }

        $this->get('/spaces/pharmacy')->assertInertia(fn (Assert $p) => $p
            ->where('irisExamples.0', 'Which medicines are low, expiring soon or expired?'));
    }

    public function test_an_example_whose_iris_question_the_person_may_not_ask_is_left_out(): void
    {
        config(['agents.chat_enabled' => true]);
        $doctor = $this->actor('resident_doctor');
        $this->selectBranch($doctor);
        $this->assertFalse($doctor->can('inventory.view.branch'));

        $examples = app(SpaceExamples::class)->for($doctor, 'pharmacy');
        $this->assertNotContains('Which medicines are low, expiring soon or expired?', $examples);
        $this->assertNotContains('stock_alerts', app(ChatTools::class)->askable($doctor));
    }

    public function test_the_hr_management_and_me_spaces_show_no_examples_and_every_example_names_a_real_iris_question(): void
    {
        config(['agents.chat_enabled' => true]);
        $director = $this->actor('director');
        $this->selectBranch($director);
        foreach (['hr', 'management', 'me'] as $space) {
            $this->assertSame([], app(SpaceExamples::class)->for($director, $space), $space);
        }

        $names = array_map(fn (string $class): string => app($class)->name(), ConnectorTools::queries());
        foreach (SpaceExamples::EXAMPLES as $space => $examples) {
            $this->assertArrayHasKey($space, DepartmentSpaceNavigation::SPACES);
            $this->assertLessThanOrEqual(SpaceExamples::MAX, count($examples), $space);
            foreach ($examples as [$tool]) {
                $this->assertContains($tool, $names, $space);
            }
        }
    }
}
