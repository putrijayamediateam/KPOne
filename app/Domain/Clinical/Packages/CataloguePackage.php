<?php

namespace App\Domain\Clinical\Packages;

use App\Domain\Clinical\Models\DiagnosisPreset;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/** PKG-1 (owner, 14 Dec 2026): a named bundle of catalogue services and medicines; see PACKAGE-DESIGN.md. */
#[Guarded(['*'])]
class CataloguePackage extends Model
{
    protected static function booted(): void
    {
        static::deleting(fn (): never => throw new LogicException('Packages are archived, not deleted.'));
        static::updating(function (self $package): void {
            if ($package->isDirty(['public_id', 'organisation_id', 'created_by_user_id'])) {
                throw new LogicException('Package ownership and public identity are immutable.');
            }
        });
    }

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'lock_version' => 'integer', 'rule_min_age' => 'integer', 'rule_max_age' => 'integer'];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    /** @return HasMany<CataloguePackageItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(CataloguePackageItem::class)->orderBy('position');
    }

    /** @return BelongsToMany<DiagnosisPreset, $this> */
    public function diagnoses(): BelongsToMany
    {
        return $this->belongsToMany(DiagnosisPreset::class, 'catalogue_package_diagnoses')->withTimestamps();
    }
}
