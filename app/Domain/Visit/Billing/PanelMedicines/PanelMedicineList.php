<?php

namespace App\Domain\Visit\Billing\PanelMedicines;

use App\Domain\Visit\Models\Panel;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * PNL-MED-1: one Panel's medicine list for a month. Draft, then waiting for approval, then approved (from an effective
 * date) or rejected; a draft may be discarded. Never deleted; PostgreSQL enforces the same (panel_medicine_lists_guard).
 *
 * @property int $id
 * @property string $public_id
 * @property int $organisation_id
 * @property int $panel_id
 * @property CarbonImmutable $list_month
 * @property string $status
 * @property CarbonImmutable|null $effective_from
 * @property int $created_by_user_id
 * @property int|null $submitted_by_user_id
 * @property CarbonImmutable|null $submitted_at
 * @property int|null $decided_by_user_id
 * @property CarbonImmutable|null $decided_at
 * @property string|null $decision_note
 * @property string $idempotency_key
 * @property string $payload_hash
 * @property int $lock_version
 * @property-read Panel $panel
 * @property-read User $creator
 * @property-read User|null $submitter
 * @property-read User|null $decider
 */
#[Guarded(['*'])]
class PanelMedicineList extends Model
{
    public const STATUSES = ['draft' => 'Draft', 'waiting' => 'Waiting for approval', 'approved' => 'Approved', 'rejected' => 'Rejected', 'discarded' => 'Discarded'];

    protected static function booted(): void
    {
        static::deleting(fn (): never => throw new LogicException('Panel medicine lists are kept.'));
    }

    protected function casts(): array
    {
        return [
            'list_month' => 'immutable_date',
            'effective_from' => 'immutable_date',
            'submitted_at' => 'immutable_datetime',
            'decided_at' => 'immutable_datetime',
            'decision_note' => 'encrypted',
            'lock_version' => 'integer',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    /** @return BelongsTo<Panel, $this> */
    public function panel(): BelongsTo
    {
        return $this->belongsTo(Panel::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by_user_id');
    }

    /** @return HasMany<PanelMedicineListSheet, $this> */
    public function sheets(): HasMany
    {
        return $this->hasMany(PanelMedicineListSheet::class);
    }

    /** @return HasMany<PanelMedicineRule, $this> */
    public function rules(): HasMany
    {
        return $this->hasMany(PanelMedicineRule::class);
    }
}
