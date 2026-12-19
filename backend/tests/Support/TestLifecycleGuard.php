<?php

namespace Tests\Support;

use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\DatabaseIndependentTest;
use Tests\RequiresRuntimeDatabase;

final class TestLifecycleGuard
{
    /** @param array<class-string, mixed> $traits */
    public static function assertAuthorized(string $testClass, array $traits): bool
    {
        foreach ([RefreshDatabase::class, DatabaseMigrations::class, DatabaseTruncation::class] as $prohibited) {
            if (isset($traits[$prohibited])) {
                throw new RuntimeException('Automatic database lifecycle traits are prohibited in RiceFlow tests.');
            }
        }

        $requiresDatabase = isset($traits[DatabaseTransactions::class]) || isset($traits[RequiresRuntimeDatabase::class]);
        $isRuntimeGuarded = isset($traits[RequiresRuntimeDatabase::class]);
        $isIndependent = isset($traits[DatabaseIndependentTest::class]);

        if ($requiresDatabase && ! $isRuntimeGuarded) {
            throw new RuntimeException('Database-dependent tests must declare RequiresRuntimeDatabase.');
        }
        if (str_starts_with($testClass, 'Tests\\Feature\\') && ! $requiresDatabase && ! $isIndependent) {
            throw new RuntimeException('Feature tests must explicitly declare their database lifecycle.');
        }

        return $isRuntimeGuarded;
    }
}
