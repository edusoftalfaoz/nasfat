<?php

namespace App\Filament\Concerns;

use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;

/**
 * Drop-in authorization for Filament resources.
 *
 * Set `protected static string $permissionGroup = 'students';` on the resource and every
 * list / create / edit / delete check is mapped to "<group>.view|create|edit|delete".
 * Resources can override `permissionFor()` to map extra actions.
 */
trait AuthorizesByPermission
{
    protected static function userCan(string $ability): bool
    {
        $user = Filament::auth()->user();

        return $user && $user->hasPermission(static::$permissionGroup . '.' . $ability);
    }

    public static function canViewAny(): bool
    {
        return static::userCan('view');
    }

    public static function canView(Model $record): bool
    {
        return static::userCan('view');
    }

    public static function canCreate(): bool
    {
        return static::userCan('create');
    }

    public static function canEdit(Model $record): bool
    {
        return static::userCan('edit');
    }

    public static function canDelete(Model $record): bool
    {
        return static::userCan('delete');
    }

    public static function canDeleteAny(): bool
    {
        return static::userCan('delete');
    }

    public static function canReplicate(Model $record): bool
    {
        return static::userCan('create');
    }
}
