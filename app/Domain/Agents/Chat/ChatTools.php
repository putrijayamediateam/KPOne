<?php

namespace App\Domain\Agents\Chat;

use App\Domain\Access\BranchAccessService;
use App\Domain\Agents\AgentPermissions;
use App\Domain\Agents\AskKpone\AiReadQueryRunner;
use App\Domain\Agents\AskKpone\ReadQueryRefused;
use App\Domain\Agents\Connector\ConnectorQuery;
use App\Domain\Agents\Connector\ConnectorRefused;
use App\Domain\Agents\Connector\ConnectorToolRunner;
use App\Domain\Agents\Connector\ConnectorTools;
use App\Domain\Agents\Tools\AgentToolRegistry;
use App\Domain\Organisation\Models\Branch;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use RuntimeException;
use Throwable;

/**
 * Iris's tools (docs/agents/AI-CHATBOX-DESIGN.md section 0.4).
 *
 * - The connector's fixed read-only questions, run through the same ConnectorToolRunner as the Iris agent, so every read gets the
 *   agent allowlist, the asker's own permission and branch checks, validation, the personal-data guard and an audit row. A question
 *   is offered to the model only when the asker holds every permission its data sources need.
 * - `query_database`, free read-only SQL over the masked ai_read views through AiReadQueryRunner, only for holders of
 *   ai_chat.sql.organisation (Director and Finance Officer) and only when the kpone_ai_reader login is configured. The model is
 *   given the allowed values of the short code columns, and an empty result comes back with an instruction to check its filters.
 *
 * Nothing here writes clinic data.
 */
final class ChatTools
{
    public const LIST_BRANCHES = 'list_branches';

    public const SQL = 'query_database';

    /** Short code columns whose allowed values the model is given, so it never filters on a value that does not exist. */
    private const CODE_COLUMNS = [
        'visits' => ['visit_type', 'status', 'coverage_type', 'priority'],
        'invoices' => ['status'],
        'payments' => ['payment_method_code', 'status'],
        'panel_claims' => ['status'],
        'panel_responsibilities' => ['status'],
        'panels' => ['panel_type'],
        'dispensary_cases' => ['case_type', 'status'],
        'dispensary_items' => ['status', 'source'],
        'queue_entries' => ['queue_kind', 'status'],
        'stock_movements' => ['movement_type', 'cost_source'],
        'inventory_stock' => ['location_type'],
        'invoice_lines' => ['line_type'],
    ];

    /** Values the database itself allows (its check constraints), listed even before any row uses them. */
    private const KNOWN_VALUES = [
        'visits.visit_type' => ['consultation', 'otc'],
        'visits.status' => ['cancelled', 'completed', 'registered'],
        'visits.coverage_type' => ['panel', 'self_pay'],
        'visits.priority' => ['normal', 'urgent'],
        'invoices.status' => ['draft', 'finalized', 'voided'],
        'payments.status' => ['posted', 'reversed'],
        'panel_claims.status' => ['paid', 'partially_paid', 'prepared', 'queried', 'submitted'],
        'dispensary_cases.case_type' => ['consultation', 'otc'],
        'dispensary_cases.status' => ['awaiting_doctor_check', 'completed', 'dispensing', 'pending', 'returned_to_doctor'],
        'dispensary_items.source' => ['ca', 'doctor'],
        'queue_entries.queue_kind' => ['consultation', 'otc'],
        'queue_entries.status' => ['removed', 'serving', 'waiting'],
        'stock_movements.cost_source' => ['actual', 'estimate'],
    ];

