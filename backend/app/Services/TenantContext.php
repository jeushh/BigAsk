<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;

/** Creates transaction-bound authorization tokens. Tokens are never accepted from requests. */
final class TenantContext
{
    public function establish(User $user, ?int $business, string $scope = 'seller'): void
    {
        $this->establishOn(DB::connection(), $user, $business, $scope);
    }

    private function establishOn(Connection $connection, User $user, ?int $business, string $scope): void
    {
        $keyId = (string) config('tenant-context.key_id');
        $key = (string) config('tenant-context.signing_key');
        $audience = (string) config('tenant-context.audience');
        abort_unless($keyId !== '' && preg_match('/\A[a-f0-9]{64}\z/', $key) === 1 && $audience !== '' && preg_match('/\A[a-zA-Z0-9_-]{1,32}\z/', $keyId) === 1, 503);
        $keyBytes = hex2bin($key);
        abort_unless($keyBytes !== false, 503);

        abort_unless($connection->transactionLevel() > 0, 500);
        $existingActor = $connection->selectOne('SELECT riceflow_private.context_actor() AS actor')->actor;
        abort_unless($existingActor === null, 409);
        $identity = $connection->selectOne('SELECT pg_backend_pid() AS pid, pg_current_xact_id()::text AS xid');
        $now = time();
        $claims = [
            'v' => 1,
            'kid' => $keyId,
            'actor' => (int) $user->getKey(),
            'scope' => $scope,
            'business' => $business,
            'pid' => (int) $identity->pid,
            'xid' => (string) $identity->xid,
            'iat' => $now,
            'exp' => $now + 60,
            'nonce' => bin2hex(random_bytes(16)),
            'aud' => $audience,
        ];
        $payload = json_encode($claims, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $encoded = rtrim(strtr(base64_encode($payload), '+/', '-_'), '=');
        $signature = hash_hmac('sha256', $encoded, $keyBytes, true);
        $token = $encoded.'.'.rtrim(strtr(base64_encode($signature), '+/', '-_'), '=');
        $statement = $connection->getPdo()->prepare('SELECT set_config(?, ?, true)');
        $statement->execute(['riceflow.tenant_context', $token]);
        $statement->closeCursor();
    }

    public function run(User $user, ?int $business, callable $callback, string $scope = 'seller', int $attempts = 1): mixed
    {
        if (DB::transactionLevel() > 0) {
            $connection = DB::connection();
            $actor = $connection->selectOne('SELECT riceflow_private.context_actor() AS actor')->actor;
            if ($actor === null) {
                $this->establishOn($connection, $user, $business, $scope);
            }
            $current = $connection->selectOne('SELECT riceflow_private.context_matches(?, ?, ?) AS allowed', [$user->getKey(), $business, $scope]);
            abort_unless($current->allowed, 403);

            return $callback();
        }

        $connection = DB::connection();

        return $connection->transaction(function () use ($connection, $user, $business, $callback, $scope) {
            $this->establishOn($connection, $user, $business, $scope);
            abort_unless(DB::connection() === $connection, 500);

            $result = $callback();
            abort_unless(DB::connection() === $connection, 500);

            return $result;
        }, $attempts);
    }
}
