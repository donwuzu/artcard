<?php

namespace App\Filament\Admin\Resources\Portraits;

use App\Models\Portrait;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class PortraitResource extends Resource
{
    protected static ?string $model = Portrait::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-photo';

    protected static string|\UnitEnum|null $navigationGroup = 'Catalog';

    protected static ?string $navigationLabel = 'Portraits';

    protected static ?string $modelLabel = 'Portrait';

    protected static ?string $pluralModelLabel = 'Portraits';

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Product Details')
                    ->schema([

                        Select::make('product_type')
                            ->label('Product type')
                            ->options(['portrait' => 'Portrait', 'decor' => 'Custom decor'])
                            ->default('portrait')
                            ->required()
                            ->visibleOn('create'),

                        TextInput::make('title')
                            ->label('Product title')
                            ->helperText('Optional. Leave blank to use the database number, such as Portrait #1317 or Decor #45.')
                            ->maxLength(255),

                        FileUpload::make('image_path')
                            ->label('Product image')
                            ->image()
                            ->disk('public')
                            ->visibility('public')
                            ->directory('portraits')
                            ->required(),

                        TextInput::make('prices.KES.tier1')
                            ->label('Regular price (KES)')
                            ->numeric()->step('0.01')->minValue(0)->required(),
                        TextInput::make('prices.KES.tier2')
                            ->label('Bulk price (KES, '.config('pricing.bulk_threshold').'+)')
                            ->numeric()->step('0.01')->minValue(0)->required(),


                        Toggle::make('is_active')
                            ->default(true),

                        Toggle::make('is_featured')
                            ->default(false),

                    ])
                    ->columns(2),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([

                ImageColumn::make('image_path')
                    ->disk('public'),

                TextColumn::make('title')
                    ->label('Product')
                    ->state(fn (Portrait $record) => $record->title ?: 'Portrait #' . $record->id)
                    ->searchable(),

                TextColumn::make('prices')
                    ->label('KES price')
                    ->state(fn (Portrait $record) => data_get($record->prices, 'KES.tier1'))
                    ->money('KES'),

                IconColumn::make('is_active')
                    ->boolean(),

                IconColumn::make('is_featured')
                    ->boolean(),

                TextColumn::make('created_at')
                    ->since(),

            ])

            ->actions([
                \Filament\Actions\EditAction::make(),
                \Filament\Actions\DeleteAction::make(),
            ])

            ->bulkActions([
                \Filament\Actions\BulkActionGroup::make([
                    \Filament\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPortraits::route('/'),
            'create' => Pages\CreatePortrait::route('/create'),
            'edit' => Pages\EditPortrait::route('/{record}/edit'),
        ];
    }
}