    private const SQL_RULES = <<<'TXT'
Run ONE read-only PostgreSQL SELECT (or WITH) over the masked ai_read views below, for questions the other tools cannot answer. Rules:
- Use only the views and columns listed; write them as ai_read.<view>. No semicolon. Never invent a column or a value.
- Amounts ending in _sen are in sen (100 sen = RM 1). For ringgit return ROUND(x / 100.0, 2).
- Timestamp columns hold UTC. The clinic day is Malaysia time: (column AT TIME ZONE 'UTC' AT TIME ZONE 'Asia/Kuala_Lumpur')::date. Columns of type date are already clinic days.
- Sales are the total_sen of invoices with status 'finalized', counted on the clinic day of finalized_at. A Panel visit has visits.coverage_type 'panel'; self-pay is 'self_pay'. Money received counts only payments with status 'posted'. Cancelled visits are not visits unless asked.
- Filter only on the allowed values listed under "Allowed values". Names, identity numbers, phone numbers, addresses and pay are not in these views: say so instead of querying.
TXT;

    public function __construct(
        private ConnectorToolRunner $runner,
        private AgentToolRegistry $registry,
        private AiReadQueryRunner $reader,
    ) {}

    /** @return list<array{name: string, description: string, input_schema: array<string, mixed>}> */
    public function definitions(User $user): array
    {
        $tools = [[
            'name' => self::LIST_BRANCHES,
            'description' => 'The branch codes and names the person may ask about.',
            'input_schema' => ['type' => 'object', 'properties' => (object) []],
        ]];
        $codes = $this->branchCodes($user);
        foreach ($this->allowedQueries($user) as $query) {
            $properties = [];
            if (! $query->organisationWide()) {
                $properties['branch'] = ['type' => 'string', 'description' => 'One branch code ('.implode(', ', $codes).'). Leave out for every branch the person works at.'];
                if ($codes !== []) {
                    $properties['branch']['enum'] = $codes;
                }
            }
            foreach (array_keys($query->rules()) as $field) {
                $properties[$field] = ['type' => 'string', 'description' => 'A date as YYYY-MM-DD in the branch time zone.'];
            }
            $tools[] = [
                'name' => $query->name(),
                'description' => mb_substr($query->definitions(), 0, 600),
                'input_schema' => ['type' => 'object', 'properties' => $properties === [] ? (object) [] : $properties],
            ];
        }
        $sql = $this->sqlDescription($user);
        if ($sql !== null) {
            $tools[] = [
                'name' => self::SQL,
                'description' => $sql,
                'input_schema' => ['type' => 'object', 'properties' => ['sql' => ['type' => 'string', 'description' => 'One SELECT or WITH statement over the ai_read views.']], 'required' => ['sql']],
            ];
        }

        return $tools;
    }

    /** @return list<string> the names of the fixed questions this person may ask (free SQL not included) */
    public function askable(User $user): array
    {
        return array_keys($this->allowedQueries($user));
    }

    /** @return list<string> plain names of the fixed questions this person may not ask, so the model can say so honestly */
    public function unavailableTopics(User $user): array
    {
        $allowed = array_keys($this->allowedQueries($user));
        $topics = [];
        foreach ($this->queries() as $name => $query) {
            if (! in_array($name, $allowed, true)) {
                $topics[] = str_replace('_', ' ', $name);
            }
        }

        return $topics;
    }

