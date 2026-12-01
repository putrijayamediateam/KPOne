<?php

namespace Tests\Feature\Queue;

use App\Domain\Organisation\Models\Branch;
use App\Domain\Queue\Display\QueueDisplayAdministrationService;
use App\Domain\Queue\Display\QueueDisplayFeedService;
use App\Domain\Queue\Display\QueueDisplaySavedService;
use App\Domain\Queue\Models\BranchDisplaySetting;
use App\Models\User;
use Carbon\CarbonImmutable;

/** CL3-QUEUE: "saved by / saved at" on the TV settings page. Synthetic accounts only. */
class QueueDisplaySavedTest extends QueueTestCase
{
    private function save(User $by, ?int $version = 0): void
    {
        app(QueueDisplayAdministrationService::class)->updateSettings($by, $this->branch, [
            'ticker_text' => null, 'youtube_url' => null, 'poster_seconds' => 10, 'call_display_mode' => 'number', 'lock_version' => $version ?? 0,
        ]);
    }

    public function test_a_branch_with_no_saved_settings_shows_nothing(): void
    {
        $supervisor = $this->actor('ca_supervisor');

        $this->assertSame(
            ['savedAt' => null, 'savedBy' => null],
            app(QueueDisplaySavedService::class)->forBranch($supervisor, $this->branch),
        );
    }

    public function test_the_saver_reads_you_and_the_time_is_in_the_branch_time_zone(): void
    {
        $supervisor = $this->actor('ca_supervisor');
        // Today at 05:07 UTC is 13:07 in Kuala Lumpur (UTC+8, no daylight saving). A fixed past date broke once the
        // actor's branch assignment (effective from today) started after it (CLOCK-5).
        $now = CarbonImmutable::now('UTC')->setTime(5, 7);
        CarbonImmutable::setTestNow($now);
        $this->save($supervisor);
        $this->assertSame('Asia/Kuala_Lumpur', $this->branch->timezone);

        $result = app(QueueDisplaySavedService::class)->forBranch($supervisor, $this->branch);

        $this->assertSame('You', $result['savedBy']);
        $this->assertSame($now->setTimezone('Asia/Kuala_Lumpur')->format('j M Y').', 1:07 PM', $result['savedAt']);
        CarbonImmutable::setTestNow();
    }

    public function test_the_name_shows_only_when_the_viewer_may_already_see_that_person(): void
    {
        $supervisor = $this->actor('ca_supervisor');
        $this->save($supervisor);
        $service = app(QueueDisplaySavedService::class);

        // The Director sees staff across the organisation: the name.
        $this->assertSame($supervisor->name, $service->forBranch($this->actor('director'), $this->branch)['savedBy']);
        // A same-branch colleague who may see this person in the staff directory (staff.view.branch) gets the name too.
        $this->assertSame($supervisor->name, $service->forBranch($this->actor('ca'), $this->branch)['savedBy']);
        // A role with no staff directory access (the TV account) never learns the name.
        $this->assertSame('Staff member', $service->forBranch($this->actor('queue_display'), $this->branch)['savedBy']);
    }

    public function test_the_settings_page_sends_it_and_the_tv_feed_never_does(): void
    {
        $supervisor = $this->actor('ca_supervisor');
        $this->save($supervisor);
        $this->actingAs($supervisor);

        $this->get(route('queue-display.settings'))->assertOk()
            ->assertInertia(fn ($page) => $page->component('QueueDisplay/Settings')
                ->where('settingsSaved.savedBy', 'You')
                ->has('settingsSaved.savedAt'));

        $feed = json_encode(app(QueueDisplayFeedService::class)->settings($this->branch), JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('savedBy', $feed);
        $this->assertStringNotContainsString($supervisor->name, $feed);
        $this->assertSame(1, BranchDisplaySetting::query()->where('branch_id', $this->branch->id)->count());
    }

    public function test_another_branchs_save_is_not_shown(): void
    {
        $supervisor = $this->actor('ca_supervisor');
        $this->save($supervisor);
        $other = Branch::query()
            ->where('organisation_id', $this->organisation->id)->whereKeyNot($this->branch->id)->firstOrFail();

        $this->assertSame(
            ['savedAt' => null, 'savedBy' => null],
            app(QueueDisplaySavedService::class)->forBranch($this->actor('director'), $other),
        );
    }
}
