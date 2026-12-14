<?php

namespace App\Domain\Visit\Billing\Services;

use App\Domain\Access\TransactionalActorAuthority;
use App\Domain\Audit\AuditRecorder;
use App\Domain\Clinical\Packages\CataloguePackage;
use App\Domain\Clinical\Packages\PackagePrices;
use App\Domain\Visit\Billing\Models\ChargeDefinition;
use App\Domain\Visit\Billing\Models\PriceBook;
use App\Domain\Visit\Billing\Models\PriceEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PricePublicationService
{
    public const EMPTY_AMOUNT_MESSAGE = 'Enter an amount. Type 0.00 if this is free.';

    public function __construct(private TransactionalActorAuthority $authority, private AuditRecorder $audit) {}

    // Owner decision 2026-11-29: publishing the amount that is already the current version only adds noise to the history.
    public const UNCHANGED_AMOUNT_MESSAGE = 'This is already the published price. Enter a different amount.';

    public const PANEL_BY_PROPOSAL_MESSAGE = 'Panel prices are changed by proposal. Use Panel price changes.';

    public function publish(User $actor, PriceBook $book, ChargeDefinition $charge, mixed $amountSen, int $expectedVersion, int $expectedBranch, bool $confirmNotLower = false): PriceEntry
    {
        // CAT-1b: an empty amount is refused with a clear message, never read as zero.
        if ($amountSen === null || (is_string($amountSen) && trim($amountSen) === '')) {
            throw ValidationException::withMessages(['amount_sen' => self::EMPTY_AMOUNT_MESSAGE]);
        }
        $amount = ExactMoney::sen($amountSen, 'unit_price_sen');
        $branch = $this->authority->branch($actor, $expectedBranch);

        return DB::transaction(function () use ($actor, $book, $charge, $amount, $expectedVersion, $branch, $confirmNotLower): PriceEntry {
            $actor = $this->authority->lock($actor, $branch, 'prices.publish.organisation');
            // PKG-2: a package is locked before its charge, the order PackageCatalogueService uses when it renames both.
            $package = $charge->type === 'package' ? CataloguePackage::query()->whereKey($charge->catalogue_package_id)
                ->where('organisation_id', $actor->organisation_id)->lockForUpdate()->firstOrFail() : null;
            $charge = ChargeDefinition::query()->whereKey($charge->id)->where('organisation_id', $actor->organisation_id)->where('is_active', true)->lockForUpdate()->firstOrFail();
            $book = PriceBook::query()->whereKey($book->id)->where('organisation_id', $actor->organisation_id)->where('is_active', true)->where('currency', 'MYR')->lockForUpdate()->firstOrFail();
            abort_unless($book->branch_id === null || $book->branch_id === $branch->id, 404);
            if ($book->price_tier === 'panel') {
                // Owner decision 27 (21 Nov 2026): a Panel price changes only by proposal and approval
                // (PanelPriceProposalService), so direct publishing is closed for every Panel price book.
                throw ValidationException::withMessages(['prices' => self::PANEL_BY_PROPOSAL_MESSAGE]);
            } elseif ($book->panel_id !== null) {
                abort(404);
            }
            $notLower = $package !== null && $this->checkPackagePrice($package, $book, $amount, $confirmNotLower);
            $version = (int) PriceEntry::query()->where('price_book_id', $book->id)->where('charge_definition_id', $charge->id)->max('version');
            if ($version !== $expectedVersion) {
                throw ValidationException::withMessages(['price' => 'The published price changed. Review before publishing.']);
            }
            if ($version > 0 && (int) PriceEntry::query()->where('price_book_id', $book->id)->where('charge_definition_id', $charge->id)->where('version', $version)->value('unit_price_sen') === $amount) {
                throw ValidationException::withMessages(['amount_sen' => self::UNCHANGED_AMOUNT_MESSAGE]);
            }
            $entry = new PriceEntry;
            $entry->forceFill(['organisation_id' => $actor->organisation_id, 'price_book_id' => $book->id, 'charge_definition_id' => $charge->id, 'unit_price_sen' => $amount, 'version' => $version + 1, 'effective_at' => now()->utc(), 'published_by_user_id' => $actor->id])->save();
            $this->audit->record('billing.price_published', $entry, ['record_version' => $entry->version, ...($notLower ? ['package_price_not_lower' => true] : [])], $actor, $branch);

            return $entry;
        }, 3);
    }

    /**
     * PKG-2 (owner, 14 Dec 2026): a package is priced only while active, only in a Self-pay book, and only once every item
     * has its own price there. A price that is not lower than the items bought one by one needs the publisher's
     * confirmation. Returns whether it was not lower, for the audit record.
     */
    private function checkPackagePrice(CataloguePackage $package, PriceBook $book, int $amount, bool $confirmNotLower): bool
    {
        if (! $package->is_active) {
            throw ValidationException::withMessages(['amount_sen' => 'Make the package active before pricing it.']);
        }
        if ($book->price_tier !== 'self_pay') {
            throw ValidationException::withMessages(['prices' => 'Packages are Self-pay only.']);
        }
        $package->load(['items.service:id,display_name', 'items.medicine:id,display_name']);
        $prices = app(PackagePrices::class);
        $items = $prices->itemsTotal($package, $book, $prices->selfPayBooks($package->organisation_id));
        if ($items['totalSen'] === null) {
            throw ValidationException::withMessages(['amount_sen' => 'Give these items their own Self-pay price here first: '.implode(', ', $items['missing']).'.']);
        }
        $notLower = $amount >= $items['totalSen'];
        if ($notLower && ! $confirmNotLower) {
            throw ValidationException::withMessages(['confirm_not_lower' => sprintf(
                'RM %s is not lower than the items bought one by one (RM %s). Publish it anyway?',
                number_format($amount / 100, 2), number_format($items['totalSen'] / 100, 2),
            )]);
        }

        return $notLower;
    }

    /**
     * Writes the PriceEntry of an approved Panel price change (PanelPriceProposalService). The only way a Panel price
     * is meant to be written once direct publishing of Panel books is closed. The caller holds the charge, price book and
     * proposal locks, has checked the version and the effective time, and records its own audit.
     */
    public function publishApproved(User $actor, PriceBook $book, ChargeDefinition $charge, int $amountSen, int $expectedVersion, CarbonImmutable $effectiveAt): PriceEntry
    {
        $version = (int) PriceEntry::query()->where('price_book_id', $book->id)->where('charge_definition_id', $charge->id)->max('version');
        if ($version !== $expectedVersion) {
            throw ValidationException::withMessages(['price' => 'The price changed after this was proposed. Propose it again.']);
        }
        $entry = new PriceEntry;
        $entry->forceFill(['organisation_id' => $actor->organisation_id, 'price_book_id' => $book->id, 'charge_definition_id' => $charge->id, 'unit_price_sen' => $amountSen, 'version' => $version + 1, 'effective_at' => $effectiveAt, 'published_by_user_id' => $actor->id])->save();

        return $entry;
    }
}
