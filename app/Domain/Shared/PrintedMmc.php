<?php

namespace App\Domain\Shared;

/**
 * The bare MMC registration number for prints that add their own "MMC" label. A stored value such as "MMC 12345" or
 * "MMC No: 12345" must never print the prefix twice. Display only: the stored value never changes.
 */
final class PrintedMmc
{
    public static function bare(?string $stored): string
    {
        $stored = trim((string) $stored);

        return trim((string) preg_replace('/\A(?:MMC\.?\s*(?:No\.?)?\s*:?\s*)+/i', '', $stored)) ?: $stored;
    }
}
