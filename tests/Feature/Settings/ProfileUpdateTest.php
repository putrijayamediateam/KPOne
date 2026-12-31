<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProfileUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed()
    {
        $user = $this->grantPermissions(User::factory()->create(), 'profile.view.own');

        $response = $this
            ->actingAs($user)
            ->get(route('profile.edit'));

        $response->assertOk();
    }

    public function test_profile_information_can_be_updated()
    {
        $user = $this->grantPermissions(User::factory()->create(), 'profile.view.own');

        $response = $this
            ->actingAs($user)
            ->patch(route('profile.update'), [
                'name' => 'Test User',
                'email' => 'test@example.com',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('profile.edit'));

        $user->refresh();

        $this->assertSame('Test User', $user->name);
        $this->assertSame('test@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
    }

    public function test_email_verification_status_is_unchanged_when_the_email_address_is_unchanged()
    {
        $user = $this->grantPermissions(User::factory()->create(), 'profile.view.own');

        $response = $this
            ->actingAs($user)
            ->patch(route('profile.update'), [
                'name' => 'Test User',
                'email' => $user->email,
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('profile.edit'));

        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    public function test_staff_cannot_self_delete_their_account()
    {
        $user = $this->grantPermissions(User::factory()->create(), 'profile.view.own');

        $this->actingAs($user)->delete('/settings/profile')->assertMethodNotAllowed();
        $this->assertNotNull($user->fresh());
    }

    /** Owner, 29 Dec 2026: My profile is one page; the old Security and Appearance addresses open it too. */
    public function test_password_and_appearance_are_on_the_profile_page(): void
    {
        $user = $this->grantPermissions(User::factory()->create(), 'profile.view.own');

        foreach (['profile.edit', 'security.edit', 'appearance.edit'] as $name) {
            $this->actingAs($user)->get(route($name))->assertInertia(fn (Assert $page) => $page
                ->component('settings/Profile')->has('passwordRules')->has('roles'));
        }
    }
}
