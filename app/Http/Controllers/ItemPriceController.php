<?php

namespace App\Http\Controllers;

use App\Domain\Visit\Billing\Services\ItemPriceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/** Owner, 28 Dec 2026: the Edit prices pop-up on a medicine, a service or the consultation. */
class ItemPriceController extends Controller
{
    public function __invoke(Request $request, string $priced, ItemPriceService $prices): RedirectResponse
    {
        $data = $request->validate([
            'expected_branch_id' => ['required', 'integer', 'min:1'],
            'date' => ['required', 'date_format:Y-m-d'],
            'billable' => ['nullable', 'boolean'],
            'amounts' => ['present', 'array', 'max:200'],
            'amounts.*.key' => ['required', 'string', 'max:40', 'distinct'],
            'amounts.*.sen' => ['required', 'integer', 'min:0', 'max:999999999999'],
            'amounts.*.version' => ['required', 'integer', 'min:0'],
        ]);
        $page = str_starts_with($priced, 'medicine:') ? 'medicines.index' : 'clinical-services.index';
        $actor = $request->user();
        $amounts = array_values(array_map(fn (array $row): array => ['key' => (string) $row['key'], 'sen' => (int) $row['sen'], 'version' => (int) $row['version']], $data['amounts']));
        try {
            $prices->save($actor, $prices->find($actor, $priced), $amounts, $data['date'], $data['expected_branch_id'],
                isset($data['billable']) ? (bool) $data['billable'] : null);
        } catch (ValidationException $e) {
            throw $e->redirectTo(url()->previous(route($page)));
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Prices saved.')]);

        return redirect()->to(url()->previous(route($page)), 303);
    }
}
