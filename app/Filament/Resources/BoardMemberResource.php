<?php

namespace App\Filament\Resources;

use App\Filament\Resources\BoardMemberResource\Pages;
use App\Models\BoardMember;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Str;

class BoardMemberResource extends Resource
{
    use \App\Filament\Concerns\AuthorizesByPermission;

    protected static string $permissionGroup = 'board_members';

    protected static ?string $model = BoardMember::class;

    protected static ?string $navigationIcon = 'heroicon-o-user-group';
    protected static ?string $navigationGroup = 'Website';
    protected static ?string $navigationLabel = 'Board & Membership';
    protected static ?string $modelLabel = 'Board Member';
    protected static ?string $pluralModelLabel = 'Board Members';
    protected static ?int $navigationSort = 5;
    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Member Profile')
                    ->description('Public-facing details shown on the website board/membership pages.')
                    ->schema([
                        Forms\Components\TextInput::make('name')
                            ->required()
                            ->maxLength(120)
                            ->live(onBlur: true)
                            ->afterStateUpdated(function (Get $get, Set $set, ?string $state, ?string $operation) {
                                if ($operation !== 'create' || filled($get('slug'))) {
                                    return;
                                }
                                $set('slug', Str::slug((string) $state));
                            }),
                        Forms\Components\TextInput::make('slug')
                            ->required()
                            ->maxLength(150)
                            ->unique(ignoreRecord: true)
                            ->helperText('Used in the public profile URL.'),
                        Forms\Components\TextInput::make('position')
                            ->label('Position / Title')
                            ->required()
                            ->maxLength(120)
                            ->placeholder('e.g. Chairperson, Secretary, Member'),
                        Forms\Components\Select::make('category')
                            ->options(BoardMember::categoryOptions())
                            ->default('board')
                            ->required()
                            ->native(false),
                        Forms\Components\Textarea::make('bio')
                            ->label('Biography / Profile')
                            ->rows(6)
                            ->maxLength(5000)
                            ->columnSpanFull()
                            ->helperText('Optional. A short professional bio shown on the member profile page.'),
                    ])->columns(2),

                Forms\Components\Section::make('Photo & Contact')
                    ->schema([
                        Forms\Components\FileUpload::make('photo')
                            ->image()
                            ->imageEditor()
                            ->directory('website/board-members')
                            ->visibility('public')
                            ->disk('public')
                            ->maxSize(5120)
                            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                            ->helperText('Use a clear portrait photo. JPG/PNG/WEBP, up to 5MB.')
                            ->columnSpanFull(),
                        Forms\Components\TextInput::make('email')
                            ->email()
                            ->maxLength(120),
                        Forms\Components\TextInput::make('phone')
                            ->tel()
                            ->maxLength(40),
                        Forms\Components\TextInput::make('linkedin_url')
                            ->label('LinkedIn URL')
                            ->url()
                            ->maxLength(255)
                            ->placeholder('https://www.linkedin.com/in/...')
                            ->columnSpanFull(),
                    ])->columns(2),

                Forms\Components\Section::make('Display Settings')
                    ->schema([
                        Forms\Components\Toggle::make('is_active')
                            ->label('Show on website')
                            ->default(true)
                            ->helperText('Inactive members are hidden from public pages but remain in admin.'),
                        Forms\Components\Toggle::make('is_featured')
                            ->label('Feature on homepage')
                            ->default(false)
                            ->helperText('Featured members appear in the homepage leadership section.'),
                        Forms\Components\TextInput::make('sort_order')
                            ->numeric()
                            ->default(0)
                            ->minValue(0)
                            ->helperText('Lower numbers appear first.'),
                    ])->columns(3),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\ImageColumn::make('photo')
                    ->label('Photo')
                    ->circular()
                    ->height(44)
                    ->getStateUsing(fn (BoardMember $record) => $record->photo_url),
                Tables\Columns\TextColumn::make('name')
                    ->searchable()
                    ->sortable()
                    ->weight('bold')
                    ->description(fn (BoardMember $record) => $record->position),
                Tables\Columns\TextColumn::make('category')
                    ->badge()
                    ->formatStateUsing(fn (string $state) => BoardMember::categoryOptions()[$state] ?? Str::headline($state))
                    ->color(fn (string $state) => match ($state) {
                        'board' => 'primary',
                        'executive' => 'warning',
                        'management' => 'success',
                        default => 'gray',
                    })
                    ->sortable(),
                Tables\Columns\TextColumn::make('email')
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->searchable(),
                Tables\Columns\TextColumn::make('phone')
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\IconColumn::make('is_featured')
                    ->label('Featured')
                    ->boolean()
                    ->sortable(),
                Tables\Columns\ToggleColumn::make('is_active')
                    ->label('Visible')
                    ->sortable(),
                Tables\Columns\TextColumn::make('sort_order')
                    ->label('Order')
                    ->sortable(),
            ])
            ->defaultSort('sort_order')
            ->reorderable('sort_order')
            ->filters([
                Tables\Filters\TernaryFilter::make('is_active')->label('Visibility'),
                Tables\Filters\TernaryFilter::make('is_featured')->label('Featured'),
                Tables\Filters\SelectFilter::make('category')
                    ->options(BoardMember::categoryOptions()),
            ])
            ->actions([
                Tables\Actions\Action::make('preview')
                    ->label('Preview')
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->url(fn (BoardMember $record) => route('board-members.show', $record))
                    ->openUrlInNewTab()
                    ->visible(fn (BoardMember $record) => $record->is_active),
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ])
            ->emptyStateHeading('No board or membership records yet')
            ->emptyStateDescription('Add your board members and leadership team. They will appear on the public website once marked visible.');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListBoardMembers::route('/'),
            'create' => Pages\CreateBoardMember::route('/create'),
            'edit' => Pages\EditBoardMember::route('/{record}/edit'),
        ];
    }
}
