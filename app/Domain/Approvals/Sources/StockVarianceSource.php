<?php

namespace App\Domain\Approvals\Sources;

/** STK-5: a recounted stock count variance waits for approval (the Stock count page). */
final class StockVarianceSource extends GovernedStockSource
{
    public function key(): string
    {
        return 'stock_variance';
    }

    public function label(): string
    {
        return 'Stock count variances to approve';
    }

    public function route(): string
    {
        return 'inventory.governed-counts';
    }

    protected function kinds(): array
    {
        return ['count'];
    }
}
