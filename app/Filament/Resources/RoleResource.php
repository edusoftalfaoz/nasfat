<?php

namespace App\Filament\Resources;

use App\Filament\Concerns\AuthorizesByPermission;
use App\Filament\Resources\RoleResource\Pages;
use App\Filament\Support\PermissionPicker;
use App\Models\Role;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class RoleResource extends Resource
{
    use AuthorizesByPermission;

    protected static string $permissionGroup = 'roles';

    protected static ?string $model = Role::class;

    protected static ?string $navigationIcon = 'heroicon-o-shield-check';

    protected static ?string $navigationGroup = 'Access Control';

    protected static ?string $navigationLabel = 'Roles & Permissions';

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Role')
                ->description('A role is a reusable bundle of permissions you can give to any number of staff.')
                ->schema([
                    Forms\Components\TextInput::make('name')
                        ->required()
                        ->maxLength(100)
                        ->unique(ignoreRecord: true),
                    Forms\Components\Textarea::make('description')
                        ->rows(2)
                        ->maxLength(500),
                ])->columns(2),

            Forms\Components\Section::make('What can this role do?')
                ->description('Tick the features this role should have. Staff only see the menus and buttons they have been given.')
                ->schema([PermissionPicker::make()]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount(['permissions', 'users']))
            ->defaultSort('name')
            ->columns([
                Tables\Columns\TextColumn::make('name')->searchable()->sortable()->weight('bold'),
                Tables\Columns\TextColumn::make('description')->limit(70)->toggleable(),
                Tables\Columns\TextColumn::make('permissions_count')->label('Permissions')->badge()->color('primary'),
                Tables\Columns\TextColumn::make('users_count')->label('Staff')->badge()->color('gray'),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make()
                    ->modalDescription(fn (Role $record) => $record->users()->count()
                        ? "{$record->users()->count()} staff currently have this role and will lose the access it gives."
                        : 'This role is not assigned to anyone.'),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([Tables\Actions\DeleteBulkAction::make()]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListRoles::route('/'),
            'create' => Pages\CreateRole::route('/create'),
            'edit' => Pages\EditRole::route('/{record}/edit'),
        ];
    }
}
