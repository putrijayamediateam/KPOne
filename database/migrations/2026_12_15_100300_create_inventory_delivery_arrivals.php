<?php

// Inventory rebuild, Menu 4 (owner pick C, 15 Dec 2026): the staff delivery check. A CA, Medical Assistant, CA
// Supervisor or Store Admin notes that a delivery for an approved order has arrived (boxes and an optional note) before
// someone with receiving rights receives it. It never moves stock. Append only. Additive grant with a no-op rollback.
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private const PERMISSION = 'inventory.deliveries.record.branch';

    private const HOLDERS = ['ca', 'medical_assistant', 'ca_supervisor', 'store_admin'];

    public function up(): void
    {
        Schema::create('inventory_delivery_arrivals', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('organisation_id')->constrained('organisations')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('purchase_order_id')->constrained('inventory_purchase_orders')->restrictOnDelete();
            $table->unsignedSmallInteger('boxes');
            $table->string('note', 200)->nullable();
            $table->foreignId('recorded_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestampTz('recorded_at');
            $table->uuid('idempotency_key');
            $table->unique(['organisation_id', 'recorded_by_user_id', 'idempotency_key'], 'delivery_arrivals_idempotency');
            $table->index(['purchase_order_id', 'recorded_at']);
            $table->index(['branch_id', 'recorded_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE inventory_delivery_arrivals ADD CONSTRAINT delivery_arrivals_shape CHECK (boxes BETWEEN 1 AND 999 AND (note IS NULL OR length(btrim(note)) BETWEEN 1 AND 200))');
            DB::statement(<<<'SQL'
                CREATE OR REPLACE FUNCTION kpone_delivery_arrivals_append_only() RETURNS trigger LANGUAGE plpgsql AS $$
                BEGIN
                    RAISE EXCEPTION 'Delivery arrival notes are append only.';
                END;
                $$
            SQL);
            DB::statement('CREATE TRIGGER delivery_arrivals_append_only BEFORE UPDATE OR DELETE ON inventory_delivery_arrivals FOR EACH ROW EXECUTE FUNCTION kpone_delivery_arrivals_append_only()');
        }

        $permission = Permission::firstOrCreate(['name' => self::PERMISSION, 'guard_name' => 'web']);
        foreach (self::HOLDERS as $holder) {
            Role::query()->where('name', $holder)->where('guard_name', 'web')->first()?->givePermissionTo($permission);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_delivery_arrivals');
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP FUNCTION IF EXISTS kpone_delivery_arrivals_append_only()');
        }
        // Intentionally preserve the additive permission grant on rollback, as earlier inventory grants.
    }
};
