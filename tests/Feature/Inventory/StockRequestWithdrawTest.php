<?php

namespace Tests\Feature\Inventory;

use App\Domain\Access\BranchAccessService;
use App\Domain\Organisation\Inventory\Models\InventoryLocation;
use App\Domain\Organisation\Inventory\Models\StockRequest;
use App\Domain\Organisation\Inventory\Services\InventoryOperationsDirectoryService;
use App\Domain\Organisation\Inventory\Services\StockRequestService as Service;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Visit\VisitTestCase;
use Tests\Support\GovernedStockFixture;
use Tests\Support\TransferShortageFixture;

/** Inventory page 15 (owner, 24 Dec 2026): the person who asked withdraws their own store request while it still waits. */
class StockRequestWithdrawTest extends VisitTestCase
{
    /** @return array{0: StockRequest, 1: User, 2: User} */
    private function waiting(): array
    {
        $fixture = new GovernedStockFixture($this->branch);
        $a = $fixture->build('20.000');
        $destination = new InventoryLocation;
        $destination->forceFill(['public_id' => (string) Str::uuid(), 'organisation_id' => $this->branch->organisation_id, 'branch_id' => $this->branch->id, 'code' => 'DEST-'.Str::upper(Str::random(8)), 'name' => 'Synthetic receiving dispensary', 'type' => 'dispensary', 'is_active' => true])->save();
        $requester = (new TransferShortageFixture($this->branch))->actor('ca');
        $request = app(Service::class)->create($requester, ['expected_branch_id' => $this->branch->id, 'source_location_public_id' => $a['location']->public_id, 'destination_location_public_id' => $destination->public_id,
            'lines' => [['sku_public_id' => $a['sku']->public_id, 'quantity' => '5.000']]]);

        return [$request, $requester, $a['proposer']];
    }

    public function test_the_requester_withdraws_a_waiting_request_once_and_a_retry_is_harmless(): void
    {
        [$request, $requester] = $this->waiting();
        $this->assertTrue(collect(app(InventoryOperationsDirectoryService::class)->directory($requester)['stockRequests'])->firstWhere('publicId', $request->public_id)['canWithdraw']);
        $this->actingAs($requester)->post(route('inventory.stock-requests.withdraw', $request), ['expected_branch_id' => $this->branch->id, 'lock_version' => $request->lock_version, 'from' => 'transfers'])
            ->assertRedirect(route('inventory.transfers'))->assertSessionHasNoErrors();
        $this->assertSame(StockRequest::STATUS_WITHDRAWN, $request->refresh()->status);
        $this->assertSame(1, DB::table('audit_logs')->where('event', 'inventory.stock_request.withdrawn')->count());
        $again = app(Service::class)->withdraw($requester, $request, ['expected_branch_id' => $this->branch->id, 'lock_version' => 1]);
        $this->assertSame(StockRequest::STATUS_WITHDRAWN, $again->status);
        $this->assertSame(1, DB::table('audit_logs')->where('event', 'inventory.stock_request.withdrawn')->count());
        $this->assertFalse(collect(app(InventoryOperationsDirectoryService::class)->directory($requester)['stockRequests'])->firstWhere('publicId', $request->public_id)['canWithdraw']);
    }

    public function test_someone_else_or_a_decided_request_cannot_be_withdrawn(): void
    {
        [$request, $requester, $supervisor] = $this->waiting();
        $other = (new TransferShortageFixture($this->branch))->actor('ca');
        try {
            app(Service::class)->withdraw($other, $request, ['expected_branch_id' => $this->branch->id, 'lock_version' => $request->lock_version]);
            $this->fail('Another person withdrew the request.');
        } catch (AuthorizationException) {
        }
        app(BranchAccessService::class)->select($supervisor, $this->branch);
        $request = app(Service::class)->approve($supervisor, $request, ['expected_branch_id' => $this->branch->id, 'lock_version' => $request->lock_version]);
        $this->expectException(ValidationException::class);
        app(Service::class)->withdraw($requester, $request, ['expected_branch_id' => $this->branch->id, 'lock_version' => $request->lock_version]);
    }
}
