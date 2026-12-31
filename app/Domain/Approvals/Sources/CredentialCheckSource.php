<?php

namespace App\Domain\Approvals\Sources;

use App\Domain\Approvals\ApprovalRequest;
use App\Domain\HR\Credentials\CredentialPermissions;
use App\Domain\HR\Credentials\Services\CredentialService;
use App\Domain\HR\Credentials\Services\CredentialsPageService;
use App\Domain\HR\Records\Services\RecordSupport;
use App\Domain\Organisation\Models\Branch;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** A credential entered for a member of staff waits to be checked by someone who may manage their file. */
final class CredentialCheckSource extends DecidableRowsSource
{
    public function key(): string
    {
        return 'hr_credential';
    }

    public function label(): string
    {
        return 'Credentials to check';
    }

    public function area(): string
    {
        return 'HR';
    }

    public function permissions(): array
    {
        return [CredentialPermissions::MANAGE];
    }

    public function branchScoped(): bool
    {
        return false;
    }

    public function route(): string
    {
        return 'hr.credentials.index';
    }

    public function __construct(private RecordSupport $records) {}

    public function routeParameters(): array
    {
        return ['tab' => 'register', 'status' => 'waiting'];
    }

    protected function since(): string
    {
        return 'r.created_at';
    }

    protected function waiting(User $actor, ?Branch $branch): Builder
    {
        return DB::table('hr_credential_records as r')->join('hr_workers as w', 'w.id', '=', 'r.worker_id')->join('hr_credential_types as t', 't.id', '=', 'r.type_id')
            ->where('r.organisation_id', $actor->organisation_id)->where('r.status', 'waiting')->where('t.is_active', true)
            ->unless($actor->hasRole('hr_manager'), fn (Builder $q) => $q->where('r.entered_by_user_id', '<>', $actor->id))
            ->select(['r.public_id', 'r.created_at', 'w.user_id']);
    }

    protected function mayDecide(User $actor, \stdClass $row): bool
    {
        return $this->records->refusal($actor, $row->user_id === null ? null : (int) $row->user_id) === null;
    }

    public function requests(User $actor, ?Branch $branch): array
    {
        if ($this->decidable($actor, $branch)->isEmpty()) {
            return [];
        }
        $register = app(CredentialsPageService::class)->page($actor, ['tab' => 'register'])['register'] ?? [];
        $branches = collect($register['rows'] ?? [])->pluck('branch', 'id');

        return array_values(array_map(function (array $r) use ($branches): ApprovalRequest {
            // A health item is named only on its own page.
            $document = $r['healthItem'] ? 'Health record' : (string) $r['name'];
            $expires = $r['new']['expiresOn'] === null ? null : self::day($r['new']['expiresOn']);
            $before = $r['recorded']['expiresOn'] ?? null;
            $body = ['expected_lock_version' => $r['new']['lockVersion']];

            return new ApprovalRequest('credential-'.$r['new']['id'], 'Credential', 'HR', (string) $r['person'], $document, $branches[$r['workerId']] ?? null, self::at($r['enteredAt']),
                $expires === null ? $document : 'Expires '.$expires,
                array_values(array_filter([['Document', $document], $expires === null ? null : ['Expiry date', $expires], $before === null ? null : ['Expiry date now', self::day($before)],
                    ['File', $r['new']['documentId'] === null ? 'None' : 'Attached'], ['Entered by', (string) $r['enteredBy']]])),
                ['label' => 'Credentials', 'href' => $this->href()],
                self::send('Accept', route('hr.credentials.decide', [$r['new']['id'], 'accept'], false), $body),
                self::send('Reject', route('hr.credentials.decide', [$r['new']['id'], 'reject'], false), $body, [self::choice(CredentialService::REJECT_REASONS)]));
        }, array_filter($register['waiting'] ?? [], fn (array $r): bool => $r['decideRefusal'] === null)));
    }
}
