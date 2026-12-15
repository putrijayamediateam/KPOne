<?php

namespace App\Domain\Visit\Billing\PanelMedicines;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * PNL-MED-1: one uploaded sheet (CSV) of a Panel medicine list: its file name, checksum and line count.
 *
 * @property int $id
 * @property int $panel_medicine_list_id
 * @property string $sheet
 * @property string $file_name
 * @property string $checksum
 * @property int $row_count
 * @property int $uploaded_by_user_id
 * @property CarbonImmutable $uploaded_at
 * @property-read User $uploader
 */
#[Guarded(['*'])]
class PanelMedicineListSheet extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['uploaded_at' => 'immutable_datetime', 'row_count' => 'integer'];
    }

    /** @return BelongsTo<User, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by_user_id');
    }
}
