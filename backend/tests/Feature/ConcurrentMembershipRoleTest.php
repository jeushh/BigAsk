<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\BusinessRoleManagement;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\RequiresRuntimeDatabase;
use Tests\Support\AuthorizationAuditVerifier;
use Tests\Support\DatabaseIdentityVerifier;
use Tests\Support\RiceFlowFixtureIds;
use Tests\TestCase;
use Throwable;

final class ConcurrentMembershipRoleTest extends TestCase
{
    use RequiresRuntimeDatabase;

    private bool $workerTerminationUnconfirmed = false;

    public function test_concurrent_assignment_and_revocation_each_write_one_audit_event(): void
    {
        foreach (['pcntl_fork', 'pcntl_waitpid', 'pcntl_wifexited', 'pcntl_wifsignaled', 'pcntl_wexitstatus', 'posix_kill', 'stream_socket_pair'] as $function) {
            if (! function_exists($function)) {
                $this->markTestSkipped('Concurrent membership tests require pcntl and socket-pair support.');
            }
        }

        $owner = User::query()->where('email', 'fixture-owner-a@riceflow.test')->firstOrFail();
        $target = User::query()->where('email', 'fixture-shared@riceflow.test')->firstOrFail();
        $business = RiceFlowFixtureIds::BUSINESS_A;
        $role = 'cashier';
        $roles = app(BusinessRoleManagement::class);
        $roles->revoke($owner, $business, $target->id, $role);
        $this->workerTerminationUnconfirmed = false;

        $assignedBefore = AuthorizationAuditVerifier::countFor($business, $target->id, $role, 'assigned', $owner->id);
        $revokedBefore = AuthorizationAuditVerifier::countFor($business, $target->id, $role, 'revoked', $owner->id);
        $failure = null;
        try {
            $this->assertConcurrentOutcome($owner->id, $target->id, $business, $role, 'assign');
            $this->assertSame($assignedBefore + 1, AuthorizationAuditVerifier::countFor($business, $target->id, $role, 'assigned', $owner->id));

            $this->assertConcurrentOutcome($owner->id, $target->id, $business, $role, 'revoke');
            $this->assertSame($revokedBefore + 1, AuthorizationAuditVerifier::countFor($business, $target->id, $role, 'revoked', $owner->id));
        } catch (Throwable $error) {
            $failure = $error;
        } finally {
            DB::purge('pgsql');
            DB::purge('riceflow_auth');
            if (! $this->workerTerminationUnconfirmed) {
                try {
                    DatabaseIdentityVerifier::verifyRuntimeConnection();
                    DatabaseIdentityVerifier::verifyAuthConnection();
                    $owner = User::query()->findOrFail($owner->id);
                    app(BusinessRoleManagement::class)->revoke($owner, $business, $target->id, $role);
                } catch (Throwable $cleanupError) {
                    $failure ??= $cleanupError;
                } finally {
                    DB::purge('pgsql');
                    DB::purge('riceflow_auth');
                }
            }
        }

        if ($failure !== null) {
            throw $failure;
        }
        if ($this->workerTerminationUnconfirmed) {
            throw new RuntimeException('Membership workers did not stop; role fixture cleanup is withheld.');
        }
    }

