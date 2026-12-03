<?php

namespace App\Domain\Agents\Connector;

use App\Domain\Access\BranchAccessService;
use App\Domain\Agents\AgentPermissions;
use App\Domain\Agents\Models\AiAgent;
use App\Domain\Agents\Models\AiAgentRun;
use App\Domain\Agents\Services\AgentRunRecorder;
use App\Domain\Agents\Tools\AgentToolGateway;
use App\Domain\Agents\Tools\AggregatePayloadGuard;
use App\Domain\Audit\AuditRecorder;
use App\Domain\Organisation\Models\Branch;
use App\Models\User;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Runs one connector tool call (docs/agents/MCP-CONNECTOR-DESIGN.md sections 2, 6 and 7): one short run of the
 * registered "Claude connector" agent, so AgentToolGateway does the permission, branch, input and personal-data checks
 * and the run and step log shows the call. Adds what the connector needs on top: the daily limit, a 10-second statement
 * timeout, the 64 KB result cap and one audit row per call. The audit row holds the tool, branch codes, the outcome and
 * a row count, never the returned figures. Nothing here writes clinic data.
 */
final class ConnectorToolRunner
{
    public const DAILY_LIMIT = 500;

    public const MAX_BYTES = 65536;

    public const STATEMENT_TIMEOUT_MS = 10000;

    /** @var (Closure(int): AiAgent)|null the agent each call runs as; null means the Claude connector */
    private ?Closure $agent = null;

    private string $permission = AgentPermissions::CONNECTOR_USE;

    private string $auditEvent = 'ai_connector.tool_called';

    private string $limitKey = 'connector-day:';

    private string $refusedNoun = 'connector';

    public function __construct(
        private AgentRunRecorder $recorder,
        private AgentToolGateway $gateway,
        private AuditRecorder $audit,
        private BranchAccessService $branches,
        private AggregatePayloadGuard $guard,
    ) {}

    /**
     * The same checks for another registered agent (Iris, docs/agents/AI-CHATBOX-DESIGN.md section 0.4): its own run, permission,
     * audit event and daily-limit counter, and its own allowlist on the agent row.
     *
     * @param  Closure(int): AiAgent  $agent
     */
    public function asAgent(Closure $agent, string $permission, string $auditEvent, string $limitKey, string $noun): self
    {
        $copy = clone $this;
        $copy->agent = $agent;
        $copy->permission = $permission;
        $copy->auditEvent = $auditEvent;
        $copy->limitKey = $limitKey;
        $copy->refusedNoun = $noun;

        return $copy;
    }

    /**
     * One data source with no branch of its own (`list_branches`).
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     *
     * @throws ConnectorRefused
     */
    public function run(User $user, string $toolCode, array $input = [], ?string $branchCode = null): array
    {
        return $this->execute($user, $toolCode, $branchCode, [], fn (AiAgentRun $run, ?Branch $branch): array => $this->gateway->call($run, $toolCode, $user, $branch, $input));
    }

    /**
     * A connector question (CN-2): validate the input, then run the query once for each branch the person works at (or the
     * one asked for), or once with no branch for an organisation-wide query. Every read still goes through the gateway.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     *
     * @throws ConnectorRefused
     */
    public function runQuery(User $user, ConnectorQuery $query, array $input = []): array
    {
        $tool = 'connector.'.$query->name();
        $params = $this->dateParams($input);

        // Validate before anything is counted or recorded: a bad request neither uses the daily limit nor creates a run.
        try {
            $valid = Validator::make($input, ['branch' => ['sometimes', 'nullable', 'string', 'max:30'], ...$query->rules()])->validate();
            $query->check($valid);
        } catch (ValidationException $invalid) {
            $this->audit($user, $tool, null, 'refused', 'invalid_input', 0, $params);
            throw new ConnectorRefused('invalid_input', 'The request was not valid: '.mb_substr((string) $invalid->validator->errors()->first(), 0, 200));
        }

        return $this->execute($user, $tool, isset($valid['branch']) ? (string) $valid['branch'] : null, $params, function (AiAgentRun $run, ?Branch $branch) use ($user, $query, $valid): array {
            $reads = new ConnectorReads($this->gateway, $run, $user);
            $result = ['asOf' => now()->toIso8601ZuluString(), 'definitions' => $query->definitions()];
            if ($query->organisationWide()) {
                return [...$result, ...$query->run($reads, null, $valid)];
            }
            $branches = $branch ? collect([$branch]) : $this->branches->availableBranches($user)->filter(fn (Branch $each): bool => $each->is_active && $this->branches->hasEffectiveAssignment($user, $each))->sortBy('code')->values();
            $entries = [];
            foreach ($branches as $each) {
                $entries[] = $query->run($reads, $each, $valid);
            }

            return [...$result, 'branches' => $entries];
        });
    }

