<?php

namespace App\Filament\Resources\RoleResource\Pages;

use App\Filament\Resources\RoleResource;
use App\Support\PermissionRegistry;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListRoles extends ListRecords
{
    protected static string $resource = RoleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),
            Actions\Action::make('sync')
                ->label('Sync permission list')
                ->icon('heroicon-o-arrow-path')
                ->color('gray')
                ->visible(fn () => auth()->user()->isSuperAdmin())
                ->requiresConfirmation()
                ->modalDescription('Loads any permissions added by a software update into the system. Existing access is not changed.')
                ->action(function () {
                    $r = PermissionRegistry::sync();
                    Notification::make()->success()->title("Permission list is up to date ({$r['created']} added).")->send();
                }),
        ];
    }
}
