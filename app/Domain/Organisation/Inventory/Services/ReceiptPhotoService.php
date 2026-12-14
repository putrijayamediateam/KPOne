<?php

namespace App\Domain\Organisation\Inventory\Services;

use App\Domain\Access\BranchAccessService;
use App\Domain\Audit\AuditRecorder;
use App\Domain\Organisation\Inventory\Models\GoodsReceipt;
use App\Domain\Organisation\Inventory\Models\PurchaseOrder;
use App\Domain\Organisation\Models\Branch;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * STK-62b (owner, 11 Dec 2026): photos of the supplier's delivery order or invoice, required when receiving.
 * Same file rules as Panel claim photos; stored on the private disk; append-only.
 */
class ReceiptPhotoService
{
    public const DISK = 'local';

    public const MAX_PHOTOS = 10;

    public const MAX_BYTES = 5 * 1024 * 1024;

    /** Who may open a receipt photo at the photo's branch (owner: receivers, Finance Officer, Account Assistant, Director). */
    public const VIEW_PERMISSIONS = [
        ProcurementService::RECEIVE_PERMISSION,
        SupplierInvoiceService::RECORD,
        SupplierInvoiceService::APPROVE,
        SupplierInvoiceService::VIEW,
    ];

    public function __construct(private readonly AuditRecorder $audit, private readonly BranchAccessService $access) {}

    /**
     * Post a receipt against a purchase order together with its required delivery-order photos, in one transaction.
     * A replay of the same idempotency key returns the receipt already posted and adds no photos.
     *
     * @param  array<string, mixed>  $attributes
     * @param  array<mixed>  $photos
     */
    public function receive(User $actor, PurchaseOrder $order, array $attributes, array $photos): GoodsReceipt
    {
        $checked = $this->validate($photos);
        $paths = [];
        try {
            $receipt = DB::transaction(function () use ($actor, $order, $attributes, $checked, &$paths): GoodsReceipt {
                $receipt = app(ProcurementService::class)->receive($actor, $order, $attributes);
                $locked = DB::table('inventory_goods_receipts')->where('id', $receipt->id)->lockForUpdate()->first(['id']);
                abort_unless($locked !== null, 404);
                if (! DB::table('inventory_receipt_photos')->where('goods_receipt_id', $receipt->id)->exists()) {
                    $branch = Branch::query()->whereKey(DB::table('inventory_locations')->where('id', $order->destination_location_id)->value('branch_id'))->firstOrFail();
                    $paths = $this->attach($actor, $receipt, $branch, $checked);
                }

                return $receipt;
            });
        } catch (\Throwable $e) {
            $this->forget($paths);

            throw $e;
        }

        return $receipt;
    }

    /**
     * Refuse anything but 1 to 10 JPG or PNG files of at most 5 MB, checked by content.
     *
     * @param  array<mixed>  $photos
     * @return list<array{file: UploadedFile, mime: string}>
     */
    public function validate(array $photos): array
    {
        if ($photos === []) {
            throw ValidationException::withMessages(['photos' => 'Add at least one photo of the delivery order.']);
        }
        if (count($photos) > self::MAX_PHOTOS) {
            throw ValidationException::withMessages(['photos' => 'A receipt holds at most '.self::MAX_PHOTOS.' photos.']);
        }
        $checked = [];
        foreach (array_values($photos) as $index => $photo) {
            $path = $photo instanceof UploadedFile ? $photo->getRealPath() : false;
            $mime = $path === false ? '' : (string) (new \finfo(FILEINFO_MIME_TYPE))->file($path);
            if (! $photo instanceof UploadedFile || ! $photo->isValid() || ! in_array($mime, ['image/jpeg', 'image/png'], true)
                || $photo->getSize() < 1 || $photo->getSize() > self::MAX_BYTES) {
                throw ValidationException::withMessages(["photos.{$index}" => 'Upload a JPG or PNG image of at most 5 MB.']);
            }
            $checked[] = ['file' => $photo, 'mime' => $mime];
        }

        return $checked;
    }