    /**
     * @param  array<string, mixed>  $params  date parameters only, for the audit row
     * @param  Closure(AiAgentRun, ?Branch): array<string, mixed>  $work
     * @return array<string, mixed>
     *
     * @throws ConnectorRefused
     */
    private function execute(User $user, string $toolCode, ?string $branchCode, array $params, Closure $work): array
    {
        $branch = null;
        if ($branchCode !== null) {
            $branch = Branch::query()->where('organisation_id', $user->organisation_id)->where('code', $branchCode)->first();
            if (! $branch || ! $branch->is_active || ! $this->branches->hasEffectiveAssignment($user, $branch)) {
                $this->audit($user, $toolCode, null, 'refused', 'branch_not_allowed', 0, $params);
                throw new ConnectorRefused('branch_not_allowed', 'That branch is not available to you.');
            }
        }
        // Only a request that is valid and allowed uses the daily limit.
        if (RateLimiter::hit($this->limitKey.$user->id, 86400) > self::DAILY_LIMIT) {
            $this->audit($user, $toolCode, null, 'refused', 'rate_limited_day', 0, $params);
            throw new ConnectorRefused('rate_limited_day', 'The daily limit of '.$this->refusedNoun.' calls was reached. Try again tomorrow.');
        }

        try {
            $agent = $this->agent ? ($this->agent)($user->organisation_id) : ConnectorAgent::ensure($user->organisation_id);
            $run = $this->recorder->start($agent, $this->agent ? 'tool_call' : 'connector_call', null, $user, $this->permission);
        } catch (AuthorizationException|ValidationException) {
            $this->audit($user, $toolCode, $branch, 'refused', 'agent_unavailable', 0, $params);
            throw new ConnectorRefused('agent_unavailable', 'The '.$this->refusedNoun.' is not available right now.');
        }

        try {
            $result = DB::transaction(function () use ($run, $branch, $work): array {
                if (DB::getDriverName() === 'pgsql') {
                    DB::statement('SET LOCAL statement_timeout = '.self::STATEMENT_TIMEOUT_MS);
                }

                return $work($run, $branch);
            });
            $this->guard->assertAggregate($result);
            if (strlen((string) json_encode($result)) > self::MAX_BYTES) {
                throw new ConnectorRefused('result_too_large', 'The answer was too large to send.');
            }
        } catch (ConnectorRefused $refused) {
            $this->finish($run, $user, $toolCode, $branch, 'refused', $refused->reason, $params);
            throw $refused;
        } catch (AuthorizationException) {
            $this->finish($run, $user, $toolCode, $branch, 'refused', 'not_allowed', $params);
            throw new ConnectorRefused('not_allowed', 'You are not allowed to see this.');
        } catch (ValidationException $invalid) {
            $this->finish($run, $user, $toolCode, $branch, 'refused', 'invalid_input', $params);
            throw new ConnectorRefused('invalid_input', 'The request was not valid: '.mb_substr((string) $invalid->validator->errors()->first(), 0, 200));
        } catch (Throwable $exception) {
            report($exception);
            $this->finish($run, $user, $toolCode, $branch, 'error', 'data_source_failed', $params);
            throw new ConnectorRefused('data_source_failed', 'The figures could not be read right now.');
        }

        $this->recorder->complete($run);
        // The audit row comes first: if it cannot be written, nothing is returned.
        abort_if($this->audit($user, $toolCode, $branch, 'ok', null, $this->rows($result), $params) === null, 503, 'Unable to record this call. Try again later.');

        return $result;
    }

    /**
     * Only well-formed dates reach the audit row; anything else the caller sent is dropped.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, string>
     */
    private function dateParams(array $input): array
    {
        $params = [];
        foreach (['date', 'from', 'to'] as $key) {
            if (isset($input[$key]) && is_string($input[$key]) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $input[$key])) {
                $params[$key] = $input[$key];
            }
        }

        return $params;
    }

    /** @param array<string, mixed> $params */
    private function finish(AiAgentRun $run, User $user, string $toolCode, ?Branch $branch, string $outcome, string $reason, array $params): void
    {
        $this->recorder->fail($run, ($this->agent ? 'tool.' : 'connector.').$reason);
        $this->audit($user, $toolCode, $branch, $outcome, $reason, 0, $params);
    }

    /** @param array<string, mixed> $result */
    private function rows(array $result): int
    {
        $rows = 0;
        foreach ($result as $value) {
            if (is_array($value) && array_is_list($value)) {
                $rows += count($value);
            }
        }

        return $rows;
    }

    /** The OAuth app whose token made this call (not a secret); null when there is none. */
    private function clientId(User $user): ?string
    {
        $client = data_get($user->token(), 'oauth_client_id');

        return is_string($client) && $client !== '' ? mb_substr($client, 0, 100) : null;
    }

    /** @param array<string, mixed> $params */
    private function audit(User $user, string $toolCode, ?Branch $branch, string $outcome, ?string $reason, int $rows = 0, array $params = []): mixed
    {
        return $this->audit->record($this->auditEvent, null, array_filter([
            'tool' => $toolCode,
            'client_id' => $this->clientId($user),
            'branch_code' => $branch?->code,
            'dates' => $params === [] ? null : array_map(fn (mixed $value): string => mb_substr((string) $value, 0, 10), $params),
            'outcome' => $outcome,
            'reason' => $reason,
            'rows' => $rows,
        ], fn (mixed $value): bool => $value !== null), $user, $branch, $user->organisation_id);
    }
}
