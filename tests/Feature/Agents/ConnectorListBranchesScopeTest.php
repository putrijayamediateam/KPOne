<?php

namespace Tests\Feature\Agents;

use App\Domain\Agents\AgentPermissions;
use App\Domain\Agents\Models\AiAgent;
use App\Domain\Agents\Models\AiAgentRun;
use App\Domain\Agents\Models\AiAgentTool;
use App\Domain\Agents\Services\AgentRunRecorder;
use App\Domain\Agents\Tools\AgentToolGateway;
use App\Domain\Agents\Tools\AgentToolRegistry;
use App\Domain\Agents\Tools\OwnBranchesTool;
use App\Domain\Organisation\Models\Branch;
use App\Models\User;
use Database\Seeders\KPOneAgentSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Visit\VisitTestCase;

/**
 * INS-BM-6 (follow-up to INS-BM-2): `connector.list_branches` takes no branch and lists only the requester's own
 * branches, so a branch-only person may call it with no branch, should a branch role ever be given the connector (today
 * only the Director has it; this test grants it to the Branch Manager for the test only). Every other branchless read
 * by a branch-only person stays refused.
 */
final class ConnectorListBranchesScopeTest extends VisitTestCase
{
    private AgentToolGateway $gateway;

    private AiAgent $agent;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(KPOneAgentSeeder::class);
        $this->gateway = app(AgentToolGateway::class);
        $this->agent = new AiAgent;
        $this->agent->forceFill(['organisation_id' => $this->organisation->id, 'code' => 'test_connector_reader', 'display_name' => 'Test', 'job_title' => 'Test reader (AI agent)', 'kind' => 'runtime'])->save();
        foreach (['connector.list_branches', 'insights.today'] as $code) {
            AiAgentTool::query()->create(['ai_agent_id' => $this->agent->id, 'tool_code' => $code]);
        }
        Role::findByName('branch_manager')->givePermissionTo(AgentPermissions::CONNECTOR_USE);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function agentRun(User $requester): AiAgentRun
    {
        return app(AgentRunRecorder::class)->start($this->agent, 'test_read', null, $requester, AgentPermissions::CONNECTOR_USE, organisationId: $this->organisation->id);
    }

    private function puchong(): Branch
    {
        return Branch::query()->where('organisation_id', $this->organisation->id)->where('code', 'PUCHONG')->firstOrFail();
    }

    public function test_only_list_branches_is_marked_as_an_own_branches_tool(): void
    {
        $marked = array_keys(array_filter(app(AgentToolRegistry::class)->all(), fn ($tool): bool => $tool instanceof OwnBranchesTool));
        $this->assertSame(['connector.list_branches'], $marked);
    }

    public function test_a_branch_only_person_lists_only_their_own_branches_with_no_branch(): void
    {
        $manager = $this->actor('branch_manager');
        $run = $this->agentRun($manager);

        $result = $this->gateway->call($run, 'connector.list_branches', $manager);
        $this->assertSame([$this->branch->code], array_column($result['branches'], 'code'));

        // Every other branchless read, and another branch, stay refused (INS-BM-2).
        foreach ([fn () => $this->gateway->call($run, 'insights.today', $manager), fn () => $this->gateway->call($run, 'connector.list_branches', $manager, $this->puchong())] as $case => $refused) {
            try {
                $refused();
                $this->fail("Must be refused: case {$case}.");
            } catch (AuthorizationException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_the_director_still_lists_their_branches(): void
    {
        $director = $this->actor('director');
        $result = $this->gateway->call($this->agentRun($director), 'connector.list_branches', $director);
        $this->assertContains($this->branch->code, array_column($result['branches'], 'code'));
    }
}
