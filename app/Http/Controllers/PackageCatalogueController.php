<?php

namespace App\Http\Controllers;

use App\Domain\Clinical\Packages\CataloguePackage;
use App\Domain\Clinical\Packages\PackageCatalogueService;
use App\Domain\Visit\Billing\Models\ChargeDefinition;
use App\Domain\Visit\Billing\Models\PriceBook;
use App\Domain\Visit\Billing\Services\PricePublicationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** PKG-1 (owner, 14 Dec 2026): the Catalogue's Package tab; the rules live in PackageCatalogueService. */
class PackageCatalogueController extends Controller
{
    public function index(Request $request, PackageCatalogueService $packages): Response
    {
        return Inertia::render('Catalogue/Packages', $packages->page($request->user()));
    }

    public function store(Request $request, PackageCatalogueService $packages): RedirectResponse
    {
        $package = $packages->save($request->user(), null, $request->all());

        Inertia::flash('toast', ['type' => 'success', 'message' => "Package {$package->code} saved."]);

        return to_route('catalogue-packages.index');
    }

    public function update(Request $request, CataloguePackage $package, PackageCatalogueService $packages): RedirectResponse
    {
        $packages->save($request->user(), $package, $request->all());

        Inertia::flash('toast', ['type' => 'success', 'message' => "Package {$package->code} saved."]);

        return to_route('catalogue-packages.index');
    }

    public function activate(Request $request, CataloguePackage $package, PackageCatalogueService $packages): RedirectResponse
    {
        $packages->setActive($request->user(), $package, true, $request->all());

        Inertia::flash('toast', ['type' => 'success', 'message' => "Package {$package->code} is active again."]);

        return to_route('catalogue-packages.index');
    }

    /** PKG-2: the package price is published through the one price publish step, with the package checks in it. */
    public function publishPrice(Request $request, CataloguePackage $package, PricePublicationService $prices): RedirectResponse
    {
        $data = $request->validate([
            'price_book_public_id' => ['required', 'uuid'],
            'amount_sen' => ['required', 'integer', 'min:0'],
            'expected_version' => ['required', 'integer', 'min:0'],
            'expected_branch_id' => ['required', 'integer', 'min:1'],
            'confirm_not_lower' => ['sometimes', 'boolean'],
        ]);
        $organisationId = $request->user()->organisation_id;
        abort_unless($package->organisation_id === $organisationId, 404);
        $charge = ChargeDefinition::query()->where('organisation_id', $organisationId)->where('catalogue_package_id', $package->id)->firstOrFail();
        $book = PriceBook::query()->where('organisation_id', $organisationId)->where('public_id', $data['price_book_public_id'])->firstOrFail();
        $prices->publish($request->user(), $book, $charge, $data['amount_sen'], $data['expected_version'], $data['expected_branch_id'], (bool) ($data['confirm_not_lower'] ?? false));

        Inertia::flash('toast', ['type' => 'success', 'message' => "Price published for {$package->code}."]);

        return to_route('catalogue-packages.index');
    }

    public function archive(Request $request, CataloguePackage $package, PackageCatalogueService $packages): RedirectResponse
    {
        $packages->setActive($request->user(), $package, false, $request->all());

        Inertia::flash('toast', ['type' => 'success', 'message' => "Package {$package->code} archived. Doctors are no longer shown it."]);

        return to_route('catalogue-packages.index');
    }
}
