<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PKG-1 (owner, 14 Dec 2026; docs/teams/catalogue-settings/PACKAGE-DESIGN.md): a package is a named bundle of catalogue
 * services and medicines, with the rules that decide when the doctor is shown it. Its price comes in PKG-2.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catalogue_packages', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('organisation_id')->constrained()->restrictOnDelete();
            $table->string('code', 32);
            $table->string('display_name', 120);
            $table->string('doctor_note', 500)->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('rule_min_age')->nullable();
            $table->unsignedSmallInteger('rule_max_age')->nullable();
            $table->string('rule_sex', 8)->nullable();
            $table->decimal('rule_min_bmi', 4, 1)->nullable();
            $table->decimal('rule_max_bmi', 4, 1)->nullable();
            $table->unsignedInteger('lock_version')->default(1);
            $table->foreignId('created_by_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('updated_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['organisation_id', 'is_active']);
        });
        DB::statement('CREATE UNIQUE INDEX catalogue_packages_org_code_unique ON catalogue_packages (organisation_id, LOWER(code))');
        DB::statement("ALTER TABLE catalogue_packages ADD CONSTRAINT catalogue_packages_rules_check CHECK (
            (rule_sex IS NULL OR rule_sex IN ('female','male'))
            AND (rule_max_age IS NULL OR rule_max_age <= 130)
            AND (rule_min_age IS NULL OR rule_max_age IS NULL OR rule_min_age <= rule_max_age)
            AND (rule_min_bmi IS NULL OR rule_min_bmi BETWEEN 10 AND 80)
            AND (rule_max_bmi IS NULL OR rule_max_bmi BETWEEN 10 AND 80)
            AND (rule_min_bmi IS NULL OR rule_max_bmi IS NULL OR rule_min_bmi <= rule_max_bmi)
            AND lock_version > 0)");

        Schema::create('catalogue_package_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('catalogue_package_id')->constrained()->restrictOnDelete();
            $table->foreignId('clinical_service_catalogue_item_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('medicine_catalogue_item_id')->nullable()->constrained()->restrictOnDelete();
            $table->decimal('quantity', 12, 3);
            $table->unsignedSmallInteger('position');
            $table->timestamps();
            $table->unique(['catalogue_package_id', 'clinical_service_catalogue_item_id']);
            $table->unique(['catalogue_package_id', 'medicine_catalogue_item_id']);
        });
        DB::statement('ALTER TABLE catalogue_package_items ADD CONSTRAINT catalogue_package_items_one_item_check CHECK (
            ((clinical_service_catalogue_item_id IS NULL) <> (medicine_catalogue_item_id IS NULL)) AND quantity > 0)');

        Schema::create('catalogue_package_diagnoses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('catalogue_package_id')->constrained()->restrictOnDelete();
            $table->foreignId('diagnosis_preset_id')->constrained()->restrictOnDelete();
            $table->timestamps();
            $table->unique(['catalogue_package_id', 'diagnosis_preset_id']);
        });

        Schema::create('catalogue_package_commands', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->restrictOnDelete();
            $table->uuid('idempotency_key');
            $table->string('payload_hash', 64);
            $table->foreignId('catalogue_package_id')->nullable()->constrained()->restrictOnDelete();
            $table->timestamp('created_at');
            $table->unique(['organisation_id', 'idempotency_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catalogue_package_commands');
        Schema::dropIfExists('catalogue_package_diagnoses');
        Schema::dropIfExists('catalogue_package_items');
        Schema::dropIfExists('catalogue_packages');
    }
};
