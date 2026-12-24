<?php

namespace Tests\Support;

use RuntimeException;
use Throwable;

/** Carries a safe phase identifier while retaining failure context internally. */
final class GuardedMigrationFailure extends RuntimeException
{
    public function __construct(public readonly string $phase, Throwable $previous)
    {
        parent::__construct('Guarded test migration operation failed.', 0, $previous);
    }
}
