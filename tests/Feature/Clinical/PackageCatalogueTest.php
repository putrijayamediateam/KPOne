<?php

namespace Tests\Feature\Clinical;

use App\Domain\Audit\Models\AuditLog;
use App\Domain\Clinical\Models\ClinicalServiceCatalogueItem;
use App\Domain\Clinical\Models\DiagnosisPreset;
use App\Domain\Clinical\Models\MedicineCatalogueItem;
use App\Domain\Clinical\Packages\CataloguePackage;
use App\Domain\Clinical\Packages\PackageCatalogueService;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

/** PKG-1 (owner, 14 Dec 2026; docs/teams/catalogue-settings/PACKAGE-DESIGN.md): the package catalogue. */
class PackageCatalogueTest extends ClinicalTestCase
{
    private function service(): PackageCatalogueService
    {
        return app(PackageCatalogueService::class);
    }

    private function preset(User $actor, string $name, string $status = 'approved'): DiagnosisPreset
    {
        $preset = new DiagnosisPreset;
        $preset->forceFill(['organisation_id' => $actor->organisation_id, 'name' => $name, 'normalized_name' => Str::lower($name),
            'status' => $status, 'created_by_user_id' => $actor->id])->save();

        return $preset;
    }

    /** @return array<string, mixed> */
    private function attributes(User $actor, array $overrides = []): array
    {
        $service = ClinicalServiceCatalogueItem::factory()->create(['organisation_id' => $actor->organisation_id, 'created_by_user_id' => $actor->id, 'updated_by_user_id' => $actor->id]);
        $medicine = MedicineCatalogueItem::factory()->create(['organisation_id' => $actor->organisation_id, 'created_by_user_id' => $actor->id, 'updated_by_user_id' => $actor->id]);

        return [
            'idempotency_key' => (string) Str::uuid(), 'code' => 'pkg-syn', 'display_name' => 'Synthetic check package',
            'doctor_note' => ' Fasting 8 hours ', 'rule_min_age' => 30, 'rule_max_age' => null, 'rule_sex' => null,
            'rule_min_bmi' => '25', 'rule_max_bmi' => null,
            'items' => [['type' => 'service', 'public_id' => $service->public_id, 'quantity' => '1'], ['type' => 'medicine', 'public_id' => $medicine->public_id, 'quantity' => '2.5']],
            'diagnosis_ids' => [$this->preset($actor, 'Synthetic hypertension')->id],
            ...$overrides,
        ];
    }

    public function test_director_and_administrator_hold_the_permission_and_others_do_not(): void
    {
        $this->assertTrue($this->actor('director')->can(PackageCatalogueService::PERMISSION));
        $this->assertTrue($this->actor('administrator')->can(PackageCatalogueService::PERMISSION));
        foreach (['ca', 'ca_supervisor', 'resident_doctor', 'finance_officer', 'technical_admin'] as $role) {
            $this->assertFalse($this->actor($role)->can(PackageCatalogueService::PERMISSION), $role);
        }
        $this->actingAs($this->actor('ca'))->get('/catalogue/packages')->assertForbidden();
    }

    public function test_create_stores_contents_and_rules_and_audits_field_names_only(): void
    {
        $director = $this->actor('director');
        $package = $this->service()->save($director, null, $this->attributes($director));

        $this->assertSame('PKG-SYN', $package->code);
        $this->assertSame('Fasting 8 hours', $package->doctor_note);
        $this->assertSame(1, $package->lock_version);
        $this->assertSame(30, $package->rule_min_age);
        $this->assertSame('25.0', (string) $package->rule_min_bmi);
        $this->assertSame(['1.000', '2.500'], $package->items()->pluck('quantity')->map(fn ($q) => (string) $q)->all());
        $this->assertSame(1, $package->diagnoses()->count());

        $audit = AuditLog::query()->where('event', 'catalogue_package.created')->sole();
        $this->assertSame(['code', 'display_name', 'doctor_note', 'rules', 'items'], $audit->metadata['changed_fields']);
        $this->assertStringNotContainsString('Fasting', json_encode($audit->metadata));

        $this->actingAs($director)->get('/catalogue/packages')->assertInertia(fn (Assert $page) => $page
            ->component('Catalogue/Packages')
            ->where('packages.0.code', 'PKG-SYN')
            ->where('packages.0.items.1.quantity', '2.5')
            ->where('packages.0.rules.minBmi', 25)
            ->where('packages.0.rules.diagnoses.0.name', 'Synthetic hypertension'));
    }

    public function test_a_retry_with_the_same_key_creates_once_and_a_changed_payload_is_refused(): void
    {
        $director = $this->actor('director');
        $attributes = $this->attributes($director);
        $first = $this->service()->save($director, null, $attributes);
        $again = $this->service()->save($director, null, $attributes);
        $this->assertTrue($first->is($again));
        $this->assertSame(1, CataloguePackage::query()->count());

        $this->expectException(ValidationException::class);
        $this->service()->save($director, null, [...$attributes, 'display_name' => 'Synthetic other name']);
    }

