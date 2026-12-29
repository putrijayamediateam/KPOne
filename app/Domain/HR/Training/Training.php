<?php

namespace App\Domain\HR\Training;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One course.
 *
 * @property int $id
 * @property string $public_id
 * @property int $organisation_id
 * @property string $title
 * @property string $type
 * @property string $provider
 * @property CarbonImmutable $held_on
 * @property string $hours
 * @property int $cost_sen
 * @property bool $hrd_claimable
 * @property CarbonImmutable|null $cancelled_at
 * @property int $lock_version
 */
#[Guarded(['*'])]
class Training extends Model
{
    protected $table = 'hr_trainings';

    protected function casts(): array
    {
        return ['held_on' => 'immutable_date', 'cost_sen' => 'integer', 'hrd_claimable' => 'boolean', 'cancelled_at' => 'immutable_datetime', 'lock_version' => 'integer'];
    }

    /** @return HasMany<TrainingParticipant, $this> everyone still on the course */
    public function participants(): HasMany
    {
        return $this->hasMany(TrainingParticipant::class, 'training_id')->where('status', '<>', 'removed')->orderBy('id');
    }
}
