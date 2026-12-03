<?php

namespace Tests\Feature\Agents;

use App\Domain\Agents\Chat\ChatModel;
use App\Domain\Agents\Chat\ChatProviderFailed;
use App\Domain\Agents\Chat\Providers\ConfiguredChatModel;
use App\Domain\Agents\Chat\Providers\HttpChatModel;
use App\Domain\Agents\Chat\Providers\OllamaChatModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Iris's local model adapter (docs/agents/AI-CHATBOX-DESIGN.md section 0.2), with the HTTP client faked. No network. */
class IrisModelTest extends TestCase
{
    // A plain TestCase without this trait rebuilds the committed schema (the contention-test path), which collides with other
    // such classes in a parallel shard.
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ai_chat.provider' => 'ollama', 'ai_chat.endpoint' => 'http://100.64.0.5:11434/api/chat', 'ai_chat.model' => 'gpt-oss:20b']);
    }

    public function test_the_local_model_is_the_default_and_a_paid_provider_only_when_configured(): void
    {
        $this->assertInstanceOf(OllamaChatModel::class, app(ChatModel::class));
        config(['ai_chat.provider' => 'anthropic']);
        $this->assertInstanceOf(HttpChatModel::class, ConfiguredChatModel::make());
    }

    public function test_turns_and_tools_are_sent_in_the_local_format_and_a_tool_call_is_read_back(): void
    {
        Http::fake(['100.64.0.5:11434/*' => Http::response([
            'message' => ['role' => 'assistant', 'content' => '', 'thinking' => 'private', 'tool_calls' => [['function' => ['name' => 'sales_summary', 'arguments' => ['from' => '2026-02-01', 'to' => '2026-02-28']]]]],
            'prompt_eval_count' => 900, 'eval_count' => 40,
        ])]);

        $reply = (new OllamaChatModel)->complete('Rules', [
            ['role' => 'user', 'content' => 'Sales?'],
            ['role' => 'assistant', 'content' => [['type' => 'tool_use', 'id' => 't1', 'name' => 'queue_now', 'input' => (object) []]]],
            ['role' => 'user', 'content' => [['type' => 'tool_result', 'tool_use_id' => 't1', 'content' => '{"waiting":2}', 'is_error' => false]]],
        ], [['name' => 'sales_summary', 'description' => 'Sales', 'input_schema' => ['type' => 'object']]]);

        $this->assertSame([['id' => $reply->toolCalls[0]['id'], 'name' => 'sales_summary', 'input' => ['from' => '2026-02-01', 'to' => '2026-02-28']]], $reply->toolCalls);
        $this->assertSame([900, 40], [$reply->tokensIn, $reply->tokensOut]);
        $this->assertSame('', $reply->text);
        Http::assertSent(function (Request $request): bool {
            $body = $request->data();

            return $request->url() === 'http://100.64.0.5:11434/api/chat' && $body['model'] === 'gpt-oss:20b' && $body['stream'] === false
                && $body['messages'][0] === ['role' => 'system', 'content' => 'Rules']
                && $body['messages'][2]['tool_calls'][0]['function']['name'] === 'queue_now'
                && $body['messages'][3] === ['role' => 'tool', 'tool_name' => 'queue_now', 'content' => '{"waiting":2}']
                && $body['tools'][0]['function']['name'] === 'sales_summary' && $request->hasHeader('Authorization') === false;
        });
    }

    public function test_a_computer_that_is_off_is_reported_as_unreachable_and_a_slow_answer_is_not(): void
    {
        $errors = ['cURL error 7: Failed to connect to 100.64.0.5 port 11434', 'cURL error 28: Operation timed out after 45001 milliseconds with 0 bytes received'];
        Http::fake(function () use (&$errors): never {
            throw new ConnectionException((string) array_shift($errors));
        });
        try {
            (new OllamaChatModel)->complete('s', [], []);
            $this->fail('Expected a failure.');
        } catch (ChatProviderFailed $failure) {
            $this->assertTrue($failure->unreachable);
        }

        try {
            (new OllamaChatModel)->complete('s', [], []);
            $this->fail('Expected a failure.');
        } catch (ChatProviderFailed $failure) {
            $this->assertFalse($failure->unreachable);
        }
    }

    public function test_an_error_status_or_an_unreadable_body_fails_without_the_prompt(): void
    {
        Http::fake(['*' => Http::sequence()->push('nope', 500)->push(['unexpected' => true])]);
        foreach (['status 500', 'could not be read'] as $expected) {
            try {
                (new OllamaChatModel)->complete('secret rules', [['role' => 'user', 'content' => 'secret question']], []);
                $this->fail('Expected a failure.');
            } catch (ChatProviderFailed $failure) {
                $this->assertStringContainsString($expected, $failure->getMessage());
                $this->assertStringNotContainsString('secret', $failure->getMessage());
            }
        }
    }
}
