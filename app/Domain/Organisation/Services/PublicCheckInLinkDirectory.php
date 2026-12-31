<?php

namespace App\Domain\Organisation\Services;

use App\Domain\Access\BranchAccessService;
use App\Domain\Organisation\Models\Branch;
use App\Domain\Organisation\Models\PublicCheckInLink;
use App\Models\User;

/** The check-in links a person manages; Registration settings and the Check-in QR links page show the same list. */
final class PublicCheckInLinkDirectory
{
    public function __construct(
        private readonly BranchAccessService $branchAccess,
        private readonly PublicCheckInLinkService $service,
        private readonly PublicCheckInQrCodeService $qr,
    ) {}

    /** @return array{links: mixed, branches: mixed} */
    public function for(User $user): array
    {
        $organisationId = $user->organisation_id;
        $canManageOrganisation = $user->can('public_checkin_links.manage.organisation');
        $branches = $canManageOrganisation
            ? Branch::query()->where('organisation_id', $organisationId)->where('is_active', true)->orderBy('name')->get()
            : $this->branchAccess->availableBranches($user)
                ->filter(fn (Branch $branch): bool => $branch->is_active
                    && $this->branchAccess->hasEffectiveAssignment($user, $branch))
                ->values();
        $branchIds = $branches->pluck('id');
        $links = PublicCheckInLink::query()
            ->where('organisation_id', $organisationId)
            ->whereIn('branch_id', $branchIds)
            ->with('branch:id,organisation_id,name,code,timezone,is_active')
            ->latest()->get()
            ->map(function (PublicCheckInLink $link) use ($user): array {
                $rawToken = $this->service->recover($user, $link);

                return [
                    'publicId' => $link->public_id,
                    'branch' => $link->branch->only(['code', 'name']),
                    'label' => $link->label,
                    'status' => ! $link->is_active ? 'revoked' : ($link->expires_at?->isFuture() ? 'active' : 'expired'),
                    'createdAt' => $link->created_at?->toIso8601String(),
                    'expiresAt' => $link->expires_at?->toIso8601String(),
                    'revokedAt' => $link->revoked_at?->toIso8601String(),
                    'activeQr' => $rawToken === null ? null : $this->issued($link, $rawToken),
                    'requiresRotation' => $link->is_active && $link->expires_at?->isFuture() && $rawToken === null,
                ];
            });

        return [
            'links' => $links,
            'branches' => $branches->map->only(['id', 'name'])->values(),
        ];
    }

    /** @return array{publicId: string, url: string, qrDataUri: string, expiresAt: string|null} */
    public function issued(PublicCheckInLink $link, #[\SensitiveParameter] string $rawToken): array
    {
        // URL fragments are handled only by the browser and are never part of an HTTP request target.
        $url = route('public-checkin.show').'#'.$rawToken;

        return [
            'publicId' => $link->public_id,
            'url' => $url,
            'qrDataUri' => 'data:image/svg+xml;base64,'.base64_encode($this->qr->svg($url)),
            'expiresAt' => $link->expires_at?->toIso8601String(),
        ];
    }
}
