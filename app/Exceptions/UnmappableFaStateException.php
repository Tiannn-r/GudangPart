<?php

namespace App\Exceptions;

use RuntimeException;

class UnmappableFaStateException extends RuntimeException
{
    /**
     * @param array<string, mixed> $sourceState
     */
    public function __construct(
        public readonly string $reason,
        public readonly array $sourceState = []
    ) {
        parent::__construct($reason);
    }
}
