<?php

namespace Tests\Feature;

use App\Domain\Organisation\Models\Department;
use Database\Seeders\KPOneReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** RACI names (owner, 30 Nov 2026): the codes stay, the names are the clinic's Business Process Architecture names. */
final class RaciDepartmentNamesTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_reference_seeder_uses_the_raci_names_under_the_unchanged_codes(): void
    {
        $this->seed(KPOneReferenceSeeder::class);
        $this->seed(KPOneReferenceSeeder::class);

        $names = Department::query()->pluck('name', 'code')->all();

        $this->assertSame('Clinical Service Delivery', $names['CLINICAL']);
        $this->assertSame('Panel Management', $names['PANEL']);
        $this->assertSame('Finance & Accounts', $names['FINANCE']);
        $this->assertSame('Media', $names['MARKETING']);
        $this->assertSame('IT & Digital', $names['TECHNOLOGY']);
        $this->assertSame('Human Capital', $names['HR_MANAGEMENT']);
        $this->assertSame('Clinic Operations', $names['CLINIC_OPERATIONS']);
        $this->assertSame('Leadership', $names['LEADERSHIP']);
        $this->assertSame('Business Development', $names['BUSINESS_DEVELOPMENT']);
        $this->assertSame('Patient Access & Front Office', $names['PATIENT_ACCESS_FRONT_OFFICE']);
        $this->assertSame('Facilities & Asset Management', $names['FACILITIES_ASSET_MANAGEMENT']);
        $this->assertCount(14, $names, 'a second seed run adds no duplicate department');
    }
}
