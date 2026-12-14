<?php

namespace App\Filament\Resources\RoleResource\Pages;

use App\Filament\Concerns\HandlesPermissionPicker;
use App\Filament\Resources\RoleResource;
use App\Filament\Support\PermissionPicker;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class EditRole extends EditRecord
{
    use HandlesPermissionPicker;

    protected static string $resource = RoleResource::class;

    protected function getHeaderActions(): array
    {
        return [Actions\DeleteAction::make()];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['perms'] = PermissionPicker::toState($this->record->permissions()->pluck('name'));

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return $this->extractPickedPermissions($data);
    }

    protected function afterSave(): void
    {
        $this->syncPickedPermissions();
    }

    protected function permissionRelation(): BelongsToMany
    {
        return $this->record->permissions();
    }

    protected function canSyncPermissions(): bool
    {
        return true;
    }
}
