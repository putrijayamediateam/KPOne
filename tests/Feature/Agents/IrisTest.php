<?php

namespace Tests\Feature\Agents;

use App\Domain\Agents\Chat\AiChatMessage;
use App\Domain\Agents\Chat\AiChatThread;
use App\Domain\Agents\Chat\ChatModel;
use App\Domain\Agents\Chat\ChatProviderFailed;
use App\Domain\Agents\Chat\ChatTools;
use App\Domain\Audit\Models\AuditLog;
use App\Domain\Organisation\Models\Branch;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Queue\QueueTestCase;
use Tests\Support\FakeChatModel;

/** Iris (docs/agents/AI-CHATBOX-DESIGN.md section 0): every staff member, answers within their own access, free SQL, history modes. */
class IrisTest extends QueueTestCase
{
    private FakeChatModel $model;

    protected function setUp(): void
    {
        parent::setUp();
        config(['agents.chat_enabled' => true]);
        $this->bindModel([]);
    }

    /** @param list<mixed> $script */
    private function bindModel(array $script): FakeChatModel
    {
        $this->model = new FakeChatModel($script);
        $this->app->instance(ChatModel::class, $this->model);

        return $this->model;
    }

    private function ask(User $user, string $text)
    {
        return $this->actingAs($user)->postJson('/agents/chat/messages', ['text' => $text]);
    }

