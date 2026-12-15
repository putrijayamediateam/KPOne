<?php

namespace App\Domain\Visit\Billing\PanelMedicines;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Model;

/**
 * PNL-MED-1: one line of a Panel's medicine list (one sheet row), with the limits read from it. The warnings that use
 * these limits are PNL-MED-3.
 *
 * @property int $id
 * @property int $panel_medicine_list_id
 * @property string $sheet
 * @property string $row_key
 * @property int $line
 * @property string|null $panel_code
 * @property string $name
 * @property string|null $generic_name
 * @property string|null $strength
 * @property string|null $unit
 * @property string|null $diagnosis
 * @property string|null $diagnosis_code
 * @property int|null $price_limit_sen
 * @property string|null $max_quantity
 * @property string|null $qty_ordinary_chronic
 * @property string|null $qty_ordinary_non_chronic
 * @property string|null $qty_vip_chronic
 * @property string|null $qty_vip_non_chronic
 * @property int|null $claim_limit_sen
 * @property bool $is_supplement
 * @property array<string, string> $details
 */
#[Guarded(['*'])]
class PanelMedicineRule extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'line' => 'integer',
            'price_limit_sen' => 'integer',
            'claim_limit_sen' => 'integer',
            'is_supplement' => 'boolean',
            'details' => 'array',
        ];
    }
}
