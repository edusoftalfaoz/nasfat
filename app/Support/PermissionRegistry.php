<?php

namespace App\Support;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Support\Str;

/**
 * Single source of truth for "what can a staff member be allowed to do".
 * The catalogue lives in config/permissions.php and is mirrored into the database.
 */
class PermissionRegistry
{
    /** @return array<string, array{label:string, section:string, abilities:array<string,string>}> */
    public static function groups(): array
    {
        return config('permissions.groups', []);
    }

    /** @return array<string, array{group:string, label:string}> keyed by permission name */
    public static function all(): array
    {
        $out = [];
        foreach (self::groups() as $group => $def) {
            foreach ($def['abilities'] as $ability => $label) {
                $out["{$group}.{$ability}"] = ['group' => $group, 'label' => $label];
            }
        }

        return $out;
    }

    /** @return string[] */
    public static function names(): array
    {
        return array_keys(self::all());
    }

    /** Groups bucketed by their "section" heading, for the UI. */
    public static function sections(): array
    {
        $sections = [];
        foreach (self::groups() as $key => $def) {
            $sections[$def['section']][$key] = $def;
        }

        return $sections;
    }

    /** Insert/update catalogue rows. Never removes grants unless $prune is true. */
    public static function sync(bool $prune = false): array
    {
        $created = $updated = 0;
        foreach (self::all() as $name => $meta) {
            $permission = Permission::firstOrNew(['name' => $name]);
            $isNew = ! $permission->exists;
            $permission->fill(['group' => $meta['group'], 'label' => $meta['label']]);
            if ($isNew || $permission->isDirty()) {
                $permission->save();
                $isNew ? $created++ : $updated++;
            }
        }

        $pruned = 0;
        if ($prune) {
            $stale = Permission::whereNotIn('name', self::names())->get();
            foreach ($stale as $permission) {
                $permission->roles()->detach();
                $permission->users()->detach();
                $permission->delete();
                $pruned++;
            }
        }

        return compact('created', 'updated', 'pruned');
    }

    /** Expand patterns such as "fee_payments.*" into concrete permission names. */
    public static function expand(array $patterns): array
    {
        $names = self::names();
        $resolved = [];
        foreach ($patterns as $pattern) {
            foreach ($names as $name) {
                if (Str::is($pattern, $name)) {
                    $resolved[] = $name;
                }
            }
        }

        return array_values(array_unique($resolved));
    }

    /** Create the starter roles once; never overwrite a role the school has already edited. */
    public static function seedDefaultRoles(): void
    {
        foreach (config('permissions.default_roles', []) as $name => $def) {
            $role = Role::firstOrCreate(['name' => $name], [
                'description' => $def['description'] ?? null,
                'is_system' => false,
            ]);

            if ($role->wasRecentlyCreated) {
                $ids = Permission::whereIn('name', self::expand($def['permissions'] ?? []))->pluck('id');
                $role->permissions()->sync($ids);
            }
        }
    }
}
