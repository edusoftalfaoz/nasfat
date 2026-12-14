<?php

namespace App\Filament\Concerns;

use App\Filament\Support\PermissionPicker;
use App\Models\Permission;

/**
 * For Create/Edit pages whose form embeds PermissionPicker.
 * The host page must implement permissionTarget(): the relation to sync
 * (Role->permissions or User->directPermissions) and canSyncPermissions().
 */
trait HandlesPermissionPicker
{
    protected ?array $pickedPermissions = null;

    protected function extractPickedPermissions(array $data): array
    {
        $this->pickedPermissions = array_key_exists('perms', $data) ? PermissionPicker::toNames($data['perms']) : null;
        unset($data['perms']);

        return $data;
    }

    protected function syncPickedPermissions(): void
    {
        if ($this->pickedPermissions === null || ! $this->canSyncPermissions()) {
            return;
        }

        $relation = $this->permissionRelation();
        $current = $relation->pluck('permissions.name');
        $final = PermissionPicker::constrain(auth()->user(), $this->pickedPermissions, $current);

        $relation->sync(Permission::whereIn('name', $final)->pluck('id'));
    }

    abstract protected function permissionRelation(): \Illuminate\Database\Eloquent\Relations\BelongsToMany;

    abstract protected function canSyncPermissions(): bool;
}
