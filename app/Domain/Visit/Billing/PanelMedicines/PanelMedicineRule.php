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

    /**
     * The limits a person reads first, in words (the ordinary, non-chronic quantity is the one the warnings use).
     *
     * @return list<string>
     */
    public function limitsSummary(): array
    {
        $money = fn (?int $sen): string => 'RM '.number_format(((int) $sen) / 100, 2);
        $qty = fn (?string $q): string => str_contains((string) $q, '.') ? rtrim(rtrim((string) $q, '0'), '.') : (string) $q;

        return array_values(array_filter([
            $this->price_limit_sen !== null ? 'Price '.$money($this->price_limit_sen) : null,
            $this->max_quantity !== null ? 'Max qty '.$qty($this->max_quantity) : null,
            $this->qty_ordinary_non_chronic !== null ? 'Qty '.$qty($this->qty_ordinary_non_chronic).' (ordinary, non-chronic)' : null,
            $this->claim_limit_sen !== null ? 'Per claim '.$money($this->claim_limit_sen) : null,
            $this->is_supplement ? 'Supplement' : null,
        ]));
    }
}
