<?php

namespace App\Domain\Agents\Chat;

use RuntimeException;

/**
 * The model could not answer (no key, timeout, error status, unreadable body). Never carries a key or the prompt. `unreachable` is
 * true when the computer running the model could not be reached at all (for example the local model's laptop is off).
 */
final class ChatProviderFailed extends RuntimeException
{
    public function __construct(string $message = '', public readonly bool $unreachable = false)
    {
        parent::__construct($message);
    }
}
