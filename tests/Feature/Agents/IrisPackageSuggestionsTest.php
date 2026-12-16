<?php

namespace Tests\Feature\Agents;

use App\Domain\Agents\Chat\ChatModel;
use App\Domain\Agents\Consultation\ConsultationHelper;
use App\Domain\Audit\Models\AuditLog;
use App\Domain\Clinical\Models\ClinicalServiceCatalogueItem;
use App\Domain\Clinical\Packages\CataloguePackage;
use App\Domain\Clinical\Packages\PackageCatalogueService;
use App\Domain\Visit\Billing\Models\ChargeDefinition;
use App\Domain\Visit\Billing\Models\PriceBook;
use App\Domain\Visit\Billing\Services\PricePublicationService;
use App\Domain\Visit\Billing\Services\PricingReferenceAdministrationService;
use App\Domain\Visit\Models\Visit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Clinical\ClinicalTestCase;
use Tests\Support\FakeChatModel;

/**
 * PKG-5 (PACKAGE-DESIGN.md section 4): when Iris is on, the consultation helper also offers the names of the packages that
 * could be ordered at this Self-pay visit, and keeps only picks that name one of them exactly. Nothing is saved. Synthetic data.
 */
class IrisPackageSuggestionsTest extends ClinicalTestCase
{
    private User $director;

    private PriceBook $book;

    private ClinicalServiceCatalogueItem $service;

    private FakeChatModel $model;

    protected function setUp(): void
    {
        parent::setUp();
        config(['agents.chat_enabled' => true]);
        $this->director = $this->actor('director');
        $this->selectBranch($this->director);
        $references = app(PricingReferenceAdministrationService::class);
        $this->book = $references->createPriceBook($this->director, null, ['name' => 'Synthetic self-pay', 'price_tier' => 'self_pay']);
        $this->service = ClinicalServiceCatalogueItem::factory()->create(['organisation_id' => $this->organisation->id, 'code' => 'SYN-LAB',
            'display_name' => 'Synthetic lipid profile', 'created_by_user_id' => $this->director->id, 'updated_by_user_id' => $this->director->id]);
        $this->publish($references->createServiceCharge($this->director, $this->service, ['code' => 'SYN-LAB', 'display_name' => 'Synthetic lipid profile']), 5000);
    }

    private function publish(ChargeDefinition $charge, int $sen): void
    {
        $version = (int) DB::table('price_entries')->where('price_book_id', $this->book->id)->where('charge_definition_id', $charge->id)->max('version');
        app(PricePublicationService::class)->publish($this->director, $this->book, $charge, $sen, $version, $this->branch->id, true);
    }

    private function package(string $code, ?int $priceSen = 4000): CataloguePackage
    {
        $package = app(PackageCatalogueService::class)->save($this->director, null, [
            'idempotency_key' => (string) Str::uuid(), 'code' => $code, 'display_name' => "Synthetic {$code}",
            'items' => [['type' => 'service', 'public_id' => $this->service->public_id, 'quantity' => '1']], 'diagnosis_ids' => [],
        ]);
        if ($priceSen !== null) {
            $this->publish(ChargeDefinition::query()->where('catalogue_package_id', $package->id)->sole(), $priceSen);
        }

        return $package;
    }

    /** @return array{0: User, 1: Visit} */
    private function consultation(string $reply): array
    {
        $this->model = new FakeChatModel([FakeChatModel::text($reply)]);
        $this->app->instance(ChatModel::class, $this->model);
        [$doctor, , $visit, $queue] = $this->servingFixture();
        $this->startEncounter($doctor, $visit, $queue);
        $this->selectBranch($doctor, $visit->branch);

        return [$doctor, $visit->refresh()];
    }

    private function ask(User $doctor, Visit $visit)
    {
        return $this->actingAs($doctor)->postJson(route('encounters.iris-suggestions', $visit), ['expected_branch_id' => $visit->branch_id, 'note' => 'Fever for 3 days, wants a lipid check.', 'key' => 'iris-pkg-0001']);
    }

    public function test_iris_picks_only_offered_priced_packages_and_nothing_is_saved(): void
    {
        $offered = $this->package('PKG-A');
        $this->package('PKG-B');
        $this->package('PKG-NOPRICE', null);
        [$doctor, $visit] = $this->consultation('{"diagnoses": [], "medicines": [], "missing": [], "packages": ["  synthetic   pkg-a ", "Synthetic PKG-NOPRICE", "Made up package", "Synthetic PKG-A"]}');
        $before = DB::table('treatment_plan_service_orders')->count() + DB::table('treatment_plan_medicine_orders')->count();

        $packages = $this->ask($doctor, $visit)->assertOk()->json('data.packages');

        $this->assertSame([$offered->public_id], array_column($packages, 'publicId'));
        $this->assertSame([ConsultationHelper::PACKAGE_REASON], $packages[0]['reasons']);
        $this->assertSame(4000, $packages[0]['priceSen']);
        $prompt = $this->model->calls[0]['turns'][0]['content'];
        $this->assertStringContainsString('Packages offered: Synthetic PKG-A; Synthetic PKG-B.', $prompt);
        $this->assertStringNotContainsString('PKG-NOPRICE', $prompt);
        $this->assertStringContainsString('"packages"', $this->model->calls[0]['system']);
        $this->assertSame($before, DB::table('treatment_plan_service_orders')->count() + DB::table('treatment_plan_medicine_orders')->count());
        $this->assertSame(1, AuditLog::query()->where('event', 'ai_chat.consultation_suggestions')->latest('id')->value('metadata')['packages']);
    }

    public function test_no_priced_package_sends_no_list_and_a_reply_without_packages_still_works(): void
    {
        $this->package('PKG-NOPRICE', null);
        [$doctor, $visit] = $this->consultation('{"diagnoses": ["Viral fever"], "medicines": [], "missing": []}');

        $this->assertSame([], $this->ask($doctor, $visit)->assertOk()->json('data.packages'));
        $this->assertStringNotContainsString('Packages offered', $this->model->calls[0]['turns'][0]['content']);
    }

    public function test_picks_are_exact_names_at_most_two_each_once(): void
    {
        $offered = [['publicId' => 'a', 'name' => 'Synthetic A', 'reasons' => []], ['publicId' => 'b', 'name' => 'Synthetic B', 'reasons' => []], ['publicId' => 'c', 'name' => 'Synthetic C', 'reasons' => []]];

        $this->assertSame(['b', 'a'], array_column(ConsultationHelper::pickPackages('{"packages": ["synthetic b", "Synthetic A", "Synthetic A", "Synthetic C"]}', $offered), 'publicId'));
        $this->assertSame([], ConsultationHelper::pickPackages('{"packages": ["Synthetic"]}', $offered));
        $this->assertSame([], ConsultationHelper::pickPackages('{"packages": "Synthetic A"}', $offered));
        $this->assertSame([], ConsultationHelper::pickPackages('{"packages": ["Synthetic A"]}', []));
        $this->assertSame([], ConsultationHelper::pickPackages('not json', $offered));
    }
}
