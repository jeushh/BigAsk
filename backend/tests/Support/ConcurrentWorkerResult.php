<?php

namespace Tests\Support;

use RuntimeException;

final class ConcurrentWorkerResult
{
    /** @param list<int> $actual @param list<int> $expected */
    public static function assertExpected(array $actual, array $expected): void
    {
        sort($actual);
        sort($expected);
        if ($actual !== $expected) {
            throw new RuntimeException('Concurrency worker results did not match the expected outcomes.');
        }
    }
}
