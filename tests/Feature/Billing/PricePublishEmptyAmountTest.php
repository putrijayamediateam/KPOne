<?php

namespace Tests\Feature\Billing;

use App\Domain\Visit\Billing\Models\ChargeDefinition;
use App\Domain\Visit\Billing\Models\PriceBook;
use App\Domain\Visit\Billing\Services\PricePublicationService;
use App\Domain\Visit\Billing\Services\PricingReferenceAdministrationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Clinical\ClinicalTestCase;

/**
 * CAT-1b (owner decision 2026-11-05): publishing a price with an empty amount is refused with a clear message,
 * never read as RM 0.00. An amount typed as 0.00 (zero sen) is still allowed.
 */
class PricePublishEmptyAmountTest extends ClinicalTestCase
{
    /** @return array{0: PriceBook, 1: ChargeDefinition} */
    private function bookAndCharge(): array
    {
        $references = app(PricingReferenceAdministrationService::class);

        return [
            $references->createPriceBook($this->actor('administrator'), null, ['name' => 'Empty amount book', 'currency' => 'MYR']),
            $references->createConsultationCharge($this->actor('administrator'), ['code' => 'EMPTY-AMOUNT', 'display_name' => 'Empty amount consultation']),
        ];
    }

    /** @return array<string, array{0: mixed, 1: bool}> */
    public static function emptyAmounts(): array
    {
        return [
            'missing' => [null, false],
            'null' => [null, true],
            'empty string' => ['', true],
            'spaces only' => ['   ', true],
        ];
    }

    #[DataProvider('emptyAmounts')]
    public function test_the_publication_service_refuses_an_empty_amount_on_every_path(mixed $amount, bool $send): void
    {
        $pricing = $this->actor('administrator');
        $this->selectBranch($pricing);
        [$book, $charge] = $this->bookAndCharge();

        try {
            app(PricePublicationService::class)->publish($pricing, $book, $charge, $send ? $amount : null, 0, $this->branch->id);
            $this->fail('An empty amount must be refused.');
        } catch (ValidationException $exception) {
            $this->assertSame(['Enter an amount. Type 0.00 if this is free.'], $exception->errors()['amount_sen'] ?? null);
        }

        $this->assertDatabaseMissing('price_entries', ['charge_definition_id' => $charge->id]);
    }

    public function test_the_publication_service_refuses_the_current_amount_on_every_path(): void
    {
        $pricing = $this->actor('administrator');
        $this->selectBranch($pricing);
        [$book, $charge] = $this->bookAndCharge();
        $service = app(PricePublicationService::class);
        $service->publish($pricing, $book, $charge, 1250, 0, $this->branch->id);

        try {
            $service->publish($pricing, $book, $charge, '1250', 1, $this->branch->id);
            $this->fail('The current amount must be refused.');
        } catch (ValidationException $exception) {
            $this->assertSame([PricePublicationService::UNCHANGED_AMOUNT_MESSAGE], $exception->errors()['amount_sen'] ?? null);
        }

        $this->assertSame(1, DB::table('price_entries')->where('charge_definition_id', $charge->id)->count());
    }
}
