<?php

namespace Tests\Unit;

use App\Domain\Shared\PrintedMmc;
use PHPUnit\Framework\TestCase;

class PrintedMmcTest extends TestCase
{
    public function test_a_stored_prefix_is_never_printed_twice(): void
    {
        foreach (['12345', 'MMC 12345', 'mmc12345', 'MMC No: 12345', 'MMC No. 12345', 'MMC: 12345', ' MMC MMC 12345 '] as $stored) {
            $this->assertSame('12345', PrintedMmc::bare($stored), $stored);
        }
        $this->assertSame('MMC', PrintedMmc::bare('MMC'), 'A value that is only the prefix is left as stored.');
        $this->assertSame('', PrintedMmc::bare(null));
    }
}
