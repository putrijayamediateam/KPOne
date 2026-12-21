<?php

namespace App\Domain\Visit\FollowUps;

use App\Domain\Patient\Models\Patient;
use App\Domain\Visit\Models\Visit;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organisation_id
 * @property int $branch_id
 * @property int $patient_id
 * @property int $visit_id
 * @property int $days
 * @property Carbon $due_on
 * @property string $status
 * @property int $set_by_user_id
 * @property Carbon|null $status_changed_at
 * @property int|null $status_changed_by_user_id
 * @property int $lock_version
 * @property Carbon $created_at
 * @property-read Patient $patient
 * @property-read Visit $visit
 * @property-read User $setBy
 * @property-read User|null $statusChangedBy
 */
#[Guarded(['*'])]
class VisitFollowUp extends Model
{
    public const STATUS_OPEN = 'open';

    public const STATUS_CONTACTED = 'contacted';

    public const STATUS_NO_SHOW = 'no_show';

    /** The doctor's choices, in days. */
    public const DAYS = [3, 7, 30];

    protected function casts(): array
    {
        return ['due_on' => 'date', 'status_changed_at' => 'datetime'];
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    /** @return BelongsTo<Visit, $this> */
    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }

    /** @return BelongsTo<User, $this> */
    public function setBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'set_by_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function statusChangedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'status_changed_by_user_id');
    }
}
