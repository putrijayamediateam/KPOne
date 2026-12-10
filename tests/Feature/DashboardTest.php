<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page()
    {
        $response = $this->get(route('dashboard'));
        $response->assertRedirect(route('login'));
    }

    public function test_the_old_dashboard_address_sends_someone_without_clinic_management_pages_home()
    {
        // Page review (owner, 8 Dec 2026): the old Clinic Management copy (Dashboard.vue) was removed; /dashboard only redirects.
        $user = $this->grantPermissions(User::factory()->create(), 'dashboard.view.own');
        $this->actingAs($user);

        $this->get(route('dashboard'))->assertRedirectToRoute('my-day');
    }
}
