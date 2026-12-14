<?php

namespace App\Filament\Resources\TeacherResource\Pages;

use App\Filament\Concerns\HandlesPermissionPicker;
use App\Filament\Resources\TeacherResource;
use App\Filament\Support\PermissionPicker;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class EditTeacher extends EditRecord
{
    use HandlesPermissionPicker;

    protected static string $resource = TeacherResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make()
                // You can't delete yourself, and only a super admin can delete another super admin.
                ->hidden(fn () => $this->record->is($this->actor()) || ($this->record->isSuperAdmin() && ! $this->actor()->isSuperAdmin())),
        ];
    }

    protected function actor()
    {
        return auth()->user();
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['perms'] = PermissionPicker::toState($this->record->directPermissions()->pluck('name'));

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        if (! $this->actor()->isSuperAdmin()) {
            unset($data['is_admin']);
        }

        return $this->extractPickedPermissions($data);
    }

    protected function afterSave(): void
    {
        $this->syncPickedPermissions();
    }

    protected function permissionRelation(): BelongsToMany
    {
        return $this->record->directPermissions();
    }

    protected function canSyncPermissions(): bool
    {
        return $this->actor()->hasPermission('roles.assign');
    }
}
