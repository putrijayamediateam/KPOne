<?php

namespace App\Http\Controllers;

use App\Domain\Visit\Billing\Models\CoverageAllocation;
use App\Domain\Visit\Billing\Models\PanelClaim;
use App\Domain\Visit\Billing\Models\PanelClaimDocument;
use App\Domain\Visit\Billing\Services\PanelClaimAutoCreator;
use App\Domain\Visit\Billing\Services\PanelClaimDirectoryService;
use App\Domain\Visit\Billing\Services\PanelClaimFollowUpService;
use App\Domain\Visit\Billing\Services\PanelClaimPackIssueService;
use App\Domain\Visit\Billing\Services\PanelClaimPackService;
use App\Domain\Visit\Billing\Services\PanelClaimService;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PanelClaimsController extends Controller
{
    public function index(Request $request, PanelClaimDirectoryService $directory): Response
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);
        $data = $request->validate(self::listRules());

        return Inertia::render('PanelClaims/Index', [
            'work' => $directory->search($actor, (int) ($data['allocations_page'] ?? 1), (int) ($data['claims_page'] ?? 1), $data),
        ]);
    }

    /** @return array<string, list<string>> */
    private static function listRules(): array
    {
        return [
            'allocations_page' => ['sometimes', 'integer', 'min:1', 'max:10000'],
            'claims_page' => ['sometimes', 'integer', 'min:1', 'max:10000'],
            'tab' => ['sometimes', 'string', 'in:all,todo,waiting,to_be_paid,done,invoices,pending,overdue,submitted,approved,rejected,received'],
            'range' => ['sometimes', 'string', 'in:all,yesterday,last_7_days,last_30_days,last_90_days,this_week,this_month,this_year,last_week,last_month,custom'],
            'from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'panel' => ['sometimes', 'nullable', 'string', 'max:200'],
            'claim_no' => ['sometimes', 'nullable', 'regex:/^\d{1,12}$/'],
            'amount_min' => ['sometimes', 'nullable', 'regex:/^\d{1,9}(\.\d{1,2})?$/'],
            'amount_max' => ['sometimes', 'nullable', 'regex:/^\d{1,9}(\.\d{1,2})?$/'],
            'diagnosis' => ['sometimes', 'nullable', 'string', 'max:100'],
            'treatment' => ['sometimes', 'nullable', 'string', 'max:100'],
            'invoice_no' => ['sometimes', 'nullable', 'string', 'max:30'],
            'name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'q' => ['sometimes', 'nullable', 'string', 'max:100'],
            'selected' => ['sometimes', 'nullable', 'uuid'],
            'doctor' => ['sometimes', 'nullable', 'string', 'max:100'],
            'visit_type' => ['sometimes', 'nullable', 'in:consultation,otc'],
            'visit_from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'visit_to' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:visit_from'],
            'due_from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'due_to' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:due_from'],
        ];
    }

    /** PNL-4: open claims with no new action for longer than their Panel's follow-up days. */
    public function followUp(Request $request, PanelClaimFollowUpService $followUp): Response
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        return Inertia::render('PanelClaims/FollowUp', $followUp->page(
            $actor,
            $request->only(['panel']),
            max(1, min(10000, (int) $request->query('page', 1))),
        ));
    }

    public function create(Request $request, CoverageAllocation $allocation, PanelClaimDirectoryService $directory): Response|RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);
        $details = $directory->createDetails($actor, $allocation);
        if ($details['existingClaimUrl'] !== null) {
            return redirect()->to($details['existingClaimUrl']);
        }

        return Inertia::render('PanelClaims/Create', $details);
    }

    public function store(Request $request, CoverageAllocation $allocation, PanelClaimService $claims): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);
        try {
            $claim = $claims->create($actor, $allocation, $request->all());
        } catch (ValidationException $e) {
            throw $e->redirectTo(route('panel-claims.create', $allocation));
        }
        // Only the first successful creation request uploads. Replays return the same claim untouched.
        if ($claim->wasRecentlyCreated) {
            try {
                foreach ($request->file('photos', []) as $file) {
                    $claims->addDocument($actor, $claim, [
                        'expected_branch_id' => $claim->branch_id,
                        'lock_version' => $claim->refresh()->lock_version,
                    ], $file);
                }
            } catch (\Throwable $e) {
                return to_route('panel-claims.show', $claim)->withErrors([
                    'file' => 'The claim was created, but a photo could not be uploaded. Please add any missing photos in Documents below.',
                ]);
            }
        }

        return to_route('panel-claims.show', $claim);
    }

    /** PNL-2: create Submitted claims for several approved invoices of one Panel in one action. */
    public function bulkStore(Request $request, PanelClaimService $claims): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);
        // A refused batch returns to the same list view: every valid list filter and the page are kept.
        $filters = Validator::make($request->only(array_keys(self::listRules())), self::listRules())->valid();
        $back = route('panel-claims.index', array_filter($filters, static fn ($value): bool => $value !== null && $value !== ''));
        try {
            $created = $claims->bulkCreate($actor, $request->only(['expected_branch_id', 'submitted_date', 'remarks', 'claims']));
        } catch (ValidationException $e) {
            throw $e->redirectTo($back);
        }
        $count = count($created);
        $new = count(array_filter($created, static fn (PanelClaim $claim): bool => $claim->wasRecentlyCreated));
        $message = $count === 1 ? '1 claim created as Submitted.' : $count.' claims created as Submitted.';
        if ($new !== $count) {
            $message = $count === 1 ? 'This claim was already created as Submitted.' : $count.' claims are Submitted; '.($count - $new).' had already been created.';
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('panel-claims.index', ['tab' => 'submitted']);
    }

    /** PNL-28a: create Prepared claims for the oldest approved Panel shares that have no claim yet. */
    public function autoCreate(Request $request, PanelClaimAutoCreator $creator): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);
        $data = Validator::make($request->only(['expected_branch_id']), ['expected_branch_id' => ['required', 'integer', 'min:1']])->validate();
        try {
            $result = $creator->createWaiting($actor, (int) $data['expected_branch_id']);
        } catch (ValidationException $e) {
            throw $e->redirectTo(route('panel-claims.index', ['tab' => 'pending']));
        }
        Inertia::flash('autoClaimResult', $result);

        return to_route('panel-claims.index', ['tab' => 'pending']);
    }

    public function prepare(Request $request, CoverageAllocation $allocation, PanelClaimService $claims): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);
        $claim = $claims->prepare($actor, $allocation, $request->all());

        return to_route('panel-claims.show', $claim);
    }

    /** PNL-8: a printable pack of one claim or up to 50 claims of one Panel. */
    public function pack(Request $request, PanelClaimPackService $packs): Response
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);
        $from = $request->query('from');
        $from = is_string($from) && Str::isUuid($from) ? strtolower($from) : null;
        $back = $from !== null ? route('panel-claims.show', ['claim' => $from]) : route('panel-claims.index');
        try {
            $pack = $packs->pack($actor, ['claims' => $request->query('claims'), 'version' => $request->query('version')]);
        } catch (ValidationException $e) {
            // A GET has no form to return to: go back to the page the pack was asked from, never "previous".
            throw $e->redirectTo($back);
        }

        return Inertia::render('PanelClaims/Pack', $pack + [
            'backUrl' => $back,
            'backLabel' => $from !== null ? 'Back to claim' : 'Back to Panel Claims',
        ]);
    }

    public function packLogo(Request $request, string $asset, PanelClaimPackService $packs): BinaryFileResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);
        $image = $packs->logo($actor, $asset);
        abort_unless(Storage::disk('local')->exists($image['path']), 404);

        return response()->file(Storage::disk('local')->path($image['path']), ['Content-Type' => $image['mime'],
            'Content-Disposition' => 'inline; filename="clinic-logo.'.($image['mime'] === 'image/png' ? 'png' : 'jpg').'"',
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function show(Request $request, PanelClaim $claim, PanelClaimDirectoryService $directory, PanelClaimPackIssueService $issued): Response
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        // PNL-25: the frozen packs that include this claim (null for someone without the claims permission here).
        // Billing and Panel rebuild page 7 (owner, 24 Dec 2026): the claim opens as a pop-up over the Claims list (deferred).
        return Inertia::render('PanelClaims/Show', $directory->show($actor, $claim) + [
            'issuedPacks' => $issued->forClaim($actor, $claim),
            'list' => Inertia::defer(fn () => ['work' => $directory->search($actor, 1, 1)]),
        ]);
    }

    public function adjustAmount(Request $request, PanelClaim $claim, PanelClaimService $claims): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);
        $claim = $claims->adjustAmount($actor, $claim, $request->all());

        return to_route('panel-claims.show', $claim);
    }

    public function submit(Request $request, PanelClaim $claim, PanelClaimService $claims): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);
        $claim = $claims->submit($actor, $claim, $request->all());

        return to_route('panel-claims.show', $claim);
    }

    public function query(Request $request, PanelClaim $claim, PanelClaimService $claims): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);
        $claim = $claims->recordQuery($actor, $claim, $request->all());

        return to_route('panel-claims.show', $claim);
    }

    public function decision(Request $request, PanelClaim $claim, PanelClaimService $claims): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);
        $claim = $claims->recordDecision($actor, $claim, $request->all());

        return to_route('panel-claims.show', $claim);
    }

    public function payment(Request $request, PanelClaim $claim, PanelClaimService $claims): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);
        $claims->recordPayment($actor, $claim, $request->all());

        return to_route('panel-claims.show', $claim);
    }

    public function note(Request $request, PanelClaim $claim, PanelClaimService $claims): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);
        $claims->addNote($actor, $claim, $request->all());

        return to_route('panel-claims.show', $claim);
    }

    public function remarks(Request $request, PanelClaim $claim, PanelClaimService $claims): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);
        $claims->updateRemarks($actor, $claim, $request->all());

        return to_route('panel-claims.show', $claim);
    }

    public function storeDocument(Request $request, PanelClaim $claim, PanelClaimService $claims): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);
        $file = $request->file('file');
        abort_unless($file instanceof UploadedFile, 422);
        $claims->addDocument($actor, $claim, $request->all(), $file);

        return to_route('panel-claims.show', $claim);
    }

    public function document(Request $request, PanelClaim $claim, PanelClaimDocument $document, PanelClaimDirectoryService $directory): StreamedResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);
        $directory->assertVisible($actor, $claim);
        abort_unless($document->panel_claim_id === $claim->id && $document->organisation_id === $claim->organisation_id, 404);
        $disk = Storage::disk(PanelClaimService::DOCUMENT_DISK);
        abort_unless($disk->exists($document->storage_path), 404);

        return $disk->response($document->storage_path, null, [
            'Content-Type' => $document->mime_type,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'inline',
        ]);
    }
}