    /**
     * Runs one tool the model asked for. A refusal is returned as a plain error for the model to relay; nothing is thrown. `refused`
     * is true when the person lacks access (a question not offered to them, or a read refused for permission or branch).
     *
     * @param  array<string, mixed>  $input
     * @return array{result: array<string, mixed>|null, error: string|null, refused: bool, figures: list<array<string, mixed>>|null}
     */
    public function execute(User $user, string $name, array $input): array
    {
        if ($name === self::SQL) {
            return $this->sql($user, $input);
        }
        $runner = $this->runner->asAgent(fn (int $organisation) => ChatAgent::ensure($organisation), AgentPermissions::CHAT_USE_OWN, 'ai_chat.tool_called', 'ai-chat-tools-day:', 'Iris');
        try {
            if ($name === self::LIST_BRANCHES) {
                return ['result' => $runner->run($user, 'connector.list_branches'), 'error' => null, 'refused' => false, 'figures' => null];
            }
            $query = $this->queries()[$name] ?? null;
            if (! $query) {
                return ['result' => null, 'error' => 'That question is not available.', 'refused' => false, 'figures' => null];
            }
            if (! isset($this->allowedQueries($user)[$name])) {
                return ['result' => null, 'error' => 'The person does not have access to this information.', 'refused' => true, 'figures' => null];
            }
            // A made-up branch code is the model's mistake, not a refusal: say which codes exist so it can try again.
            if (isset($input['branch']) && is_string($input['branch']) && ! in_array($input['branch'], $this->branchCodes($user), true)) {
                $known = Branch::query()->where('organisation_id', $user->organisation_id)->where('code', $input['branch'])->exists();
                if (! $known) {
                    return ['result' => null, 'error' => 'Unknown branch code. Use one of: '.implode(', ', $this->branchCodes($user)).', or leave the branch out for every branch.', 'refused' => false, 'figures' => null];
                }
            }

            return ['result' => $this->withBranchNames($user, $runner->runQuery($user, $query, $input)), 'error' => null, 'refused' => false, 'figures' => null];
        } catch (ConnectorRefused $refused) {
            return ['result' => null, 'error' => $refused->getMessage(), 'refused' => in_array($refused->reason, ['not_allowed', 'branch_not_allowed'], true), 'figures' => null];
        }
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{result: array<string, mixed>|null, error: string|null, refused: bool, figures: list<array<string, mixed>>|null}
     */
    private function sql(User $user, array $input): array
    {
        if (! $user->can(AgentPermissions::CHAT_SQL)) {
            return ['result' => null, 'error' => 'The person does not have access to free database questions.', 'refused' => true, 'figures' => null];
        }
        $sql = is_string($input['sql'] ?? null) ? trim($input['sql']) : '';
        if ($sql === '' || mb_strlen($sql) > 4000) {
            return ['result' => null, 'error' => 'Send one SELECT statement of up to 4000 characters.', 'refused' => false, 'figures' => null];
        }
        try {
            $found = $this->reader->run(rtrim($sql, "; \n\t"));
        } catch (ReadQueryRefused $refused) {
            return ['result' => null, 'error' => 'The query was refused: '.$refused->getMessage(), 'refused' => false, 'figures' => null];
        } catch (RuntimeException $failure) {
            return ['result' => null, 'error' => mb_substr($failure->getMessage(), 0, 300), 'refused' => false, 'figures' => null];
        }
        $limit = (int) config('ai_chat.sql_rows_to_model', 50);
        $rows = $found['rows'];
        $empty = $rows === [] || (count($rows) === 1 && array_filter($rows[0], fn (mixed $value): bool => $value !== null) === []);
        $result = [
            'asOf' => now()->toIso8601ZuluString(),
            'columns' => $found['columns'],
            'rows' => array_slice($rows, 0, $limit),
            'rowCount' => count($rows),
            'truncated' => $found['truncated'] || count($rows) > $limit,
        ];
        if ($empty) {
            $result['check'] = 'No rows, or only an empty total. Before answering, check every filter value against the allowed values in the tool description. If one was wrong, correct the query and run it once more. If they were right, say that no data was found and name the filters you used. Never answer RM 0 from an empty result.';
        }

        return ['result' => $result, 'error' => null, 'refused' => false, 'figures' => $empty ? [] : ChatFigures::fromQuery(self::SQL, $found['columns'], array_slice($rows, 0, 12), $result['asOf'])];
    }

    private function sqlDescription(User $user): ?string
    {
        if (! $user->can(AgentPermissions::CHAT_SQL)) {
            return null;
        }
        try {
            $text = Cache::remember('ai-chat-sql-description', 600, function (): string {
                $lines = [self::SQL_RULES, '', 'Views (column type -- note):'];
                foreach ($this->reader->schema() as $view) {
                    $columns = array_map(fn (array $column): string => $column['name'].' '.$column['type'].($column['description'] ? ' -- '.$column['description'] : ''), $view['columns']);
                    $lines[] = 'ai_read.'.$view['view'].($view['description'] ? ' ('.$view['description'].')' : '').': '.implode('; ', $columns);
                }
                $lines[] = '';
                $lines[] = 'Allowed values:';
                foreach ($this->codeValues() as $column => $values) {
                    $lines[] = $column.': '.($values === [] ? '(no rows yet)' : implode(', ', $values));
                }

                return implode("\n", $lines);
            });
        } catch (RuntimeException) {
            // The kpone_ai_reader login is not configured on this server: free SQL is simply not offered.
            return null;
        } catch (Throwable $failure) {
            report($failure);

            return null;
        }

        return $text;
    }

    /** @return array<string, list<string>> */
    private function codeValues(): array
    {
        $parts = [];
        foreach (self::CODE_COLUMNS as $view => $columns) {
            foreach ($columns as $column) {
                $parts[] = "SELECT '{$view}.{$column}' AS code_column, {$column}::text AS code_value FROM (SELECT DISTINCT {$column} FROM ai_read.{$view} WHERE {$column} IS NOT NULL LIMIT 30) AS d";
            }
        }
        $values = [];
        foreach (self::CODE_COLUMNS as $view => $columns) {
            foreach ($columns as $column) {
                $values[$view.'.'.$column] = [];
            }
        }
        foreach ($this->reader->run(implode(' UNION ALL ', $parts))['rows'] as $row) {
            $values[(string) $row['code_column']][] = (string) $row['code_value'];
        }
        foreach ($values as $key => $list) {
            $list = array_values(array_unique([...$list, ...(self::KNOWN_VALUES[$key] ?? [])]));
            sort($list);
            $values[$key] = $list;
        }

        return $values;
    }

    /** @return list<string> the codes of the active branches where this person works today (the runner's own rule) */
    private function branchCodes(User $user): array
    {
        $branches = app(BranchAccessService::class);

        return array_values($branches->availableBranches($user)
            ->filter(fn (Branch $branch): bool => $branch->is_active && $branches->hasEffectiveAssignment($user, $branch))
            ->sortBy('code')->pluck('code')->map(fn (mixed $code): string => (string) $code)->all());
    }

    /** @return array<string, ConnectorQuery> */
    private function queries(): array
    {
        $queries = [];
        foreach (ConnectorTools::queries() as $class) {
            $query = app($class);
            $queries[$query->name()] = $query;
        }

        return $queries;
    }

    /** @return array<string, ConnectorQuery> the questions whose every data source this person may read */
    private function allowedQueries(User $user): array
    {
        return array_filter($this->queries(), function (ConnectorQuery $query) use ($user): bool {
            foreach ($query->sources() as $code) {
                if (! $user->can($this->registry->get($code)->requiredPermission())) {
                    return false;
                }
            }

            return true;
        });
    }

    /**
     * Adds each branch's display name next to its code, so the model's sentence and the Figures block use the same names the screens use.
     *
     * @param  array<string, mixed>  $result
     * @return array<string, mixed>
     */
    private function withBranchNames(User $user, array $result): array
    {
        if (! is_array($result['branches'] ?? null)) {
            return $result;
        }
        $codes = [];
        foreach ($result['branches'] as $entry) {
            if (is_array($entry) && is_string($entry['branch'] ?? null)) {
                $codes[] = $entry['branch'];
            }
        }
        $names = Branch::query()->where('organisation_id', $user->organisation_id)->whereIn('code', array_unique($codes))->pluck('name', 'code');
        $result['branches'] = array_map(function (mixed $entry) use ($names): mixed {
            if (is_array($entry) && is_string($entry['branch'] ?? null) && isset($names[$entry['branch']])) {
                $entry['branchName'] = (string) $names[$entry['branch']];
            }

            return $entry;
        }, $result['branches']);

        return $result;
    }
}
