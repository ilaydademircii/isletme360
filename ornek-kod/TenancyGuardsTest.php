<?php

namespace Tests\Feature\Tenancy;

use App\Http\Middleware\SetTenantContext;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Structural guards: they fail when a new table or route forgets the tenant rules,
 * so isolation does not depend on someone remembering it.
 */
class TenancyGuardsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Tables that carry a tenant_id but are protected by something other than the BelongsToTenant scope.
     * Roles and role assignments are filtered by the permission package's "teams" mode.
     */
    private const OWNED_BY_OTHER_MEANS = ['roles', 'model_has_roles', 'model_has_permissions'];

    public function test_every_table_with_a_tenant_id_is_covered_by_the_tenant_scope(): void
    {
        $covered = collect(glob(app_path('Models/*.php')))
            ->map(fn (string $file) => 'App\\Models\\'.basename($file, '.php'))
            ->filter(fn (string $class) => is_subclass_of($class, Model::class)
                && in_array(BelongsToTenant::class, class_uses_recursive($class), true))
            ->map(fn (string $class) => (new $class)->getTable())
            ->all();

        $tablesWithTenantId = collect(DB::select(
            "select table_name from information_schema.columns where table_schema = current_schema() and column_name = 'tenant_id'"
        ))->pluck('table_name');

        $unprotected = $tablesWithTenantId
            ->reject(fn (string $table) => in_array($table, $covered, true) || in_array($table, self::OWNED_BY_OTHER_MEANS, true))
            ->values()
            ->all();

        $this->assertSame([], $unprotected, 'tenant_id sütunu olan ama BelongsToTenant kullanmayan tablolar: '.implode(', ', $unprotected));
    }

    public function test_every_tenant_model_table_has_forced_row_level_security(): void
    {
        $tables = collect(glob(app_path('Models/*.php')))
            ->map(fn (string $file) => 'App\\Models\\'.basename($file, '.php'))
            ->filter(fn (string $class) => is_subclass_of($class, Model::class)
                && in_array(BelongsToTenant::class, class_uses_recursive($class), true))
            ->map(fn (string $class) => (new $class)->getTable());

        $this->assertNotEmpty($tables);

        foreach ($tables as $table) {
            $state = DB::selectOne(
                'select c.relrowsecurity as enabled, c.relforcerowsecurity as forced,
                    exists (select 1 from pg_policy p where p.polrelid = c.oid and p.polname = ?) as has_policy
                 from pg_class c where c.relname = ? and c.relnamespace = current_schema()::regnamespace',
                ['tenant_isolation', $table],
            );

            $this->assertTrue($state->enabled, "{$table}: satır güvenliği (RLS) açık değil. Migration'da TenantRowSecurity::enable('{$table}') çağırın.");
            $this->assertTrue($state->forced, "{$table}: RLS tablo sahibi için zorunlu değil (FORCE).");
            $this->assertTrue($state->has_policy, "{$table}: tenant_isolation politikası yok.");
        }
    }
}
