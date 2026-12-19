<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Tests\Support\DatabaseIdentityVerifier;
use Tests\Support\TestLifecycleGuard;

abstract class TestCase extends BaseTestCase
{
    protected function setUpTraits(): array
    {
        $traits = class_uses_recursive(static::class);
        if (TestLifecycleGuard::assertAuthorized(static::class, $traits)) {
            DatabaseIdentityVerifier::verifyRuntimeConnection();
        }

        return parent::setUpTraits();
    }
}