    private function readerOnTestLogin(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Free SQL reads PostgreSQL only.');
        }
        config(['database.ai_read.connection' => config('database.default'), 'database.ai_read.allow_privileged_login' => true]);
    }

    public function test_a_ca_is_offered_only_the_questions_her_permissions_allow_and_never_free_sql(): void
    {
        $this->readerOnTestLogin();
        $ca = $this->actor('ca');
        $this->bindModel([FakeChatModel::text('There are 2 patients waiting.')]);

        $this->ask($ca, 'Berapa pesakit tengah tunggu?')->assertOk()->assertJsonPath('message.refused', false);

        // The CA's own Insights permission (own branch only, INS-BM-2) is offered; the system health and free SQL are not.
        $offered = array_column($this->model->calls[0]['tools'], 'name');
        $this->assertContains('queue_now', $offered);
        $this->assertNotContains('system_health', $offered);
        $this->assertNotContains(ChatTools::SQL, $offered);
        $this->assertStringContainsString('Not available to this person:', $this->model->calls[0]['system']);
        $this->assertStringContainsString('system health', $this->model->calls[0]['system']);
        $this->assertSame(AiChatThread::SURFACE_IRIS, AiChatThread::query()->sole()->surface);
    }

    public function test_a_question_outside_the_persons_access_is_answered_politely_and_recorded_as_refused(): void
    {
        $ca = $this->actor('ca');
        $this->bindModel([FakeChatModel::text("[NO_ACCESS] You don't have access to sales figures.")]);

        $this->ask($ca, 'Berapa sales hari ni?')->assertOk()
            ->assertJsonPath('message.refused', true)
            ->assertJsonPath('message.text', "You don't have access to sales figures.");

        $answer = AiChatMessage::query()->where('role', 'assistant')->sole();
        $this->assertTrue($answer->refused);
        $this->assertSame('refused_no_access', AuditLog::query()->where('event', 'ai_chat.message')->latest('id')->firstOrFail()->metadata['outcome']);
    }

    public function test_a_question_tool_the_person_may_not_use_is_refused_and_marked_with_its_topic(): void
    {
        $doctor = $this->actor('resident_doctor');
        $this->bindModel([FakeChatModel::tool('stock_alerts'), FakeChatModel::text('You do not have access to that.')]);

        $this->ask($doctor, 'Which medicines are low?')->assertOk()->assertJsonPath('message.refused', true)->assertJsonPath('message.figures', []);

        $result = json_decode($this->model->calls[1]['turns'][2]['content'][0]['content'], true);
        $this->assertStringContainsString('does not have access', $result['error']);
        $this->assertSame('stock alerts', AiChatMessage::query()->where('role', 'assistant')->sole()->refused_topic);
    }

    public function test_a_made_up_branch_code_is_corrected_not_counted_as_refused_and_bold_markers_are_removed(): void
    {
        $director = $this->actor('director');
        $this->bindModel([FakeChatModel::tool('queue_now', ['branch' => 'ALL']), FakeChatModel::text('There are **0** patients waiting.')]);

        $this->ask($director, 'Waiting now?')->assertOk()->assertJsonPath('message.refused', false)->assertJsonPath('message.text', 'There are 0 patients waiting.');

        $result = json_decode($this->model->calls[1]['turns'][2]['content'][0]['content'], true);
        $this->assertStringContainsString('Unknown branch code. Use one of: '.$this->branch->code, $result['error']);
        $branch = collect($this->model->calls[0]['tools'])->firstWhere('name', 'queue_now')['input_schema']['properties']['branch'];
        $this->assertSame([$this->branch->code], $branch['enum']);
    }

    public function test_free_sql_is_offered_to_the_director_and_finance_and_runs_read_only_with_figures(): void
    {
        $this->readerOnTestLogin();
        $finance = $this->actor('finance_officer');
        $this->consultationVisit($this->actor('ca'), $this->doctor());
        $this->bindModel([
            FakeChatModel::tool(ChatTools::SQL, ['sql' => "SELECT visit_type, count(*) AS visits FROM ai_read.visits WHERE visit_type = 'consultation' GROUP BY visit_type"]),
            FakeChatModel::text('There was 1 consultation visit.'),
        ]);

        $response = $this->ask($finance, 'How many consultation visits?')->assertOk();

        $tool = collect($this->model->calls[0]['tools'])->firstWhere('name', ChatTools::SQL);
        $this->assertNotNull($tool);
        $this->assertStringContainsString('ai_read.visits', $tool['description']);
        $this->assertStringContainsString('visits.coverage_type:', $tool['description']);
        $result = json_decode($this->model->calls[1]['turns'][2]['content'][0]['content'], true);
        $this->assertSame([['visit_type' => 'consultation', 'visits' => 1]], $result['rows']);
        $this->assertArrayNotHasKey('check', $result);
        $this->assertSame('consultation', $response->json('message.figures.0.group'));
        $this->assertSame('1', (string) $response->json('message.figures.0.text'));
        $this->assertGreaterThan(0, AuditLog::query()->where('event', 'ai_read.query_run')->count());
    }

    public function test_an_empty_sql_result_tells_the_model_to_check_its_filters_and_never_to_answer_zero(): void
    {
        $this->readerOnTestLogin();
        $director = $this->actor('director');
        $this->bindModel([
            FakeChatModel::tool(ChatTools::SQL, ['sql' => "SELECT sum(amount_sen) AS total_sen FROM ai_read.payments WHERE payment_method_name = 'CASH'"]),
            FakeChatModel::text('No data was found for that filter.'),
        ]);

        $this->ask($director, 'Cash received?')->assertOk()->assertJsonPath('message.figures', []);

        $result = json_decode($this->model->calls[1]['turns'][2]['content'][0]['content'], true);
        $this->assertStringContainsString('Never answer RM 0', $result['check']);
    }

    public function test_free_sql_is_refused_to_anyone_else_even_if_the_model_asks_for_it(): void
    {
        $this->readerOnTestLogin();
        $manager = $this->actor('branch_manager');
        $this->bindModel([FakeChatModel::tool(ChatTools::SQL, ['sql' => 'SELECT count(*) FROM ai_read.payments']), FakeChatModel::text('No access.')]);

        $this->ask($manager, 'All payments?')->assertOk()->assertJsonPath('message.refused', true);

        $this->assertNotContains(ChatTools::SQL, array_column($this->model->calls[0]['tools'], 'name'));
        $this->assertSame(0, AuditLog::query()->where('event', 'ai_read.query_run')->count());
    }

    public function test_when_the_models_computer_is_off_iris_says_it_is_not_available_and_saves_nothing(): void
    {
        $director = $this->actor('director');
        $this->bindModel([new ChatProviderFailed('The AI model is not reachable.', true)]);

        $this->ask($director, 'Hello')->assertStatus(503)->assertJsonPath('code', 'unavailable')
            ->assertJsonPath('message', 'Iris is not available right now. Nothing was changed.');

        $this->assertSame(0, AiChatMessage::query()->count());
        $this->assertSame('model_unreachable', AuditLog::query()->where('event', 'ai_chat.message')->latest('id')->firstOrFail()->metadata['reason']);
    }

    public function test_the_technical_admin_sees_who_and_when_but_never_the_text(): void
    {
        $ca = $this->actor('ca');
        $thread = $this->threadWith($ca, 'Gaji staf berapa?', "You don't have access.", refused: true);
        $admin = $this->actor('technical_admin');

        $this->actingAs($admin)->getJson('/agents/chat/others?refused=1')->assertOk()
            ->assertJsonPath('mode', 'metadata')->assertJsonPath('threads.0.id', $thread->id)->assertJsonPath('threads.0.refused', true);
        $opened = $this->actingAs($admin)->getJson('/agents/chat/others/'.$thread->id)->assertOk()
            ->assertJsonPath('metadataOnly', true)->assertJsonPath('thread.title', null)
            ->assertJsonPath('messages.0.text', null)->assertJsonPath('messages.1.text', null)->assertJsonPath('messages.1.refused', true);
        $this->assertStringNotContainsString('Gaji', (string) $opened->getContent());
        $this->assertSame('metadata', AuditLog::query()->where('event', 'ai_chat.history_opened')->sole()->metadata['mode']);
    }

    public function test_a_branch_manager_sees_full_text_only_for_staff_of_their_own_branches(): void
    {
        $manager = $this->actor('branch_manager');
        $here = $this->threadWith($this->actor('ca'), 'Here question', 'Here answer');
        $elsewhere = new Branch;
        $elsewhere->forceFill(['organisation_id' => $this->branch->organisation_id, 'timezone' => $this->branch->timezone, 'code' => 'ZZ9', 'name' => 'Elsewhere', 'is_active' => true])->save();
        $there = $this->threadWith($this->actor('ca', $elsewhere), 'There question', 'There answer');

        $list = $this->actingAs($manager)->getJson('/agents/chat/others')->assertOk()->assertJsonPath('mode', 'branch');
        $this->assertSame([$here->id], array_column($list->json('threads'), 'id'));
        $this->actingAs($manager)->getJson('/agents/chat/others/'.$here->id)->assertOk()->assertJsonPath('messages.0.text', 'Here question');
        $this->actingAs($manager)->getJson('/agents/chat/others/'.$there->id)->assertNotFound();
    }

    public function test_the_page_props_turn_iris_on_only_when_switched_on_and_the_person_may_ask(): void
    {
        $ca = $this->actor('ca');
        $this->actingAs($ca)->get('/my-day')->assertInertia(fn ($page) => $page->where('iris.enabled', true));
        config(['agents.chat_enabled' => false]);
        $this->actingAs($ca)->get('/my-day')->assertInertia(fn ($page) => $page->where('iris.enabled', false));
    }

    private function threadWith(User $owner, string $question, string $answer, bool $refused = false): AiChatThread
    {
        $thread = AiChatThread::query()->create(['organisation_id' => $owner->organisation_id, 'user_id' => $owner->id, 'surface' => AiChatThread::SURFACE_IRIS, 'title' => $question, 'is_archived' => false, 'created_at' => now(), 'last_used_at' => now()]);
        AiChatMessage::query()->create(['thread_id' => $thread->id, 'organisation_id' => $owner->organisation_id, 'user_id' => $owner->id, 'role' => 'user', 'body' => $question, 'created_at' => now()]);
        AiChatMessage::query()->create(['thread_id' => $thread->id, 'organisation_id' => $owner->organisation_id, 'user_id' => $owner->id, 'role' => 'assistant', 'body' => $answer, 'refused' => $refused, 'refused_topic' => $refused ? 'not available to this person' : null, 'created_at' => now()]);

        return $thread;
    }
}
