<?php

namespace App\Http\Controllers;

use App\Domain\Organisation\Models\Branch;
use App\Domain\Organisation\Models\PublicCheckInLink;
use App\Domain\Organisation\Services\PublicCheckInLinkDirectory;
use App\Domain\Organisation\Services\PublicCheckInLinkService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class PublicCheckInLinkController extends Controller
{
    public function index(Request $request, PublicCheckInLinkDirectory $directory): Response
    {
        return Inertia::render('PublicCheckInLinks/Index', $directory->for($request->user()));
    }

    public function store(
        Request $request,
        PublicCheckInLinkService $service,
        PublicCheckInLinkDirectory $directory,
    ): JsonResponse {
        $validated = $request->validate([
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')->where('organisation_id', $request->user()->organisation_id)],
            'label' => ['required', 'string', 'max:120'],
        ]);
        $branch = Branch::query()->where('organisation_id', $request->user()->organisation_id)
            ->whereKey($validated['branch_id'])->firstOrFail();
        $issued = $service->issue($request->user(), $branch, $validated['label']);

        return response()->json(['issuedLink' => $directory->issued($issued['link'], $issued['rawToken'])], 201);
    }

    public function rotate(
        Request $request,
        string $publicCheckInLink,
        PublicCheckInLinkService $service,
        PublicCheckInLinkDirectory $directory,
    ): JsonResponse {
        $link = $this->scopedLink($request, $publicCheckInLink);
        $issued = $service->rotate($request->user(), $link);

        return response()->json(['issuedLink' => $directory->issued($issued['link'], $issued['rawToken'])]);
    }

    public function revoke(Request $request, string $publicCheckInLink, PublicCheckInLinkService $service): JsonResponse
    {
        $service->revoke($request->user(), $this->scopedLink($request, $publicCheckInLink));

        return response()->json(status: 204);
    }

    private function scopedLink(Request $request, string $publicId): PublicCheckInLink
    {
        return PublicCheckInLink::query()->where('organisation_id', $request->user()->organisation_id)
            ->where('public_id', $publicId)->with('branch')->firstOrFail();
    }
}
