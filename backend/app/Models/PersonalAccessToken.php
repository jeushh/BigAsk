<?php

namespace App\Models;

use App\Services\TenantContext;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken as SanctumPersonalAccessToken;

final class PersonalAccessToken extends SanctumPersonalAccessToken
{
    /** Token writes and tenant-scoped token reads use the ordinary app connection. */
    protected $connection = 'pgsql';

    public static function findToken($token)
    {
        $plain = $token;
        if (str_contains($token, '|')) {
            [, $plain] = explode('|', $token, 2);
        }

        if ($plain === '' || strlen($plain) > 512) {
            return null;
        }
        $row = DB::selectOne('SELECT id, tokenable_type, tokenable_id, abilities, expires_at, created_at FROM riceflow_private.lookup_personal_access_token(?)', [hash('sha256', $plain)]);
        if (! $row) {
            return null;
        }
        if (str_contains($token, '|') && (int) explode('|', $token, 2)[0] !== (int) $row->id) {
            return null;
        }

        $instance = new self;
        $instance->setRawAttributes((array) $row, true);
        $instance->exists = true;

        return $instance;
    }

    public function save(array $options = [])
    {
        if (! $this->exists || array_diff(array_keys($this->getDirty()), ['last_used_at']) !== []) {
            throw new \LogicException('Direct token writes are not supported.');
        }
        if (! $this->isDirty('last_used_at')) {
            return true;
        }

        $actor = $this->tokenable;
        abort_unless($actor instanceof User && (int) $actor->getKey() === (int) $this->tokenable_id, 403);
        app(TenantContext::class)->run($actor, null, function () {
            $row = DB::selectOne('SELECT riceflow_private.touch_personal_token(?) AS touched', [$this->getKey()]);
            abort_unless($row->touched, 401);
        }, 'actor');
        $this->syncOriginalAttribute('last_used_at');

        return true;
    }
}