    private function assertConcurrentOutcome(int $actorId, int $targetId, int $businessId, string $role, string $operation): void
    {
        $connection = DB::connection('pgsql');
        if ($connection->transactionLevel() !== 0 || DB::connection('riceflow_auth')->transactionLevel() !== 0) {
            throw new RuntimeException('Membership concurrency workers require closed database transactions.');
        }

        DB::purge('pgsql');
        DB::purge('riceflow_auth');
        $signals = [];
        $children = [];
        try {
            for ($worker = 0; $worker < 2; $worker++) {
                $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
                if ($pair === false) {
                    throw new RuntimeException('Could not create membership worker barrier.');
                }
                $pid = pcntl_fork();
                if ($pid === -1) {
                    fclose($pair[0]);
                    fclose($pair[1]);
                    throw new RuntimeException('Could not fork membership worker.');
                }
                if ($pid === 0) {
                    fclose($pair[0]);
                    fread($pair[1], 1);
                    fclose($pair[1]);
                    DB::purge('pgsql');
                    DB::purge('riceflow_auth');
                    try {
                        DatabaseIdentityVerifier::verifyRuntimeConnection();
                        DatabaseIdentityVerifier::verifyAuthConnection();
                        $actor = User::query()->findOrFail($actorId);
                        $changed = $operation === 'assign'
                            ? app(BusinessRoleManagement::class)->assign($actor, $businessId, $targetId, $role)
                            : app(BusinessRoleManagement::class)->revoke($actor, $businessId, $targetId, $role);
                        DB::purge('pgsql');
                        DB::purge('riceflow_auth');
                        exit($changed ? 0 : 1);
                    } catch (Throwable) {
                        fwrite(STDERR, 'Membership concurrency worker failed safely.');
                        exit(9);
                    }
                }
                fclose($pair[1]);
                $signals[] = $pair[0];
                $children[] = $pid;
            }

            foreach ($signals as $signal) {
                fwrite($signal, 'x');
                fclose($signal);
            }
            $signals = [];
            $codes = [];
            $deadline = microtime(true) + 20;
            while ($children !== []) {
                foreach ($children as $index => $pid) {
                    $waited = pcntl_waitpid($pid, $status, WNOHANG);
                    if ($waited === -1) {
                        unset($children[$index]);
                        $this->workerTerminationUnconfirmed = true;
                        throw new RuntimeException('Membership worker termination could not be verified.');
                    }
                    if ($waited !== 0) {
                        unset($children[$index]);
                        if (! pcntl_wifexited($status)) {
                            throw new RuntimeException('Membership worker exited abnormally.');
                        }
                        $codes[] = pcntl_wexitstatus($status);
                    }
                }
                $children = array_values($children);
                if ($children !== [] && microtime(true) >= $deadline) {
                    throw new RuntimeException('Membership workers exceeded the completion timeout.');
                }
                if ($children !== []) {
                    usleep(20000);
                }
            }
            sort($codes);
            $this->assertSame([0, 1], $codes, 'Exactly one competing mutation should change role state.');
        } finally {
            foreach ($signals as $signal) {
                if (is_resource($signal)) {
                    @fwrite($signal, 'x');
                    fclose($signal);
                }
            }
            if (! $this->stopAndReapWorkers($children)) {
                $this->workerTerminationUnconfirmed = true;
            }
            DB::purge('pgsql');
            DB::purge('riceflow_auth');
        }
    }

    /** @param list<int> $children */
    private function stopAndReapWorkers(array $children): bool
    {
        foreach ($children as $pid) {
            @posix_kill($pid, SIGTERM);
        }

        $deadline = microtime(true) + 2;
        while ($children !== [] && microtime(true) < $deadline) {
            foreach ($children as $index => $pid) {
                $waited = pcntl_waitpid($pid, $status, WNOHANG);
                if ($waited === $pid && (pcntl_wifexited($status) || pcntl_wifsignaled($status))) {
                    unset($children[$index]);
                } elseif ($waited === -1) {
                    unset($children[$index]);
                    $this->workerTerminationUnconfirmed = true;
                }
            }
            $children = array_values($children);
            if ($children !== []) {
                usleep(20000);
            }
        }

        foreach ($children as $pid) {
            @posix_kill($pid, SIGKILL);
        }

        $stopped = ! $this->workerTerminationUnconfirmed;
        foreach ($children as $pid) {
            $waited = pcntl_waitpid($pid, $status);
            $stopped = $stopped && $waited === $pid
                && (pcntl_wifexited($status) || pcntl_wifsignaled($status));
        }

        return $stopped;
    }
}
