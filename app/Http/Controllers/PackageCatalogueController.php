<?php

namespace App\Http\Controllers;

use App\Domain\Clinical\Packages\CataloguePackage;
use App\Domain\Clinical\Packages\PackageCatalogueService;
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

    public function archive(Request $request, CataloguePackage $package, PackageCatalogueService $packages): RedirectResponse
    {
        $packages->setActive($request->user(), $package, false, $request->all());

        Inertia::flash('toast', ['type' => 'success', 'message' => "Package {$package->code} archived. Doctors are no longer shown it."]);

        return to_route('catalogue-packages.index');
    }
}
