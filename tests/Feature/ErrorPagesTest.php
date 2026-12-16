<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * UI-P1-4 (audit E-01): one KPJaya error page for 403, 404, 419, 500 and 503, each with a way back to My day.
 */
class ErrorPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_unknown_address_shows_the_kpone_not_found_page(): void
    {
        $this->get('/ui-p1-4-no-such-page')
            ->assertNotFound()
            ->assertSee('Page not found — KPJaya', false)
            ->assertSee('The page may have moved, or the link is out of date.')
            ->assertSee('href="/my-day"', false)
            ->assertSee('Back to My day');
    }

    public function test_every_error_page_has_its_code_title_and_the_way_back(): void
    {
        foreach ([
            '403' => 'You do not have access to this page',
            '404' => 'Page not found',
            '419' => 'This page expired',
            '500' => 'Something went wrong',
            '503' => 'KPJaya is being updated',
        ] as $code => $title) {
            $html = view("errors.$code")->render();

            $this->assertStringContainsString("<title>$title — KPJaya</title>", $html, $code);
            $this->assertStringContainsString("<p class=\"code\">$code</p>", $html, $code);
            $this->assertStringContainsString('<a class="back" href="/my-day">Back to My day</a>', $html, $code);
        }
    }
}
