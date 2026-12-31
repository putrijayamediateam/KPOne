<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The income tax, EPF and SOCSO numbers the EA form prints (owner, 29 Dec 2026), encrypted like the other details. */
return new class extends Migration
{
    private const COLUMNS = ['tax_number_encrypted', 'epf_number_encrypted', 'socso_number_encrypted'];

    public function up(): void
    {
        Schema::table('hr_personal_details', function (Blueprint $t): void {
            foreach (self::COLUMNS as $column) {
                $t->text($column)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('hr_personal_details', fn (Blueprint $t) => $t->dropColumn(self::COLUMNS));
    }
};
