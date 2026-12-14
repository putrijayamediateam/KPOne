<?php

namespace Tests\Feature\Inventory;

use App\Domain\Organisation\Inventory\Services\ReceiptPhotoService;
use App\Domain\Organisation\Inventory\Services\ReceivingReviewService;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Visit\VisitTestCase;
use Tests\Support\VerifiedReceivingFixture;

/** STK-62b (owner, 11 Dec 2026): a receipt needs at least one photo of the delivery order; who may open it, and every view audited. */
class ReceiptPhotoTest extends VisitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(ReceiptPhotoService::DISK);
    }

    /**
     * @param  array<string, mixed>  $f
     * @param  list<UploadedFile>  $photos
     */
    private function postReceipt(array $f, array $photos): TestResponse
    {
        $this->actingAs($f['receiver']);
        $nonce = $this->get(route('inventory.index'))->assertOk()->inertiaProps('receiptMemoryContext.sessionNonce');

        return $this->post(route('inventory.purchase-orders.receipts.store', $f['order']), [...$f['payload'], 'receipt_session_nonce' => $nonce, 'photos' => $photos]);
    }

    /** @param array<string, mixed> $f */
    private function receipts(array $f): int
    {
        return DB::table('inventory_goods_receipts')->where('purchase_order_id', $f['order']->id)->count();
    }

    public function test_a_receipt_without_a_photo_or_with_a_non_image_is_refused_and_nothing_is_posted(): void
    {
        $f = (new VerifiedReceivingFixture($this->branch))->build();
        $this->selectBranch($f['receiver']);
        $audits = DB::table('audit_logs')->count();

        $this->postReceipt($f, [])->assertSessionHasErrors(['photos' => 'Add at least one photo of the delivery order.']);
        $this->postReceipt($f, [UploadedFile::fake()->create('dn.pdf', 10, 'application/pdf')])->assertSessionHasErrors('photos.0');
        $this->postReceipt($f, [UploadedFile::fake()->createWithContent('dn.jpg', 'not really a picture')])->assertSessionHasErrors('photos.0');
        $this->postReceipt($f, array_fill(0, 11, UploadedFile::fake()->image('dn.jpg')))->assertSessionHasErrors('photos');

        $this->assertSame(0, $this->receipts($f));
        $this->assertSame(0, DB::table('inventory_receipt_photos')->count());
        $this->assertSame([], Storage::disk(ReceiptPhotoService::DISK)->allFiles());
        $this->assertSame($audits, DB::table('audit_logs')->count());
    }

    public function test_photos_are_stored_privately_with_the_receipt_and_a_replay_adds_none(): void
    {
        $f = (new VerifiedReceivingFixture($this->branch))->build();
        $this->selectBranch($f['receiver']);

        $this->postReceipt($f, [UploadedFile::fake()->image('dn-front.jpg'), UploadedFile::fake()->image('dn-back.png')])->assertSessionHasNoErrors();
        $this->postReceipt($f, [UploadedFile::fake()->image('again.jpg')])->assertSessionHasNoErrors();

        $receipt = DB::table('inventory_goods_receipts')->where('purchase_order_id', $f['order']->id)->sole();
        $photos = DB::table('inventory_receipt_photos')->where('goods_receipt_id', $receipt->id)->orderBy('id')->get();
        $this->assertSame(['image/jpeg', 'image/png'], $photos->pluck('mime_type')->all());
        $this->assertSame(['dn-front.jpg', 'dn-back.png'], $photos->pluck('original_name')->all());
        $this->assertSame((int) $f['receiver']->id, (int) $photos[0]->uploaded_by_user_id);
        foreach ($photos as $photo) {
            Storage::disk(ReceiptPhotoService::DISK)->assertExists($photo->storage_path);
        }
        $this->assertCount(2, Storage::disk(ReceiptPhotoService::DISK)->allFiles());
        $this->assertSame(1, DB::table('audit_logs')->where('event', 'inventory.goods_receipt.photos_added')->count());

        $this->expectException(QueryException::class);
        DB::table('inventory_receipt_photos')->where('id', $photos[0]->id)->update(['original_name' => 'changed.jpg']);
    }

    public function test_receivers_finance_and_the_director_open_a_photo_others_cannot_and_each_view_is_audited(): void
    {
        $f = (new VerifiedReceivingFixture($this->branch))->build();
        $this->selectBranch($f['receiver']);
        $this->postReceipt($f, [UploadedFile::fake()->image('dn.jpg')])->assertSessionHasNoErrors();
        $publicId = DB::table('inventory_receipt_photos')->value('public_id');
        $url = route('inventory.receipt-photos.show', $publicId);

        $rows = app(ReceivingReviewService::class)->page($f['receiver'], [])['receipts']['rows'];
        $this->assertSame([$url], $rows[0]['photos']);
        $this->assertArrayNotHasKey('receipt_id', $rows[0]);

        foreach (['receiver' => $f['receiver'], 'finance' => $f['finance'], 'director' => $f['director']] as $who => $user) {
            $this->selectBranch($user);
            $response = $this->actingAs($user)->get($url)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
            $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'), $who);
        }
        $this->assertSame(3, DB::table('audit_logs')->where('event', 'inventory.receipt_photo.viewed')->count());

        $doctor = (new VerifiedReceivingFixture($this->branch))->actor('resident_doctor');
        $this->selectBranch($doctor);
        $this->actingAs($doctor)->get($url)->assertForbidden();
        $this->assertSame(3, DB::table('audit_logs')->where('event', 'inventory.receipt_photo.viewed')->count());

        $this->actingAs($f['receiver'])->get(route('inventory.receipt-photos.show', '00000000-0000-4000-8000-000000000000'))->assertNotFound();
    }

    public function test_the_supplier_bill_review_shows_photo_links_only_to_people_who_may_open_them(): void
    {
        $f = (new VerifiedReceivingFixture($this->branch))->build();
        $this->selectBranch($f['receiver']);
        $this->postReceipt($f, [UploadedFile::fake()->image('dn.jpg')])->assertSessionHasNoErrors();
        $url = route('inventory.receipt-photos.show', DB::table('inventory_receipt_photos')->value('public_id'));

        $links = app(ReceiptPhotoService::class)->linksForOrders([$f['order']->id]);
        $this->assertSame([$f['order']->id => [$url]], $links);
        $this->assertSame([], app(ReceiptPhotoService::class)->linksForOrders([]));
    }
}
