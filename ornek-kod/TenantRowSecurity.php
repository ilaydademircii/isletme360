<?php

namespace App\Database;

use Illuminate\Support\Facades\DB;

/**
 * PostgreSQL row level security for tenant-owned tables.
 *
 * Call enable() in the migration of every table that has a tenant_id (models using BelongsToTenant).
 * The policy lets a row through only when its tenant_id equals the session's `app.tenant_id`,
 * or when code has explicitly switched to system mode (see TenantContext::asSystem()).
 * FORCE makes the rule apply to the table owner too, which is the role the application connects as.
 */
final class TenantRowSecurity
{
    public static function enable(string $table): void
    {
        $condition = "current_setting('app.system', true) = 'on' "
            ."or tenant_id = nullif(current_setting('app.tenant_id', true), '')::bigint";

        DB::unprepared("alter table {$table} enable row level security");
        DB::unprepared("alter table {$table} force row level security");
        DB::unprepared("create policy tenant_isolation on {$table} using ({$condition}) with check ({$condition})");
    }

    public static function disable(string $table): void
    {
        DB::unprepared("drop policy if exists tenant_isolation on {$table}");
        DB::unprepared("alter table {$table} no force row level security");
        DB::unprepared("alter table {$table} disable row level security");
    }
}
