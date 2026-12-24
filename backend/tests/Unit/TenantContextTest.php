<?php

namespace Tests\Unit;

use App\Models\User;
use App\Services\TenantContext;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class TenantContextTest extends TestCase
{
    public function test_context_is_signed_and_bound_to_current_transaction_identity(): void
    {
        $key = str_repeat('ab', 32);
        config([
            'tenant-context.key_id' => 'test-key-1',
            'tenant-context.signing_key' => $key,
            'tenant-context.audience' => 'fictional-test-db',
        ]);
        $connection = \Mockery::mock(Connection::class);
        $connection->shouldReceive('transactionLevel')->once()->andReturn(1);
        $connection->shouldReceive('selectOne')->once()->with(
            'SELECT riceflow_private.context_actor() AS actor',
        )->andReturn((object) ['actor' => null]);
        $connection->shouldReceive('selectOne')->once()->with(
            'SELECT pg_backend_pid() AS pid, pg_current_xact_id()::text AS xid',
        )->andReturn((object) ['pid' => 41, 'xid' => '9001']);
        $statement = \Mockery::mock(\PDOStatement::class);
        $statement->shouldReceive('execute')->once()->withArgs(function (array $bindings) use ($key): bool {
            $this->assertSame('riceflow.tenant_context', $bindings[0]);
            $parts = explode('.', $bindings[1]);
            $this->assertCount(2, $parts);
            $payload = json_decode(base64_decode(strtr($parts[0], '-_', '+/')), true, 512, JSON_THROW_ON_ERROR);
            $signature = base64_decode(strtr($parts[1], '-_', '+/'));
            $this->assertSame(hash_hmac('sha256', $parts[0], hex2bin($key), true), $signature);
            $this->assertSame(1, $payload['v']);
            $this->assertSame('test-key-1', $payload['kid']);
            $this->assertSame(17, $payload['actor']);
            $this->assertSame('seller', $payload['scope']);
            $this->assertSame(23, $payload['business']);
            $this->assertSame(41, $payload['pid']);
            $this->assertSame('9001', $payload['xid']);
            $this->assertSame('fictional-test-db', $payload['aud']);
            $this->assertSame(60, $payload['exp'] - $payload['iat']);

            return true;
        })->andReturn(true);
        $statement->shouldReceive('closeCursor')->once()->andReturn(true);
        $pdo = \Mockery::mock(\PDO::class);
        $pdo->shouldReceive('prepare')->once()->with('SELECT set_config(?, ?, true)')->andReturn($statement);
        $connection->shouldReceive('getPdo')->once()->andReturn($pdo);
        DB::shouldReceive('connection')->once()->andReturn($connection);

        $user = new User;
        $user->setAttribute($user->getKeyName(), 17);
        (new TenantContext)->establish($user, 23);
    }

    public function test_context_fails_closed_when_signing_configuration_is_missing(): void
    {
        config(['tenant-context.key_id' => '', 'tenant-context.signing_key' => '', 'tenant-context.audience' => '']);

        $this->expectException(HttpException::class);
        $user = new User;
        $user->setAttribute($user->getKeyName(), 17);
        (new TenantContext)->establish($user, 23);
    }

    public function test_context_cannot_be_established_outside_a_transaction(): void
    {
        config([
            'tenant-context.key_id' => 'test-key-1',
            'tenant-context.signing_key' => str_repeat('ab', 32),
            'tenant-context.audience' => 'fictional-test-db',
        ]);
        $connection = \Mockery::mock(Connection::class);
        $connection->shouldReceive('transactionLevel')->once()->andReturn(0);
        DB::shouldReceive('connection')->once()->andReturn($connection);

        $this->expectException(HttpException::class);
        $user = new User;
        $user->setAttribute($user->getKeyName(), 17);
        (new TenantContext)->establish($user, 23);
    }

    public function test_context_cannot_be_replaced_inside_an_authorized_transaction(): void
    {
        config([
            'tenant-context.key_id' => 'test-key-1',
            'tenant-context.signing_key' => str_repeat('a', 64),
            'tenant-context.audience' => 'fictional-test-db',
        ]);
        $connection = \Mockery::mock(Connection::class);
        $connection->shouldReceive('transactionLevel')->once()->andReturn(1);
        $connection->shouldReceive('selectOne')->once()->with(
            'SELECT riceflow_private.context_actor() AS actor',
        )->andReturn((object) ['actor' => 17]);
        DB::shouldReceive('connection')->once()->andReturn($connection);

        $this->expectException(HttpException::class);
        $user = new User;
        $user->setAttribute($user->getKeyName(), 17);
        (new TenantContext)->establish($user, 23);
    }
}
