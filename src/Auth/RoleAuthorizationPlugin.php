<?php

declare(strict_types=1);

namespace Tardis\Auth;

use Illuminate\Support\Facades\DB;
use Tardis\Contracts\Plugins\AuthorizationPlugin;
use Tardis\Support\ModelResolver;
use Tardis\Support\SchemaState;

class RoleAuthorizationPlugin implements AuthorizationPlugin
{
    /**
     * Memoised schema probe. Instance-scoped on purpose: a static cache would
     * outlive the connection in tests, where every case rebuilds its own
     * :memory: database and would read a previous case's table list.
     */
    protected ?bool $tablesExist = null;

    public const KEY = 'tardis-authorization';

    public function name(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return __('tardis::plugins.labels.authorization');
    }

    public function description(): string
    {
        return __('tardis::plugins.descriptions.authorization');
    }

    public function can(string $ability, mixed $model = null): bool
    {
        $user = auth()->user();

        if (! $user) {
            return false;
        }

        // A host application running Spatie's HasRoles trait answers for itself;
        // mixing its tables with Tardis' own would only produce half-truths.
        if (method_exists($user, 'hasPermissionTo')) {
            return $this->hostAllows($user, $ability);
        }

        if ($this->isSuperAdmin($user)) {
            return true;
        }

        return $this->holdsTardisPermission($user, $ability);
    }

    /**
     * Ask the host's own permission system. The configured super administrator
     * roles still bypass every check, as they do on the Tardis tables. Spatie
     * throws for a permission that was never created ("view logs" on a host
     * that only seeded its own); that is a denial, not a server error.
     */
    protected function hostAllows(mixed $user, string $ability): bool
    {
        $superRoles = array_values(array_filter(
            array_map('strval', (array) config('tardis.authorization.super_admin_roles', [])),
        ));

        try {
            if ($superRoles !== [] && method_exists($user, 'hasRole') && $user->hasRole($superRoles)) {
                return true;
            }

            return (bool) $user->hasPermissionTo($ability);
        } catch (\Throwable) {
            return false;
        }
    }

    public function authorize(string $ability, mixed $model = null): void
    {
        if (! $this->can($ability, $model)) {
            abort(403, __('tardis::shell.unauthorized'));
        }
    }

    public static function forBread(string $slug): void
    {
        ModelResolver::permission()::forBread($slug);
    }

    /**
     * Does the user hold the ability through any of their Tardis roles?
     *
     * The pivot tables are queried directly rather than through a relation on
     * the host application's User model, which Tardis cannot assume exists.
     */
    protected function holdsTardisPermission(mixed $user, string $ability): bool
    {
        return isset($this->grantsFor($user)['permissions'][$ability]);
    }

    /**
     * Roles configured to bypass every ability check.
     */
    protected function isSuperAdmin(mixed $user): bool
    {
        $roles = array_values(array_filter(
            array_map('strval', (array) config('tardis.authorization.super_admin_roles', [])),
        ));

        return $roles !== [] && array_intersect_key($this->grantsFor($user)['roles'], array_flip($roles)) !== [];
    }

    /**
     * The user's role and permission slugs, read with one query and kept for
     * the rest of the request: the sidebar alone asks about every menu item.
     *
     * The cache lives on the request, not on this (long-lived) plugin, so a
     * role granted or removed is seen on the next request, and a long-running
     * worker does not carry one request's answers into the next.
     *
     * @return array{roles: array<string, true>, permissions: array<string, true>}
     */
    protected function grantsFor(mixed $user): array
    {
        $empty = ['roles' => [], 'permissions' => []];

        if (! $this->permissionTablesExist() || $user->getKey() === null) {
            return $empty;
        }

        $request = app()->bound('request') ? request() : null;
        $key = 'tardis.grants.'.$user->getKey();

        if ($request !== null && $request->attributes->has($key)) {
            return $request->attributes->get($key);
        }

        $rows = DB::table('tardis_role_user as ru')
            ->join('tardis_roles as r', 'r.id', '=', 'ru.role_id')
            ->leftJoin('tardis_permission_role as pr', 'pr.role_id', '=', 'ru.role_id')
            ->leftJoin('tardis_permissions as p', 'p.id', '=', 'pr.permission_id')
            ->where('ru.user_id', $user->getKey())
            ->get(['r.slug as role', 'p.slug as permission']);

        $grants = $empty;

        foreach ($rows as $row) {
            $grants['roles'][(string) $row->role] = true;

            if ($row->permission !== null) {
                $grants['permissions'][(string) $row->permission] = true;
            }
        }

        $request?->attributes->set($key, $grants);

        return $grants;
    }

    /**
     * Guard against an install that never ran the package migrations: without
     * the tables there is nothing to grant from, and failing closed would lock
     * out every request instead of simply having no roles to check.
     */
    protected function permissionTablesExist(): bool
    {
        $schema = app(SchemaState::class);

        return $this->tablesExist ??= $schema->hasTable('tardis_permissions')
            && $schema->hasTable('tardis_roles')
            && $schema->hasTable('tardis_role_user')
            && $schema->hasTable('tardis_permission_role');
    }
}
