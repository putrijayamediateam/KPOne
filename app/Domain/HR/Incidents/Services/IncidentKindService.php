<?php

namespace App\Domain\HR\Incidents\Services;

use App\Domain\HR\Incidents\IncidentPermissions;
use App\Domain\HR\Records\Services\RecordSupport;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The kinds of incident staff may choose (owner, 31 Dec 2026): the five standard ones and those the Director or HR Manager
 * adds. A kind is added, then only switched on or off; it is never renamed or deleted, so old reports keep their kind.
 */
final class IncidentKindService
{
    /** Clinical review and "Send to the Director only" depend on these, so they are never switched off. */
    public const ALWAYS_ON = ['patient_care', 'staff_conduct'];

    /** Added kinds, switched-off ones included. */
    public const MAX_ADDED = 30;

    public function __construct(private RecordSupport $support) {}

    /** @return list<array{code:string, name:string, active:bool, standard:bool, alwaysOn:bool, lockVersion:int}> */
    public function all(int $organisationId): array
    {
        $rows = DB::table('hr_incident_kinds')->where('organisation_id', $organisationId)->orderBy('id')->get()->keyBy('code');
        $kinds = [];
        foreach ([...IncidentService::CATEGORIES, ...$rows->diffKeys(IncidentService::CATEGORIES)->pluck('name', 'code')->all()] as $code => $name) {
            $kinds[] = ['code' => (string) $code, 'name' => (string) $name, 'active' => (bool) ($rows->get($code)->is_active ?? true),
                'standard' => array_key_exists($code, IncidentService::CATEGORIES), 'alwaysOn' => in_array($code, self::ALWAYS_ON, true),
                'lockVersion' => (int) ($rows->get($code)->lock_version ?? 0)];
        }

        return $kinds;
    }

    /** @param array<string, mixed> $input name, idempotency_key */
    public function add(User $actor, array $input): void
    {
        $key = $this->support->key($input['idempotency_key'] ?? null);
        $name = is_string($input['name'] ?? null) ? trim(preg_replace('/\s+/u', ' ', $input['name']) ?? '') : '';
        if (mb_strlen($name) < 2 || mb_strlen($name) > 60 || preg_match('/[<>{}]/', $name) === 1) {
            throw ValidationException::withMessages(['name' => 'Enter the name in 2 to 60 characters, without < > { }.']);
        }
        DB::transaction(function () use ($actor, $key, $name): void {
            $actor = $this->support->lock($actor, IncidentPermissions::MANAGE);
            $hash = $this->support->hash([$actor->id, 'incident_kind', $name]);
            if ($this->support->replay($actor, $key, 'incident_kind', $hash) !== null) {
                return;
            }
            $this->oneAtATime($actor);
            $kinds = $this->all((int) $actor->organisation_id);
            foreach ($kinds as $kind) {
                if (mb_strtolower($kind['name']) === mb_strtolower($name)) {
                    throw ValidationException::withMessages(['name' => $kind['active'] ? 'This incident type is already in the list.' : 'This incident type is in the list but switched off. Switch it on instead.']);
                }
            }
            if (count(array_filter($kinds, fn (array $k): bool => ! $k['standard'])) >= self::MAX_ADDED) {
                throw ValidationException::withMessages(['name' => 'At most '.self::MAX_ADDED.' incident types can be added.']);
            }
            $code = 'kind_'.Str::lower(Str::random(10));
            DB::table('hr_incident_kinds')->insert(['organisation_id' => $actor->organisation_id, 'code' => $code, 'name' => $name, 'is_active' => true,
                'created_by_user_id' => $actor->id, 'lock_version' => 1, 'created_at' => now()->utc(), 'updated_at' => now()->utc()]);
            $this->support->remember($actor, $key, 'incident_kind', $hash, $code);
            $this->support->audit->record('hr.incidents.kind_added', null, ['code' => $code, 'name' => $name], $actor, null, $actor->organisation_id);
        }, 3);
    }

    /** @param array<string, mixed> $input active, expected_lock_version, idempotency_key */
    public function setActive(User $actor, string $code, array $input): void
    {
        $key = $this->support->key($input['idempotency_key'] ?? null);
        $active = filter_var($input['active'] ?? null, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE);
        if ($active === null) {
            throw ValidationException::withMessages(['incident' => 'Choose on or off.']);
        }
        if (in_array($code, self::ALWAYS_ON, true)) {
            throw ValidationException::withMessages(['incident' => 'This incident type always stays on.']);
        }
        DB::transaction(function () use ($actor, $code, $input, $key, $active): void {
            $actor = $this->support->lock($actor, IncidentPermissions::MANAGE);
            $hash = $this->support->hash([$actor->id, 'incident_kind_active', $code, $active]);
            if ($this->support->replay($actor, $key, 'incident_kind_active', $hash) !== null) {
                return;
            }
            $this->oneAtATime($actor);
            $kind = collect($this->all((int) $actor->organisation_id))->firstWhere('code', $code);
            abort_if($kind === null, 404);
            $this->support->assertLock((object) ['lock_version' => $kind['lockVersion']], $input);
            if ($kind['active'] === $active) {
                return;
            }
            $now = now()->utc();
            if ($kind['lockVersion'] === 0) { // a standard kind gets its row the first time it is switched off
                DB::table('hr_incident_kinds')->insert(['organisation_id' => $actor->organisation_id, 'code' => $code, 'name' => $kind['name'], 'is_active' => $active,
                    'created_by_user_id' => $actor->id, 'lock_version' => 1, 'created_at' => $now, 'updated_at' => $now]);
            } else {
                DB::table('hr_incident_kinds')->where('organisation_id', $actor->organisation_id)->where('code', $code)
                    ->update(['is_active' => $active, 'lock_version' => $kind['lockVersion'] + 1, 'updated_at' => $now]);
            }
            $this->support->remember($actor, $key, 'incident_kind_active', $hash, $code);
            $this->support->audit->record($active ? 'hr.incidents.kind_switched_on' : 'hr.incidents.kind_switched_off', null, ['code' => $code], $actor, null, $actor->organisation_id);
        }, 3);
    }

    /** One change at a time per organisation keeps names unique and the first switch-off single. */
    private function oneAtATime(User $actor): void
    {
        DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ['hr_incident_kinds:'.$actor->organisation_id]);
    }
}
