<?php

namespace App\Filament\Resources\TeacherResource\Pages;

use App\Filament\Concerns\HandlesPermissionPicker;
use App\Filament\Resources\TeacherResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class CreateTeacher extends CreateRecord
{
    use HandlesPermissionPicker;

    protected static string $resource = TeacherResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        // `is_admin` is only ever accepted from a super admin (field is hidden for everyone else).
        if (! auth()->user()->isSuperAdmin()) {
            unset($data['is_admin']);
        }

        return $this->extractPickedPermissions($data);
    }

    protected function afterCreate(): void
    {
        $this->syncPickedPermissions();
    }

    protected function permissionRelation(): BelongsToMany
    {
        return $this->record->directPermissions();
    }

    protected function canSyncPermissions(): bool
    {
        return auth()->user()->hasPermission('roles.assign');
    }
}
