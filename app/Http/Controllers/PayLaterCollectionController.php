<?php

namespace App\Http\Controllers;

use App\Domain\Clinical\Dispensary\Services\DispensaryDirectoryService;
use App\Domain\Visit\Billing\Services\BillingDirectoryService;
use App\Domain\Visit\Billing\Services\PayLaterCollectionService;
use App\Domain\Visit\Models\Visit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PayLaterCollectionController extends Controller
{
    public function index(Request $request, PayLaterCollectionService $collections): Response
    {
        $data = $request->validate(['page' => ['sometimes', 'integer', 'min:1', 'max:10000'], 'overdue' => ['sometimes', 'boolean'], 'which' => ['sometimes', 'string', 'in:all,review,past,soon,later']]);

        return Inertia::render('Billing/PayLaterCollections', [
            'collections' => $collections->page($request->user(), (int) ($data['page'] ?? 1), (bool) ($data['overdue'] ?? false), (string) ($data['which'] ?? 'all')),
        ]);
    }

    /**
     * Page 3 (owner, 24 Dec 2026): the Take payment pop-up shows the same patient panel and bill lines as the Billing
     * page's pay pop-up (same services, so the same masking and permissions), and after paying the new receipt.
     */
    public function take(Request $request, Visit $visit, BillingDirectoryService $billing, DispensaryDirectoryService $dispensary): JsonResponse
    {
        $detail = $billing->detail($request->user(), $visit);
        $invoice = $detail['invoice'] ?? null;
        $posted = array_filter((array) ($detail['payments'] ?? []), fn (array $p): bool => $p['status'] === 'posted');
        $receipt = $posted === [] ? null : end($posted);

        return response()->json([
            'facts' => $dispensary->billingFacts($request->user(), $visit),
            'lines' => $invoice['lines'] ?? [],
            'receipt' => $receipt === null ? null : [
                'number' => $receipt['number'], 'amountSen' => $receipt['amountSen'], 'method' => $receipt['method'], 'receivedAt' => $receipt['receivedAt'],
                'printUrl' => ($detail['can']['print'] ?? false) ? route('billing.receipt.issue', [$visit, $invoice['publicId'], $receipt['publicId']], false) : null,
            ],
        ]);
    }
}
