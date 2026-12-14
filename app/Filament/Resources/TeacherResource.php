<?php

namespace App\Filament\Resources;

use App\Filament\Concerns\AuthorizesByPermission;
use App\Filament\Resources\TeacherResource\Pages;
use App\Filament\Support\PermissionPicker;
use App\Models\Branch;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Models\User;
use Filament\Forms;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Hash;

/**
 * Staff accounts: teachers AND non-teaching staff (bursar, registrar, exam officer...).
 * What a staff member can do is decided by the roles / permissions assigned here.
 */
class TeacherResource extends Resource
{
    use AuthorizesByPermission;

    protected static string $permissionGroup = 'teachers';

    protected static ?string $model = User::class;

    protected static ?string $navigationIcon = 'heroicon-o-user-circle';

    protected static ?string $navigationGroup = 'HRM';

    protected static ?string $modelLabel = 'Staff member';

    protected static ?string $pluralModelLabel = 'Staff';

    protected static ?string $navigationLabel = 'Staff';

    public static function getEloquentQuery(): Builder
    {
        // Every non-student account is "staff".
        return parent::getEloquentQuery()->whereDoesntHave('student');
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Section::make('Account Details')
                    ->schema([
                        TextInput::make('name')->label('Full Name')->required()->maxLength(255),
                        TextInput::make('email')
                            ->label('Email Address')
                            ->required()
                            ->email()
                            ->visibleOn('create')
                            ->maxLength(255)
                            ->unique(User::class, 'email'),
                        Select::make('branch_id')
                            ->label('Branch')
                            ->options(fn () => Branch::pluck('name', 'id'))
                            ->required(),
                        TextInput::make('password')
                            ->label('Password')
                            ->dehydrateStateUsing(fn ($state) => filled($state) ? Hash::make($state) : null)
                            ->dehydrated(fn ($state) => filled($state))
                            ->required(fn (string $operation) => $operation === 'create')
                            ->revealable()
                            ->password()
                            ->minLength(8),
                        TextInput::make('address')->label('Address')->nullable(),
                        FileUpload::make('passport')
                            ->label('Passport Photo')
                            ->nullable()
                            ->disk('public')
                            ->directory('passports'),
                    ])->columns(2),

                Section::make('Access & Permissions')
                    ->description('Decide what this person can see and do. Give them one or more roles, and/or tick individual permissions.')
                    ->icon('heroicon-o-shield-check')
                    ->visible(fn () => auth()->user()?->hasPermission('roles.assign'))
                    ->schema([
                        Toggle::make('is_admin')
                            ->label('Super Admin')
                            ->helperText('Full access to everything, ignoring roles and permissions. Only a super admin can change this.')
                            ->visible(fn () => auth()->user()?->isSuperAdmin())
                            ->default(false)
                            ->columnSpanFull(),
                        Select::make('roles')
                            ->label('Roles')
                            ->relationship(
                                'roles',
                                'name',
                                // You may only hand out roles that contain nothing more powerful than what you hold.
                                modifyQueryUsing: function (Builder $query) {
                                    $actor = auth()->user();
                                    if (! $actor->isSuperAdmin()) {
                                        $query->whereDoesntHave('permissions', fn ($q) => $q->whereNotIn('name', $actor->permissionNames()));
                                    }
                                }
                            )
                            ->multiple()
                            ->preload()
                            ->searchable()
                            ->helperText('Permissions from every role are combined.')
                            ->columnSpanFull(),
                        Forms\Components\Placeholder::make('extra_permissions_hint')
                            ->label('Extra permissions for this person only')
                            ->content('These are added on top of whatever their roles already allow.')
                            ->columnSpanFull(),
                        PermissionPicker::make(),
                    ])->columns(1),

                Toggle::make('is_teaching_staff')
                    ->label('This person teaches')
                    ->helperText('Turn off for non-teaching staff such as a bursar or registrar.')
                    ->live()
                    ->default(true)
                    ->dehydrated(false)
                    ->formatStateUsing(fn (?User $record) => $record ? $record->teacher()->exists() : true),

                Section::make('Teaching Details')
                    ->relationship('teacher')
                    ->visible(fn (Get $get) => (bool) $get('is_teaching_staff'))
                    ->schema([
                        TextInput::make('qualification')->required()->maxLength(255),
                        Select::make('subject_ids')
                            ->label('Subjects')
                            ->searchable()
                            ->multiple()
                            ->options(fn () => Subject::pluck('name', 'id'))
                            ->required(),
                        Select::make('class_ids')
                            ->label('Classes')
                            ->searchable()
                            ->multiple()
                            ->options(fn () => SchoolClass::pluck('name', 'id'))
                            ->required(),
                    ])->columns(3),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['branch', 'teacher', 'roles'])->orderByDesc('id'))
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('email')->searchable()->toggleable(),
                TextColumn::make('roles.name')->label('Roles')->badge()->separator(',')->color('primary'),
                ToggleColumn::make('is_admin')
                    ->label('Super Admin')
                    // Without this, anyone who can edit staff could promote themselves from the list.
                    ->disabled(fn () => ! auth()->user()?->isSuperAdmin()),
                Tables\Columns\ImageColumn::make('passport')->label('Photo')->circular(),
                TextColumn::make('branch.name')->searchable()->toggleable(),
                TextColumn::make('teacher.qualification')->label('Qualification')->searchable()->toggleable(),
                ViewColumn::make('teacher.subject_ids')->view('tables.columns.subject')->label('Subjects')->toggleable(),
                ViewColumn::make('teacher.class_ids')->view('tables.columns.classes')->label('Classes')->toggleable(),
                TextColumn::make('created_at')->dateTime()->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('roles')->relationship('roles', 'name')->multiple()->preload(),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
            ]);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListTeachers::route('/'),
            'create' => Pages\CreateTeacher::route('/create'),
            'edit' => Pages\EditTeacher::route('/{record}/edit'),
        ];
    }
}