    /**
     * Store the checked photos for a receipt posted in the caller's transaction. Returns the stored paths so the
     * caller can delete them if the transaction rolls back.
     *
     * @param  list<array{file: UploadedFile, mime: string}>  $photos
     * @return list<string>
     */
    public function attach(User $actor, GoodsReceipt $receipt, Branch $branch, array $photos): array
    {
        $paths = [];
        foreach ($photos as $photo) {
            $publicId = (string) Str::uuid();
            $extension = $photo['mime'] === 'image/jpeg' ? 'jpg' : 'png';
            $path = "inventory-receipts/{$receipt->organisation_id}/{$branch->id}/{$receipt->public_id}/{$publicId}.{$extension}";
            $paths[] = $path;
            if (Storage::disk(self::DISK)->putFileAs(dirname($path), $photo['file'], basename($path)) === false) {
                throw new \RuntimeException('Receipt photo storage failed.');
            }
            DB::table('inventory_receipt_photos')->insert([
                'public_id' => $publicId,
                'organisation_id' => $receipt->organisation_id,
                'branch_id' => $branch->id,
                'goods_receipt_id' => $receipt->id,
                'original_name' => Str::limit(preg_replace('/[^\p{L}\p{N} ._()-]+/u', '_', (string) $photo['file']->getClientOriginalName()) ?: 'photo', 200, ''),
                'mime_type' => $photo['mime'],
                'size_bytes' => (int) $photo['file']->getSize(),
                'sha256' => hash_file('sha256', (string) $photo['file']->getRealPath()) ?: str_repeat('0', 64),
                'storage_path' => $path,
                'uploaded_by_user_id' => $actor->id,
                'created_at' => now()->utc(),
            ]);
        }
        abort_unless($this->audit->record('inventory.goods_receipt.photos_added', $receipt, ['photo_count' => count($photos)], $actor, $branch) !== null, 503);

        return $paths;
    }

    /** @param list<string> $paths */
    public function forget(array $paths): void
    {
        foreach ($paths as $path) {
            Storage::disk(self::DISK)->delete($path);
        }
    }

    /**
     * Authorise one photo for the actor and record the view (identifiers only).
     *
     * @return array{path: string, mime: string}
     */
    public function open(User $actor, string $publicId): array
    {
        abort_unless(Str::isUuid($publicId), 404);
        $actor = $actor->fresh()?->load(['roles.permissions', 'permissions']);
        abort_unless($actor && $actor->is_active, 403);
        $photo = DB::table('inventory_receipt_photos')->where('public_id', strtolower($publicId))->where('organisation_id', $actor->organisation_id)->first();
        abort_unless($photo !== null, 404);
        $branch = Branch::query()->whereKey($photo->branch_id)->where('organisation_id', $actor->organisation_id)->firstOrFail();
        abort_unless($actor->canAny(self::VIEW_PERMISSIONS) && $this->access->hasEffectiveAssignment($actor, $branch), 403);
        abort_unless(Storage::disk(self::DISK)->exists($photo->storage_path), 404);
        $receipt = GoodsReceipt::query()->whereKey((int) $photo->goods_receipt_id)->firstOrFail();
        abort_unless($this->audit->record('inventory.receipt_photo.viewed', $receipt, ['photo_id' => $photo->id], $actor, $branch) !== null, 503);

        return ['path' => $photo->storage_path, 'mime' => $photo->mime_type];
    }

    /**
     * Photo links for receipts, keyed by receipt id, for pages the actor already may see.
     *
     * @param  array<int, int>  $receiptIds
     * @return array<int, list<string>>
     */
    public function linksFor(array $receiptIds): array
    {
        $out = [];
        if ($receiptIds === []) {
            return $out;
        }
        foreach (DB::table('inventory_receipt_photos')->whereIn('goods_receipt_id', $receiptIds)->orderBy('id')->get(['goods_receipt_id', 'public_id']) as $row) {
            $out[(int) $row->goods_receipt_id][] = route('inventory.receipt-photos.show', $row->public_id);
        }

        return $out;
    }

    /**
     * Photo links for every receipt on the given purchase orders, keyed by order id (supplier bill review).
     *
     * @param  list<int>  $orderIds
     * @return array<int, list<string>>
     */
    public function linksForOrders(array $orderIds): array
    {
        $out = [];
        if ($orderIds === []) {
            return $out;
        }
        foreach (DB::table('inventory_receipt_photos as ph')->join('inventory_goods_receipts as r', 'r.id', '=', 'ph.goods_receipt_id')->whereIn('r.purchase_order_id', $orderIds)->orderBy('ph.id')->get(['r.purchase_order_id', 'ph.public_id']) as $row) {
            $out[(int) $row->purchase_order_id][] = route('inventory.receipt-photos.show', $row->public_id);
        }

        return $out;
    }
}
