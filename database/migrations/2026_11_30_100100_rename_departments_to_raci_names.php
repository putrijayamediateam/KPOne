<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * RACI names (owner decision, 30 Nov 2026): the clinic's Business Process Architecture names replace the earlier department
 * names. Rows are matched by code and the codes never change, so nothing that points at a department breaks. Five new
 * departments are added. Labels only: no permission, role or access rule reads a department name.
 */
return new class extends Migration
{
    /** code => new name for the rows that already exist. */
    private const RENAMES = [
        'CLINICAL' => 'Clinical Service Delivery',
        'PANEL' => 'Panel Management',
        'FINANCE' => 'Finance & Accounts',
        'MARKETING' => 'Media',
        'TECHNOLOGY' => 'IT & Digital',
        'HR_MANAGEMENT' => 'Human Capital',
    ];

    /** code => name for the new departments (added when missing). */
    private const ADDED = [
        'PATIENT_ACCESS_FRONT_OFFICE' => 'Patient Access & Front Office',
        'PATIENT_EXPERIENCE' => 'Patient Experience',
        'PROCUREMENT_INVENTORY' => 'Procurement & Inventory',
        'COMPLIANCE_QUALITY' => 'Compliance & Quality',
        'FACILITIES_ASSET_MANAGEMENT' => 'Facilities & Asset Management',
    ];

    public function up(): void
    {
        $now = now();
        foreach (DB::table('organisations')->pluck('id') as $organisationId) {
            foreach (self::RENAMES as $code => $name) {
                DB::table('departments')
                    ->where('organisation_id', $organisationId)
                    ->where('code', $code)
                    ->update(['name' => $name, 'updated_at' => $now]);
            }
            foreach (self::ADDED as $code => $name) {
                $exists = DB::table('departments')->where('organisation_id', $organisationId)->where('code', $code)->exists();
                if (! $exists) {
                    DB::table('departments')->insert([
                        'organisation_id' => $organisationId,
                        'code' => $code,
                        'name' => $name,
                        'is_active' => true,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        }
    }

    public function down(): void {}
};
