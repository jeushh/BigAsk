<?php

namespace Tests\Support;

use PDO;
use RuntimeException;

/**
 * Test-only read path for authorization audit assertions.
 *
 * Connects with the guarded migration identity, then assumes the non-login
 * helper role only inside a read-only transaction. Runtime credentials never
 * receive audit table access.
 */
final class AuthorizationAuditVerifier
{
    private const HOST = '127.0.0.1';

    private const PORT = 5432;

    private const DATABASE = 'riceflow_test';

    private const LOGIN = 'riceflow_test_migrator';

    private const READER = 'riceflow_test_rls_owner';

    public static function countFor(
        int $businessId,
        int $targetUserId,
        string $role,
        string $action,
        int $actorUserId,
    ): int {
        if ($businessId < 1 || $targetUserId < 1 || $actorUserId < 1
            || ! in_array($role, ['inventory_staff', 'cashier'], true)
            || ! in_array($action, ['assigned', 'revoked'], true)) {
            throw new RuntimeException('Audit assertion parameters are invalid.');
        }

        $host = self::required('RICEFLOW_TEST_MIGRATION_HOST');
        $port = self::required('RICEFLOW_TEST_MIGRATION_PORT');
        $database = self::required('RICEFLOW_TEST_MIGRATION_DATABASE');
        $username = self::required('RICEFLOW_TEST_MIGRATION_USERNAME');
        $password = self::required('RICEFLOW_TEST_MIGRATION_PASSWORD');
        $url = getenv('RICEFLOW_TEST_MIGRATION_URL');

        if ($host !== self::HOST || $port !== (string) self::PORT || $database !== self::DATABASE
            || $username !== self::LOGIN || $url !== false && $url !== '') {
            throw new RuntimeException('Audit assertion database identity is not authorized.');
        }

        try {
            $pdo = new PDO(
                'pgsql:host='.self::HOST.';port='.self::PORT.';dbname='.self::DATABASE,
                self::LOGIN,
                $password,
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false],
            );
            $pdo->beginTransaction();
            $pdo->exec('SET TRANSACTION READ ONLY');
            $identity = $pdo->query('SELECT current_database(), current_user, session_user')->fetch(PDO::FETCH_NUM);
            if ($identity !== [self::DATABASE, self::LOGIN, self::LOGIN]) {
                throw new RuntimeException('Audit assertion database identity is not authorized.');
            }
            $pdo->exec('SET LOCAL ROLE '.self::READER);
            $reader = $pdo->query('SELECT current_database(), current_user, session_user')->fetch(PDO::FETCH_NUM);
            if ($reader !== [self::DATABASE, self::READER, self::LOGIN]) {
                throw new RuntimeException('Audit assertion reader identity is not authorized.');
            }

            $query = $pdo->prepare(<<<'SQL'
                SELECT count(*)
                FROM public.authorization_audits a
                JOIN public.business_memberships target
                  ON target.business_id = a.business_id AND target.id = a.target_membership_id
                JOIN public.business_memberships actor
                  ON actor.business_id = a.business_id AND actor.id = a.actor_membership_id
                WHERE a.business_id = :business_id
                  AND target.user_id = :target_user_id
                  AND actor.user_id = :actor_user_id
                  AND a.role = :role
                  AND a.action = :action
                  AND a.assignment_source = 'authorized'
                SQL);
            $query->execute([
                'business_id' => $businessId,
                'target_user_id' => $targetUserId,
                'actor_user_id' => $actorUserId,
                'role' => $role,
                'action' => $action,
            ]);
            $count = $query->fetchColumn();
            $pdo->commit();

            return (int) $count;
        } catch (\Throwable $error) {
            if (isset($pdo) && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($error instanceof RuntimeException) {
                throw $error;
            }

            throw new RuntimeException('Audit assertion query failed.', 0, $error);
        }
    }

    private static function required(string $name): string
    {
        $value = getenv($name);
        if (! is_string($value) || $value === '') {
            throw new RuntimeException('Audit assertion test identity is not configured.');
        }

        return $value;
    }
}
