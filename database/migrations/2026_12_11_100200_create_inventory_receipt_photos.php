<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * STK-62b (owner, 11 Dec 2026): photos of the supplier's delivery order or invoice, taken when receiving against a
 * purchase order. JPG or PNG, 1 byte to 5 MB, at most 10 per receipt, private disk, append-only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_receipt_photos', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('organisation_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('goods_receipt_id')->constrained('inventory_goods_receipts')->restrictOnDelete();
            $table->string('original_name', 200);
            $table->string('mime_type', 20);
            $table->unsignedInteger('size_bytes');
            $table->char('sha256', 64);
            $table->string('storage_path', 300)->unique();
            $table->foreignId('uploaded_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at');
            $table->index(['goods_receipt_id', 'id']);
        });
        DB::unprepared(<<<'SQL'
ALTER TABLE inventory_receipt_photos ADD CONSTRAINT inventory_receipt_photos_shape
 CHECK (mime_type IN ('image/jpeg','image/png') AND size_bytes BETWEEN 1 AND 5242880 AND sha256 ~ '^[0-9a-f]{64}$');
CREATE OR REPLACE FUNCTION guard_inventory_receipt_photos() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
 IF TG_OP <> 'INSERT' THEN RAISE EXCEPTION 'Receipt photos are append-only' USING ERRCODE='P0001'; END IF;
 IF NOT EXISTS (
  SELECT 1 FROM inventory_goods_receipts r JOIN inventory_purchase_orders p ON p.id=r.purchase_order_id
   JOIN inventory_locations l ON l.id=p.destination_location_id
  WHERE r.id=NEW.goods_receipt_id AND r.organisation_id=NEW.organisation_id AND l.branch_id=NEW.branch_id
 ) THEN RAISE EXCEPTION 'Invalid receipt photo scope' USING ERRCODE='23514'; END IF;
 IF (SELECT count(*) FROM inventory_receipt_photos WHERE goods_receipt_id=NEW.goods_receipt_id) >= 10 THEN
  RAISE EXCEPTION 'A receipt holds at most 10 photos' USING ERRCODE='23514';
 END IF;
 RETURN NEW;
END; $$;
CREATE TRIGGER inventory_receipt_photos_insert BEFORE INSERT ON inventory_receipt_photos FOR EACH ROW EXECUTE FUNCTION guard_inventory_receipt_photos();
CREATE TRIGGER inventory_receipt_photos_immutable BEFORE UPDATE OR DELETE OR TRUNCATE ON inventory_receipt_photos FOR EACH STATEMENT EXECUTE FUNCTION guard_inventory_receipt_photos();
SQL);
    }

    public function down(): void
    {
        // Retain receipt photos; they are delivery evidence.
    }
};
