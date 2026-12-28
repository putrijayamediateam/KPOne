<?php

namespace App\Http\Controllers;

use App\Domain\Visit\Billing\Services\BillingSearchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BillingSearchController extends Controller
{
    public function __invoke(Request $request, BillingSearchService $search): JsonResponse
    {
        // At least 3 characters, or a claim number of any length.
        $input = $request->validate(['query' => ['required', 'string', 'max:100', 'regex:/^(\d+|.{3,})$/u']]);

        return response()->json($search->search($request->user(), trim($input['query'])));
    }
}
