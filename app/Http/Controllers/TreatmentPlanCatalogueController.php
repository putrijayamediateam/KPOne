<?php

namespace App\Http\Controllers;

use App\Domain\Clinical\Services\DoctorPhraseService;
use App\Domain\Clinical\Services\PrescribingPhraseSettingsService;
use App\Domain\Clinical\Services\TreatmentPlanDirectoryService;
use App\Domain\Visit\Models\Visit;
use App\Http\Requests\CheckPanelMedicinesRequest;
use App\Http\Requests\SearchTreatmentCatalogueRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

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

    /** SUG-3: keeps what the doctor typed in "Others" and answers with the list as it is now. */
    public function rememberPhrases(Request $request, Visit $visit, DoctorPhraseService $service, TreatmentPlanDirectoryService $directory): JsonResponse
    {
        $data = $request->validate(['expected_branch_id' => ['required', 'integer'],
            'phrases' => ['required', 'array', 'list', 'max:5'], 'phrases.*.kind' => ['required', 'string', Rule::in(DoctorPhraseService::KINDS)],
            'phrases.*.text' => ['required', 'string', 'max:'.PrescribingPhraseSettingsService::MAX, 'not_regex:/[\p{C}]/u']]);
        $service->remember($request->user(), $visit, $data);

        return response()->json(['data' => $directory->phrases($request->user(), $visit, $data)]);
    }

    public function archivePhrase(Request $request, Visit $visit, int $phrase, DoctorPhraseService $service, TreatmentPlanDirectoryService $directory): JsonResponse
    {
        $data = $request->validate(['expected_branch_id' => ['required', 'integer']]);
        $service->archive($request->user(), $visit, $phrase, $data);

        return response()->json(['data' => $directory->phrases($request->user(), $visit, $data)]);
    }

    public function services(SearchTreatmentCatalogueRequest $request, Visit $visit, TreatmentPlanDirectoryService $directory): JsonResponse
    {
        return response()->json(['data' => $directory->searchServices($request->user(), $visit, $request->validated())]);
    }
}
