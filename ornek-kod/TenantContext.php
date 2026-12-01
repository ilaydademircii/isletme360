<?php

namespace App\Tenancy;

use Closure;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;
use Throwable;

/**
 * Holds the tenant (işletme) the current request, job or command works for.
 *
 * The same value is mirrored into the database session (`app.tenant_id`) so PostgreSQL row level
 * security enforces it below the application. Roles are looked up for the same tenant, so the
 * permission package is kept in step.
 *
 * A few places legitimately work across tenants (finding a user by e-mail before anyone is signed in,
 * resolving an API token, checking that an e-mail is unused). They must say so with asSystem();
 * everything else fails closed.
 */
final class TenantContext
{
    private ?int $tenantId = null;

    private int $systemDepth = 0;

    public function id(): ?int
    {
        return $this->tenantId;
    }

    public function set(int $tenantId): void
    {
        $this->switchTo($tenantId);
    }

    public function forget(): void
    {
        $this->switchTo(null);
    }

    /**
     * Run a callback as the given tenant and restore the previous context afterwards.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function run(int $tenantId, Closure $callback): mixed
    {
        $previous = $this->tenantId;
        $this->switchTo($tenantId);

        try {
            return $callback();
        } finally {
            $this->switchTo($previous, tolerateFailure: true);
        }
    }

    /**
     * Run a callback with row level security lifted. Only for the few cross-tenant lookups listed above;
     * keep the callback small and never return query builders out of it.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function asSystem(Closure $callback): mixed
    {
        if ($this->systemDepth++ === 0) {
            $this->setDatabaseSetting('app.system', 'on');
        }

        try {
            return $callback();
        } finally {
            if (--$this->systemDepth === 0) {
                $this->setDatabaseSetting('app.system', 'off', tolerateFailure: true);
            }
        }
    }

    private function switchTo(?int $tenantId, bool $tolerateFailure = false): void
    {
        $this->tenantId = $tenantId;

        app(PermissionRegistrar::class)->setPermissionsTeamId($tenantId);

        $this->setDatabaseSetting('app.tenant_id', $tenantId === null ? '' : (string) $tenantId, $tolerateFailure);
    }

    /**
     * When a transaction has already failed, PostgreSQL refuses further statements, but it also restores
     * session settings to their earlier values on rollback, so a failure while cleaning up is safe to ignore.
     */
    private function setDatabaseSetting(string $name, string $value, bool $tolerateFailure = false): void
    {
        $connection = DB::connection();

        if ($connection->getDriverName() !== 'pgsql') {
            return;
        }

        try {
            $connection->selectOne('select set_config(?, ?, false)', [$name, $value]);
        } catch (Throwable $e) {
            if (! $tolerateFailure) {
                throw $e;
            }
        }
    }
}
