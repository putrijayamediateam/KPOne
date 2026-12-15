<?php

namespace App\Domain\Visit\Billing\PanelMedicines;

use App\Domain\Clinical\Models\MedicineCatalogueItem;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * PNL-MED-2: one Panel line matched to one of our catalogue medicines, or marked as not a medicine, for every month.
 *
 * @property int $id
 * @property int $organisation_id
 * @property int $panel_id
 * @property string $match_key
 * @property string $panel_name
 * @property string $kind
 * @property int|null $medicine_catalogue_item_id
 * @property int $matched_by_user_id
 * @property int $lock_version
 * @property-read MedicineCatalogueItem|null $medicine
 * @property-read User $matchedBy
 */
#[Guarded(['*'])]
class PanelMedicineMatch extends Model
{
    public const KINDS = ['medicine', 'not_medicine'];

    protected static function booted(): void
    {
        static::deleting(fn (): never => throw new LogicException('Panel medicine matches are kept.'));
    }

    protected function casts(): array
    {
        return ['lock_version' => 'integer', 'medicine_catalogue_item_id' => 'integer'];
    }

    /** @return BelongsTo<MedicineCatalogueItem, $this> */
    public function medicine(): BelongsTo
    {
        return $this->belongsTo(MedicineCatalogueItem::class, 'medicine_catalogue_item_id');
    }

    /** @return BelongsTo<User, $this> */
    public function matchedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'matched_by_user_id');
    }

    /**
     * The key a Panel line is remembered by across months: the Panel's own code, else its name and strength, in lower
     * case with spaces squeezed (AIA's by-diagnosis sheets have no code).
     */
    public static function keyFor(?string $code, string $name, ?string $strength): string
    {
        $squeeze = fn (?string $text): string => mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', (string) $text)));
        $code = $squeeze($code);

        return $code !== '' ? 'code:'.$code : 'name:'.$squeeze($name).'|'.$squeeze($strength);
    }
}
