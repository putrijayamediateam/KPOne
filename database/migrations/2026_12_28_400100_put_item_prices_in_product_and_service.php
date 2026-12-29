<?php

// Owner, 28 December 2026: every price sits on the item in Product & service. One Self-pay price for all branches, one price
// for every Panel (no default Panel price) and a cost price typed by hand. Existing prices are copied, never changed: the
// price each Panel pays today stays the same, and a branch price is used only where the clinic-wide price is missing.
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE price_books DROP CONSTRAINT price_book_shape');
            DB::statement("ALTER TABLE price_books ADD CONSTRAINT price_book_shape CHECK (currency='MYR' AND ((price_tier='self_pay' AND panel_id IS NULL AND ((branch_id IS NULL AND scope_key='organisation') OR (branch_id IS NOT NULL AND scope_key='branch:'||branch_id::text))) OR (price_tier='panel' AND branch_id IS NULL AND ((panel_id IS NULL AND scope_key='panel:default') OR (panel_id IS NOT NULL AND scope_key='panel:'||panel_id::text))) OR (price_tier='cost' AND branch_id IS NULL AND panel_id IS NULL AND scope_key='cost')))");
        }

        // The four roles that change prices; the other three hold both permissions already.
        $officer = Role::query()->where('name', 'panel_officer')->where('guard_name', 'web')->first();
        foreach (['prices.publish.organisation', 'pricing.references.manage.organisation'] as $name) {
            $officer?->givePermissionTo(Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']));
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (DB::table('organisations')->orderBy('id')->pluck('id') as $organisation) {
            $this->branchPricesToOne((int) $organisation);
            $this->defaultPanelPricesToEveryPanel((int) $organisation);
        }
    }

    public function down(): void
    {
        // Prices are retained evidence and the grant is owner-approved: a reversal needs its own reviewed forward migration.
    }

    private function branchPricesToOne(int $organisation): void
    {
        $books = $this->activeBooks($organisation)->where('price_tier', 'self_pay')->whereNotNull('branch_id')->pluck('id');
        if ($books->isEmpty()) {
            return;
        }
        $clinic = $this->book($organisation, 'organisation', ['name' => 'Self-pay', 'price_tier' => 'self_pay', 'panel_id' => null]);
        // The newest branch price first, for an item with no clinic-wide price in effect.
        $done = [];
        foreach ($this->inEffect($books->map(fn (mixed $id): int => (int) $id)->values()->all())->orderByDesc('effective_at')->orderByDesc('id')->get() as $entry) {
            if (isset($done[$entry->charge_definition_id])) {
                continue;
            }
            $done[$entry->charge_definition_id] = true;
            $newest = $this->newestInEffect((int) $entry->price_book_id, (int) $entry->charge_definition_id);
            $this->copy($clinic, $newest);
        }
        DB::table('price_books')->whereIn('id', $books)->update(['is_active' => false, 'updated_at' => now()]);
    }

    private function defaultPanelPricesToEveryPanel(int $organisation): void
    {
        $default = $this->activeBooks($organisation)->where('scope_key', 'panel:default')->value('id');
        if ($default === null) {
            return;
        }
        $charges = DB::table('price_entries')->where('price_book_id', $default)->distinct()->orderBy('charge_definition_id')->pluck('charge_definition_id');
        foreach (DB::table('panels')->where('organisation_id', $organisation)->orderBy('id')->get(['id', 'name']) as $panel) {
            $book = $this->book($organisation, 'panel:'.$panel->id, ['name' => mb_substr((string) $panel->name, 0, 150), 'price_tier' => 'panel', 'panel_id' => $panel->id]);
            foreach ($charges as $charge) {
                if ($this->newestInEffect($book, (int) $charge) !== null) {
                    continue;
                }
                $own = $this->entries($book, (int) $charge)->get();
                $now = $this->newestInEffect((int) $default, (int) $charge);
                $later = $own->isNotEmpty() ? $own : $this->entries((int) $default, (int) $charge)->where('version', '>', $now->version ?? 0)->get();
                foreach ([$now, ...$later] as $entry) {
                    $this->copy($book, $entry, always: true);
                }
            }
        }
        DB::table('price_books')->where('id', $default)->update(['is_active' => false, 'updated_at' => now()]);
    }

    private function copy(int $book, ?stdClass $entry, bool $always = false): void
    {
        if ($entry === null || (! $always && $this->newestInEffect($book, (int) $entry->charge_definition_id) !== null)) {
            return;
        }
        DB::table('price_entries')->insert([
            'organisation_id' => $entry->organisation_id, 'price_book_id' => $book, 'charge_definition_id' => $entry->charge_definition_id,
            'unit_price_sen' => $entry->unit_price_sen, 'effective_at' => $entry->effective_at, 'published_by_user_id' => $entry->published_by_user_id,
            'version' => (int) DB::table('price_entries')->where('price_book_id', $book)->where('charge_definition_id', $entry->charge_definition_id)->max('version') + 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @param  array{name: string, price_tier: string, panel_id: int|null}  $new */
    private function book(int $organisation, string $scope, array $new): int
    {
        $id = DB::table('price_books')->where('organisation_id', $organisation)->where('scope_key', $scope)->value('id');
        if ($id !== null) {
            DB::table('price_books')->where('id', $id)->where('is_active', false)->update(['is_active' => true, 'updated_at' => now()]);

            return (int) $id;
        }

        return (int) DB::table('price_books')->insertGetId([...$new, 'public_id' => (string) Str::uuid(), 'organisation_id' => $organisation, 'branch_id' => null,
            'scope_key' => $scope, 'currency' => 'MYR', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function activeBooks(int $organisation): Builder
    {
        return DB::table('price_books')->where('organisation_id', $organisation)->where('is_active', true);
    }

    private function entries(int $book, int $charge): Builder
    {
        return DB::table('price_entries')->where('price_book_id', $book)->where('charge_definition_id', $charge)->orderBy('version');
    }

    /** @param  array<int, int>  $books */
    private function inEffect(array $books): Builder
    {
        return DB::table('price_entries')->whereIn('price_book_id', $books)->where('effective_at', '<=', now()->utc());
    }

    private function newestInEffect(int $book, int $charge): ?stdClass
    {
        return $this->inEffect([$book])->where('charge_definition_id', $charge)->orderByDesc('version')->first();
    }
};
