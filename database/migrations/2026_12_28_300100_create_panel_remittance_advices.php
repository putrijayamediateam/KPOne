<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Billing and Panel rebuild, page 8 (owner, 28 Dec 2026): one remittance advice (the Panel's payment advice or
 * statement) kept with a Panel payment. PDF, JPG or PNG, at most 5 MB, on the private disk; once attached it is
 * never changed or deleted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('panel_remittance_advices', function (Blueprint $t): void {
            $t->id();
            $t->uuid('public_id')->unique();
            $t->unsignedBigInteger('organisation_id');
            $t->unsignedBigInteger('branch_id');
            $t->unsignedBigInteger('panel_remittance_id')->unique();
            $t->string('original_name', 255);
            $t->string('mime_type', 32);
            $t->unsignedInteger('size_bytes');
            $t->char('sha256', 64);
            $t->string('storage_path', 255);
            $t->unsignedBigInteger('uploaded_by_user_id');
            $t->timestamps();
            $t->foreign(['panel_remittance_id', 'organisation_id', 'branch_id'], 'panel_remittance_advice_owner_fk')
                ->references(['id', 'organisation_id', 'branch_id'])->on('panel_remittances')->restrictOnDelete();
            $t->foreign(['uploaded_by_user_id', 'organisation_id'], 'panel_remittance_advice_uploader_fk')
                ->references(['id', 'organisation_id'])->on('users')->restrictOnDelete();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE panel_remittance_advices ADD CONSTRAINT panel_remittance_advices_shape CHECK (mime_type IN ('application/pdf','image/jpeg','image/png') AND size_bytes BETWEEN 1 AND 5242880)");
            DB::unprepared('CREATE TRIGGER panel_remittance_advices_immutable BEFORE UPDATE OR DELETE ON panel_remittance_advices FOR EACH ROW EXECUTE FUNCTION kpone_panel_claim_child_immutable();');
        }
    }

    public function down(): void {}
};
