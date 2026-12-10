<?php

namespace App\Http\Controllers;

use App\Domain\Agents\Chat\ChatRefused;
use App\Domain\Agents\Consultation\ConsultationHelper;
use App\Domain\Visit\Models\Visit;
use App\Http\Requests\AskIrisConsultationRequest;
use Illuminate\Http\JsonResponse;

class ConsultationIrisController extends Controller
{
    public function store(AskIrisConsultationRequest $request, Visit $visit, ConsultationHelper $helper): JsonResponse
    {
        $data = $request->validated();
        try {
            return response()->json(['data' => $helper->suggest($request->user(), $visit, $data, $data['note'], $data['key'])]);
        } catch (ChatRefused $refused) {
            return response()->json(['code' => $refused->reason, 'message' => $refused->getMessage()], $refused->status);
        }
    }
}
