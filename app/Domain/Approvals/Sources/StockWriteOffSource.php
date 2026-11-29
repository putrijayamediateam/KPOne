<?php

namespace App\Domain\Approvals\Sources;

/** STK-5: a write-off or a reversal of one waits for approval (the Write-off page). */
final class StockWriteOffSource extends GovernedStockSource
{
    public function key(): string
    {
        return 'stock_writeoff';
    }

    public function label(): string
    {
        return 'Stock write-offs to approve';
    }

    public function route(): string
    {
        return 'inventory.governed-writeoffs';
    }

    protected function kinds(): array
    {
        return ['writeoff', 'reversal'];
    }
}
