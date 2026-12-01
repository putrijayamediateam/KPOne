<?php

namespace App\Domain\Access;

use App\Models\User;

final class WorkspaceLandingService
{
    public function routeName(User $actor): string
    {
        if ($actor->hasRole(PermissionCatalogue::QUEUE_DISPLAY_ROLE) && $actor->can('queue.display.branch')) {
            return 'queue-display.screen';
        }

        // Owner, 1 Dec 2026: every other signed-in person lands on My home (My day), as in the demo; the doctor's queue, the
        // Registration board and a locum's shifts are one link away. My day refuses only the TV account (MyDayController).
        return 'my-day';
    }

    public function path(User $actor): string
    {
        return route($this->routeName($actor), absolute: false);
    }

    public function canEnterClinic(User $actor): bool
    {
        return $actor->can('visits.view.branch')
            || $actor->can('queue.view.own')
            || $actor->can('queue.view.branch');
    }
}
