<?php

namespace App\Filament\Resources\RoleResource\Pages;

use App\Filament\Concerns\HandlesPermissionPicker;
use App\Filament\Resources\RoleResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class CreateRole extends CreateRecord
{
    use HandlesPermissionPicker;

    protected static string $resource = RoleResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return $this->extractPickedPermissions($data);
    }

    protected function afterCreate(): void
    {
        $this->syncPickedPermissions();
    }

    protected function permissionRelation(): BelongsToMany
    {
        return $this->record->permissions();
    }

    protected function canSyncPermissions(): bool
    {
        return true; // resource-level `roles.create` already gates this page
    }
}