    public function test_update_checks_the_version_and_a_save_that_changes_nothing_writes_nothing(): void
    {
        $director = $this->actor('director');
        $attributes = $this->attributes($director);
        $package = $this->service()->save($director, null, $attributes);
        $edit = fn (array $overrides) => $this->service()->save($director, $package, [...$attributes, 'idempotency_key' => (string) Str::uuid(), 'lock_version' => $package->fresh()->lock_version, ...$overrides]);

        $edit([]);
        $this->assertSame(1, $package->fresh()->lock_version);
        $this->assertSame(0, AuditLog::query()->where('event', 'catalogue_package.updated')->count());

        $edit(['rule_sex' => 'female', 'items' => [$attributes['items'][0]]]);
        $this->assertSame(2, $package->fresh()->lock_version);
        $this->assertSame(1, $package->items()->count());
        $this->assertSame(['rules', 'items'], AuditLog::query()->where('event', 'catalogue_package.updated')->sole()->metadata['changed_fields']);

        try {
            $this->service()->save($director, $package, [...$attributes, 'idempotency_key' => (string) Str::uuid(), 'lock_version' => 1]);
            $this->fail('A stale version must be refused');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('lock_version', $exception->errors());
        }
    }

    public function test_contents_and_rules_are_validated(): void
    {
        $director = $this->actor('director');
        $attributes = $this->attributes($director);
        $refused = function (array $overrides, string $field) use ($director, $attributes): void {
            try {
                $this->service()->save($director, null, [...$attributes, 'idempotency_key' => (string) Str::uuid(), ...$overrides]);
                $this->fail("$field should be refused");
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey($field, $exception->errors());
            }
        };

        $refused(['items' => []], 'items');
        $refused(['items' => [$attributes['items'][0], $attributes['items'][0]]], 'items');
        $refused(['items' => [['type' => 'service', 'public_id' => (string) Str::uuid(), 'quantity' => '1']]], 'items.0.public_id');
        $refused(['items' => [[...$attributes['items'][0], 'quantity' => '0']]], 'items.0.quantity');
        $refused(['rule_min_age' => 50, 'rule_max_age' => 40], 'rule_max_age');
        $refused(['rule_min_bmi' => 5], 'rule_min_bmi');
        $refused(['rule_sex' => 'other'], 'rule_sex');
        $refused(['diagnosis_ids' => [$this->preset($director, 'Synthetic draft', 'draft')->id]], 'diagnosis_ids');

        $archived = ClinicalServiceCatalogueItem::factory()->create(['organisation_id' => $director->organisation_id, 'is_active' => false, 'created_by_user_id' => $director->id, 'updated_by_user_id' => $director->id]);
        $refused(['items' => [['type' => 'service', 'public_id' => $archived->public_id, 'quantity' => '1']]], 'items.0.public_id');

        $this->service()->save($director, null, $attributes);
        $refused(['code' => 'PKG-syn'], 'code');
    }

    public function test_archive_and_activate_use_the_version_and_are_audited(): void
    {
        $director = $this->actor('director');
        $package = $this->service()->save($director, null, $this->attributes($director));
        $archived = $this->service()->setActive($director, $package, false, ['lock_version' => 1, 'idempotency_key' => (string) Str::uuid()]);
        $this->assertFalse($archived->is_active);
        $this->assertSame(2, $archived->lock_version);
        $this->assertSame(1, AuditLog::query()->where('event', 'catalogue_package.archived')->count());

        $this->expectException(ValidationException::class);
        $this->service()->setActive($director, $package, true, ['lock_version' => 1, 'idempotency_key' => (string) Str::uuid()]);
    }

    public function test_http_routes_save_through_the_service_and_others_cannot(): void
    {
        $administrator = $this->actor('administrator');
        $attributes = $this->attributes($administrator);
        $this->actingAs($administrator)->post('/catalogue/packages', $attributes)->assertSessionHasNoErrors()->assertRedirect();
        $package = CataloguePackage::query()->sole();
        $this->patch("/catalogue/packages/{$package->public_id}", [...$attributes, 'idempotency_key' => (string) Str::uuid(), 'lock_version' => 1, 'display_name' => 'Synthetic renamed'])->assertSessionHasNoErrors();
        $this->assertSame('Synthetic renamed', $package->fresh()->display_name);
        $this->post("/catalogue/packages/{$package->public_id}/archive", ['lock_version' => 2, 'idempotency_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $this->assertFalse($package->fresh()->is_active);

        $this->actingAs($this->actor('resident_doctor'))->post('/catalogue/packages', [...$attributes, 'idempotency_key' => (string) Str::uuid(), 'code' => 'PKG-DOC'])->assertForbidden();
        $this->expectException(AuthorizationException::class);
        $this->service()->save($this->actor('finance_officer'), null, [...$attributes, 'idempotency_key' => (string) Str::uuid(), 'code' => 'PKG-FIN']);
    }

    public function test_postgresql_refuses_half_items_bad_rules_and_deletion(): void
    {
        $director = $this->actor('director');
        $package = $this->service()->save($director, null, $this->attributes($director));
        try {
            DB::transaction(fn () => DB::table('catalogue_package_items')->where('catalogue_package_id', $package->id)->limit(1)->update(['medicine_catalogue_item_id' => null, 'clinical_service_catalogue_item_id' => null]));
            $this->fail('An item with neither a service nor a medicine must be refused');
        } catch (QueryException) {
        }
        try {
            DB::transaction(fn () => DB::table('catalogue_packages')->where('id', $package->id)->update(['rule_min_age' => 60, 'rule_max_age' => 20]));
            $this->fail('Crossed age rules must be refused');
        } catch (QueryException) {
        }
        $this->expectException(\LogicException::class);
        $package->delete();
    }
}
