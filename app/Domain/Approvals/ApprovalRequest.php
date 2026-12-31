<?php

namespace App\Domain\Approvals;

use Carbon\CarbonImmutable;

/**
 * One request on the Approvals page. `approve` and `reject` say which existing route decides it, with what; `approve` may also be
 * a link when the decision needs the owning page (for example an audited look at a bank account number), and null when it cannot
 * be approved yet.
 *
 * @phpstan-type Field array{name: string, label: string, type: 'select'|'text'|'date'|'check', required: bool, options?: list<array{value: string, label: string}>, max?: int, only?: array{name: string, value: string}}
 * @phpstan-type Act array{word: string, href?: string, url?: string, method?: 'post'|'patch', body?: array<string, mixed>, key?: string|null, fields?: list<Field>}
 */
final readonly class ApprovalRequest
{
    /**
     * @param  list<array{0: string, 1: string, 2?: string}>  $facts  label, value and (for a file) its address
     * @param  array{label: string, href: string}|null  $page
     * @param  Act|null  $approve
     * @param  Act|null  $reject
     * @param  list<string>  $checks  what to look at before deciding
     */
    public function __construct(
        public string $id,
        public string $type,
        public string $area,
        public string $name,
        public string $detail,
        public ?string $branch,
        public CarbonImmutable $since,
        public string $hero,
        public array $facts,
        public ?array $page,
        public ?array $approve,
        public ?array $reject,
        public array $checks = [],
        public bool $quick = false,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(CarbonImmutable $now): array
    {
        return ['id' => $this->id, 'type' => $this->type, 'area' => $this->area, 'name' => $this->name, 'detail' => $this->detail, 'branch' => $this->branch,
            'waiting' => ucfirst(AgeWords::days($this->since, $now)), 'hero' => $this->hero, 'facts' => $this->facts, 'page' => $this->page,
            'approve' => $this->approve, 'reject' => $this->reject, 'checks' => $this->checks, 'quick' => $this->quick];
    }
}
