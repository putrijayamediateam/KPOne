<?php

namespace App\Http\Controllers;

use App\Domain\Clinical\Services\TreatmentPlanDirectoryService;
use App\Domain\Visit\Models\Visit;
use App\Http\Requests\CheckPanelMedicinesRequest;
use App\Http\Requests\SearchTreatmentCatalogueRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TreatmentPlanCatalogueController extends Controller
{
    public function medicines(SearchTreatmentCatalogueRequest $request, Visit $visit, TreatmentPlanDirectoryService $directory): JsonResponse
    {
        return response()->json(['data' => $directory->searchMedicines($request->user(), $visit, $request->validated())]);
    }

    public function panelMedicineWarnings(CheckPanelMedicinesRequest $request, Visit $visit, TreatmentPlanDirectoryService $directory): JsonResponse
    {
        return response()->json(['data' => $directory->panelMedicineWarnings($request->user(), $visit, $request->validated())]);
    }

    public function phrases(Request $request, Visit $visit, TreatmentPlanDirectoryService $directory): JsonResponse
    {
        $data = $request->validate(['expected_branch_id' => ['required', 'integer']]);

        return response()->json(['data' => $directory->phrases($request->user(), $visit, $data)]);
    }

    public function services(SearchTreatmentCatalogueRequest $request, Visit $visit, TreatmentPlanDirectoryService $directory): JsonResponse
    {
        return response()->json(['data' => $directory->searchServices($request->user(), $visit, $request->validated())]);
    }
}
