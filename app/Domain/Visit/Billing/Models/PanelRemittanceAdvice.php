<?php

namespace App\Domain\Visit\Billing\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * The Panel's remittance advice kept with one Panel payment. Append-only.
 *
 * @property int $id
 * @property string $public_id
 * @property int $organisation_id
 * @property int $branch_id
 * @property int $panel_remittance_id
 * @property string $original_name
 * @property string $mime_type
 * @property int $size_bytes
 * @property string $sha256
 * @property string $storage_path
 * @property int $uploaded_by_user_id
 * @property CarbonImmutable|null $created_at
 */
#[Guarded(['*'])]
class PanelRemittanceAdvice extends Model
{
    protected $table = 'panel_remittance_advices';

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Remittance advice is immutable.'));
        static::deleting(fn (): never => throw new LogicException('Remittance advice is retained.'));
    }

    protected function casts(): array
    {
        return ['size_bytes' => 'integer', 'created_at' => 'immutable_datetime'];
    }
}
