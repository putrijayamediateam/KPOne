<?php

namespace App\Http\Controllers;

use App\Domain\Organisation\Models\Branch;
use App\Domain\Organisation\Services\BranchDirectory;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class BranchController extends Controller
{
    public function index(Request $request, BranchDirectory $directory): Response
    {
        return Inertia::render('Branches/Index', [...$directory->for($request->user()), 'selectedBranchId' => null]);
    }

    public function show(Request $request, Branch $branch, BranchDirectory $directory): Response
    {
        $this->authorize('view', $branch);

        return Inertia::render('Branches/Index', [...$directory->for($request->user()), 'selectedBranchId' => $branch->id]);
    }
}
