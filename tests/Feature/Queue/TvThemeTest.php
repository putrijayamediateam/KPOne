<?php

namespace Tests\Feature\Queue;

use App\Domain\Queue\Display\QueueDisplayAdministrationService;
use App\Domain\Queue\Display\QueueDisplayFeedService;
use App\Domain\Queue\Display\TvThemeCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/** TV themes (owner, 23 Dec 2026): a festival theme per branch, automatic by date or chosen. Synthetic accounts only. */
class TvThemeTest extends QueueTestCase
{
    public function test_automatic_follows_the_festival_seasons(): void
    {
        $on = fn (string $date): string => TvThemeCalendar::resolve('auto', CarbonImmutable::parse($date));

        $this->assertSame('christmas', $on('2026-12-23'));
        $this->assertSame('normal', $on('2026-12-27'));
        $this->assertSame('cny', $on('2027-01-30'));
        $this->assertSame('cny', $on('2027-02-20'));
        $this->assertSame('raya', $on('2027-03-10'));
        $this->assertSame('raya', $on('2027-04-07'));
        $this->assertSame('merdeka', $on('2027-08-31'));
        $this->assertSame('merdeka', $on('2027-09-16'));
        $this->assertSame('deepavali', $on('2027-10-29'));
        $this->assertSame('normal', $on('2027-06-15'));
        $this->assertSame('raya', TvThemeCalendar::resolve('raya', CarbonImmutable::parse('2027-06-15')));
    }

    public function test_a_chosen_theme_is_saved_audited_and_sent_to_the_tv(): void
    {
        $supervisor = $this->actor('ca_supervisor');
        app(QueueDisplayAdministrationService::class)->updateSettings($supervisor, $this->branch, [
            'ticker_text' => null, 'youtube_url' => null, 'poster_seconds' => 10, 'call_display_mode' => 'number',
            'tv_theme' => 'deepavali', 'lock_version' => 0,
        ]);

        $settings = app(QueueDisplayFeedService::class)->settings($this->branch);
        $this->assertSame('deepavali', $settings['theme']);
        $this->assertSame('deepavali', $settings['activeTheme']);
        $this->assertContains($settings['autoTheme'], TvThemeCalendar::THEMES);
        $this->assertDatabaseHas('audit_logs', ['event' => 'queue_display.settings.updated']);
    }

    public function test_an_unknown_theme_is_refused(): void
    {
        $supervisor = $this->actor('ca_supervisor');
        $this->expectException(ValidationException::class);
        app(QueueDisplayAdministrationService::class)->updateSettings($supervisor, $this->branch, [
            'ticker_text' => null, 'youtube_url' => null, 'poster_seconds' => 10, 'call_display_mode' => 'number',
            'tv_theme' => 'halloween', 'lock_version' => 0,
        ]);
    }
}
