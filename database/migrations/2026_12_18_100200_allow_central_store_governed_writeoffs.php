<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Inventory build, slice 6 (owner decision, 17 Dec 2026, 5.30pm: "Store Admin may do Stock adjustment at the Central
 * store only; write-offs still need another person's approval"). A new permission, `inventory.central_adjust.organisation`
 * (Store Admin), proposes a governed write-off or reversal on Central store stock only. The case is filed under the branch
 * the person works from, and a different approver at that branch still decides it. `guard_governed_stock_case` starts from
 * the STK-61 body and gains only the Central store balance (location with no branch); down() restores the STK-61 body
 * word for word and refuses while a Central store case exists.
 */
return new class extends Migration
{
    private const PERMISSION = 'inventory.central_adjust.organisation';

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::query()->firstOrCreate(['name' => self::PERMISSION, 'guard_name' => 'web']);
        $role = Role::query()->where('name', 'store_admin')->where('guard_name', 'web')->first();
        if ($role === null) {
            Log::warning('Slice 6 permission migration: role store_admin is missing; skipped.');
        } elseif (! $role->hasPermissionTo(self::PERMISSION)) {
            $role->givePermissionTo(self::PERMISSION);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION guard_governed_stock_case() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
 IF TG_OP<>'INSERT' THEN RAISE EXCEPTION 'Governed stock cases are append-only' USING ERRCODE='P0001'; END IF;
 -- Slice 6 (owner, 17 Dec 2026): a Central store balance (no branch) may be filed under the branch the store works from.
 IF NOT EXISTS (SELECT 1 FROM inventory_stock_balances b JOIN inventory_locations l ON l.id=b.inventory_location_id AND l.organisation_id=b.organisation_id JOIN inventory_batches batch ON batch.id=b.inventory_batch_id AND batch.organisation_id=b.organisation_id JOIN inventory_skus s ON s.id=b.inventory_sku_id AND s.organisation_id=b.organisation_id JOIN users u ON u.id=NEW.proposer_user_id AND u.organisation_id=b.organisation_id WHERE b.id=NEW.balance_id AND b.organisation_id=NEW.organisation_id AND b.inventory_location_id=NEW.inventory_location_id AND b.inventory_batch_id=NEW.inventory_batch_id AND b.inventory_sku_id=NEW.inventory_sku_id AND batch.inventory_sku_id=s.id AND s.stock_unit=NEW.base_unit AND (l.branch_id=NEW.branch_id OR l.branch_id IS NULL) AND b.quantity=NEW.expected_quantity AND b.lock_version=NEW.expected_balance_version) THEN RAISE EXCEPTION 'Invalid governed stock snapshot' USING ERRCODE='23514'; END IF;
 IF NEW.reverses_case_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM inventory_governed_cases c JOIN inventory_governed_actions a ON a.case_id=c.id AND a.action='approved' WHERE c.id=NEW.reverses_case_id AND c.organisation_id=NEW.organisation_id AND c.branch_id=NEW.branch_id AND c.balance_id=NEW.balance_id AND c.kind<>'reversal' AND a.quantity=NEW.quantity) THEN RAISE EXCEPTION 'Invalid reversal reference' USING ERRCODE='23514'; END IF;
 -- STK-61: one live reversal per original; a returned reversal no longer counts. The original's row lock serialises
 -- two proposals for it (the unique key this replaces did that before).
 IF NEW.reverses_case_id IS NOT NULL THEN
  PERFORM 1 FROM inventory_governed_cases WHERE id=NEW.reverses_case_id FOR UPDATE;
  IF EXISTS (SELECT 1 FROM inventory_governed_cases r WHERE r.reverses_case_id=NEW.reverses_case_id AND NOT EXISTS (SELECT 1 FROM inventory_governed_actions a WHERE a.case_id=r.id AND a.action='returned')) THEN RAISE EXCEPTION 'Only one reversal proposal may reference an approved original' USING ERRCODE='23505'; END IF;
 END IF;
 RETURN NEW;
END; $$;
SQL);
    }

    public function down(): void
    {
        $central = DB::table('inventory_governed_cases as c')->join('inventory_locations as l', 'l.id', '=', 'c.inventory_location_id')->whereNull('l.branch_id')->exists();
        if ($central) {
            throw new RuntimeException('Central store governed cases exist; this migration cannot be rolled back without losing them.');
        }

        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION guard_governed_stock_case() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
 IF TG_OP<>'INSERT' THEN RAISE EXCEPTION 'Governed stock cases are append-only' USING ERRCODE='P0001'; END IF;
 IF NOT EXISTS (SELECT 1 FROM inventory_stock_balances b JOIN inventory_locations l ON l.id=b.inventory_location_id AND l.organisation_id=b.organisation_id JOIN inventory_batches batch ON batch.id=b.inventory_batch_id AND batch.organisation_id=b.organisation_id JOIN inventory_skus s ON s.id=b.inventory_sku_id AND s.organisation_id=b.organisation_id JOIN users u ON u.id=NEW.proposer_user_id AND u.organisation_id=b.organisation_id WHERE b.id=NEW.balance_id AND b.organisation_id=NEW.organisation_id AND b.inventory_location_id=NEW.inventory_location_id AND b.inventory_batch_id=NEW.inventory_batch_id AND b.inventory_sku_id=NEW.inventory_sku_id AND batch.inventory_sku_id=s.id AND s.stock_unit=NEW.base_unit AND l.branch_id=NEW.branch_id AND b.quantity=NEW.expected_quantity AND b.lock_version=NEW.expected_balance_version) THEN RAISE EXCEPTION 'Invalid governed stock snapshot' USING ERRCODE='23514'; END IF;
 IF NEW.reverses_case_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM inventory_governed_cases c JOIN inventory_governed_actions a ON a.case_id=c.id AND a.action='approved' WHERE c.id=NEW.reverses_case_id AND c.organisation_id=NEW.organisation_id AND c.branch_id=NEW.branch_id AND c.balance_id=NEW.balance_id AND c.kind<>'reversal' AND a.quantity=NEW.quantity) THEN RAISE EXCEPTION 'Invalid reversal reference' USING ERRCODE='23514'; END IF;
 -- STK-61: one live reversal per original; a returned reversal no longer counts. The original's row lock serialises
 -- two proposals for it (the unique key this replaces did that before).
 IF NEW.reverses_case_id IS NOT NULL THEN
  PERFORM 1 FROM inventory_governed_cases WHERE id=NEW.reverses_case_id FOR UPDATE;
  IF EXISTS (SELECT 1 FROM inventory_governed_cases r WHERE r.reverses_case_id=NEW.reverses_case_id AND NOT EXISTS (SELECT 1 FROM inventory_governed_actions a WHERE a.case_id=r.id AND a.action='returned')) THEN RAISE EXCEPTION 'Only one reversal proposal may reference an approved original' USING ERRCODE='23505'; END IF;
 END IF;
 RETURN NEW;
END; $$;
SQL);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Role::query()->where('name', 'store_admin')->where('guard_name', 'web')->first()?->revokePermissionTo(self::PERMISSION);
        Permission::query()->where('name', self::PERMISSION)->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
