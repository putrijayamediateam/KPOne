<?php

namespace App\Domain\Clinical\Packages;

use App\Domain\Clinical\Models\ClinicalServiceCatalogueItem;
use App\Domain\Clinical\Models\MedicineCatalogueItem;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Guarded(['*'])]
class CataloguePackageItem extends Model
{
    /** @return BelongsTo<ClinicalServiceCatalogueItem, $this> */
    public function service(): BelongsTo
    {
        return $this->belongsTo(ClinicalServiceCatalogueItem::class, 'clinical_service_catalogue_item_id');
    }

    /** @return BelongsTo<MedicineCatalogueItem, $this> */
    public function medicine(): BelongsTo
    {
        return $this->belongsTo(MedicineCatalogueItem::class, 'medicine_catalogue_item_id');
    }
}
