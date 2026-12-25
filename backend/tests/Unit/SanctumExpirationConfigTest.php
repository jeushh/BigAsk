<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;
use Tests\DatabaseIndependentTest;

final class SanctumExpirationConfigTest extends TestCase
{
    use DatabaseIndependentTest;

    #[DataProvider('expirationValues')]
    public function test_sanctum_lifetime_is_bounded_and_invalid_values_fail_closed(string $configured, int $expected): void
    {
        $configPath = dirname(__DIR__, 2).'/config/sanctum.php';
        $script = <<<'PHP'
require getenv('AUTOLOAD_PATH');
\Illuminate\Container\Container::setInstance($container = new \Illuminate\Container\Container);
$container->instance('config', new \Illuminate\Config\Repository(['app' => ['url' => 'http://localhost']]));
function env($key, $default = null) { return $key === 'SANCTUM_EXPIRATION_MINUTES' ? getenv('SANCTUM_EXPIRATION_MINUTES') : $default; }
$config = require getenv('SANCTUM_CONFIG_PATH');
echo $config['expiration'];
PHP;
        $process = new Process([PHP_BINARY, '-r', $script], null, [
            'AUTOLOAD_PATH' => dirname(__DIR__, 2).'/vendor/autoload.php',
            'SANCTUM_CONFIG_PATH' => $configPath,
            'SANCTUM_EXPIRATION_MINUTES' => $configured,
        ]);
        $process->mustRun();

        $this->assertSame((string) $expected, $process->getOutput());
    }

    public static function expirationValues(): iterable
    {
        yield 'seven days' => ['10080', 10080];
        yield 'configured below database ceiling' => ['30', 30];
        yield 'cannot extend database lifetime' => ['20000', 10080];
        yield 'malformed input expires quickly' => ['unlimited', 1];
        yield 'zero expires quickly' => ['0', 1];
    }
}
