<?php

namespace App\Domain\Organisation\Services;

use App\Domain\Access\BranchAccessService;
use App\Domain\Access\PermissionCatalogue;
use App\Domain\Organisation\BusinessDetails\BranchBusinessProfile;
use App\Domain\Organisation\BusinessDetails\BranchDocumentFooter;
use App\Domain\Organisation\BusinessDetails\BusinessDetailAsset;
use App\Domain\Organisation\BusinessDetails\BusinessDetailsAccess;
use App\Domain\Organisation\BusinessDetails\DocumentReadinessService;
use App\Domain\Organisation\BusinessDetails\OrganisationBusinessProfile;
use App\Domain\Organisation\Models\Branch;
use App\Domain\Organisation\Models\Organisation;
use App\Domain\Queue\Models\BranchRoom;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** The branch cards of Settings > Business and branches: read only, for the branches this person may already see. */
final class BranchDirectory
{
    public function __construct(private readonly BranchAccessService $access, private readonly DocumentReadinessService $readiness) {}

    /**
     * @param  array<int, array<string, mixed>>|null  $readiness  the readiness rows, when the caller already read them
     * @return array<string, mixed>
     */
    public function for(User $user, ?array $readiness = null): array
    {
        $listed = $this->access->availableBranches($user);

        return [
            'branches' => $listed->map(fn (Branch $branch): array => [
                'id' => $branch->id,
                'code' => $branch->code,
                'name' => $branch->name,
                'timezone' => $branch->timezone,
                'isActive' => $branch->is_active,
            ]),
            // Stage 3: read-only detail for the branches this person may already see. Each block is null when they
            // lack the permission that already guards the same data elsewhere; the page then hides that block.
            'details' => $this->details($user, $listed, $readiness),
            'company' => $user->can(BusinessDetailsAccess::VIEW) ? $this->company($user) : null,
            'links' => [
                'businessDetails' => $user->can(BusinessDetailsAccess::VIEW),
                'report' => $user->can('insights.view.organisation'),
            ],
        ];
    }

    /** @return array{name: string, registration: string|null, logoUrl: string|null} */
    private function company(User $user): array
    {
        $profile = OrganisationBusinessProfile::query()->where('organisation_id', $user->organisation_id)->first();
        $logo = $profile?->logo_asset_id === null ? null
            : BusinessDetailAsset::query()->where('organisation_id', $user->organisation_id)->whereKey($profile->logo_asset_id)->whereNull('retired_at')->value('public_id');
        // The logo address answers only for the branch in use.
        $active = $this->access->activeBranch($user);

        return [
            'name' => (string) ($profile->legal_name ?? Organisation::query()->whereKey($user->organisation_id)->value('name')),
            'registration' => $profile?->registration_number ? trim($profile->registration_type.' '.$profile->registration_number) : null,
            'logoUrl' => $logo === null || $active === null ? null : route('business-details.logo', ['branch' => $active->id, 'asset' => $logo], absolute: false),
        ];
    }

    /**
     * @param  Collection<int, Branch>  $listed
     * @param  array<int, array<string, mixed>>|null  $readiness
     * @return array<int, array<string, mixed>>
     */
    private function details(User $user, Collection $listed, ?array $readiness): array
    {
        $ids = $listed->pluck('id')->map(fn ($id): int => (int) $id)->all();
        if ($ids === []) {
            return [];
        }

        $canRooms = $user->can('queue.view.branch') || $user->can('queue_display.manage.organisation') || $user->can('queue_display.manage.branch');
        $rooms = $canRooms
            ? BranchRoom::query()->where('organisation_id', $user->organisation_id)->whereIn('branch_id', $ids)->where('is_active', true)
                ->orderBy('sort_order')->orderBy('name')->get(['id', 'branch_id', 'kind', 'name'])->groupBy('branch_id')
            : null;

        $canStaff = $user->can('staff.view.branch') || $user->can('staff.view.organisation');
        $counts = $canStaff ? $this->staffCounts($user, $listed) : null;

        $canBusiness = $user->can(BusinessDetailsAccess::VIEW);
        $profiles = $canBusiness
            ? BranchBusinessProfile::query()->where('organisation_id', $user->organisation_id)->whereIn('branch_id', $ids)->get()->keyBy('branch_id')
            : null;
        $footers = $canBusiness
            ? BranchDocumentFooter::query()->where('organisation_id', $user->organisation_id)->whereIn('branch_id', $ids)->pluck('text', 'branch_id')
            : null;
        $ready = $canBusiness ? collect($readiness ?? $this->readiness->branches($user))->keyBy('branchId') : null;

        $out = [];
        foreach ($ids as $id) {
            $profile = $profiles?->get($id);
            $row = $ready?->get($id);
            $out[$id] = [
                'rooms' => $rooms === null ? null : $rooms->get($id, collect())->map(fn (BranchRoom $room): array => [
                    'id' => $room->id,
                    'name' => $room->name,
                    'kind' => $room->kind,
                ])->values()->all(),
                'staffCounts' => $counts === null ? null : ($counts[$id] ?? []),
                'contact' => $profiles === null ? null : [
                    'address' => $profile === null ? null : collect([$profile->address_line_1, $profile->address_line_2, trim($profile->postcode.' '.$profile->city), $profile->state])
                        ->filter(fn ($part) => trim((string) $part) !== '')->implode(', '),
                    'phone' => $profile?->phone,
                    'email' => $profile?->email,
                    'clinicName' => $profile?->clinic_name,
                    'phoneSecondary' => $profile?->phone_secondary,
                    'footer' => $footers?->get($id),
                ],
                'readiness' => $row === null ? null : [
                    'status' => $row['status'],
                    'missing' => $row['missing'],
                    'blockedLetters' => $row['blockedLetters'],
                    'hasFooter' => $row['hasFooter'],
                ],
            ];
        }

        return $out;
    }

    /**
     * Counts of active staff by role with an effective assignment today at each branch. Counts only, no names.
     *
     * @param  Collection<int, Branch>  $listed
     * @return array<int, list<array{role: string, count: int}>>
     */
    private function staffCounts(User $user, Collection $listed): array
    {
        $query = DB::table('staff_branch_assignments as a')
            ->join('staff_profiles as p', 'p.id', '=', 'a.staff_profile_id')
            ->join('users as u', 'u.id', '=', 'p.user_id')
            ->join('model_has_roles as mr', fn ($join) => $join->on('mr.model_id', '=', 'u.id')->where('mr.model_type', '=', User::class))
            ->join('roles as r', 'r.id', '=', 'mr.role_id')
            ->where('u.organisation_id', $user->organisation_id)
            ->where('u.is_active', true)
            ->where('r.name', '!=', PermissionCatalogue::QUEUE_DISPLAY_ROLE)
            ->where(function ($outer) use ($listed): void {
                foreach ($listed as $branch) {
                    $today = now()->setTimezone($branch->timezone)->toDateString();
                    $outer->orWhere(fn ($each) => $each->where('a.branch_id', $branch->id)
                        ->whereDate('a.valid_from', '<=', $today)
                        ->where(fn ($until) => $until->whereNull('a.valid_until')->orWhereDate('a.valid_until', '>=', $today)));
                }
            })
            ->groupBy('a.branch_id', 'r.name')
            ->orderBy('r.name')
            ->get(['a.branch_id', 'r.name', DB::raw('count(distinct u.id) as total')]);

        $byBranch = [];
        foreach ($query as $row) {
            $byBranch[(int) $row->branch_id][] = ['role' => (string) $row->name, 'count' => (int) $row->total];
        }

        return $byBranch;
    }
}
