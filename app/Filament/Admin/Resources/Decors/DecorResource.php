<?php

namespace App\Filament\Admin\Resources\Decors;

use App\Models\Decor;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\BulkActionGroup;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class DecorResource extends Resource
{
    protected static ?string $model = Decor::class;
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-swatch';
    protected static string|\UnitEnum|null $navigationGroup = 'Catalog';
    protected static ?string $navigationLabel = 'Custom Decor';
    protected static ?string $modelLabel = 'Custom decor';
    protected static ?string $pluralModelLabel = 'Custom decor';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Custom decor details')->schema([
                TextInput::make('title')->label('Product title')->helperText('Optional. Leave blank to use the database number, such as Decor #45.')->maxLength(255),
                FileUpload::make('image_path')->label('Product image')->image()->disk('public')->visibility('public')->directory('portraits')->required(),
                TextInput::make('prices.KES.tier1')->label('Regular price (KES)')->numeric()->step('0.01')->minValue(0)->required(),
                TextInput::make('prices.KES.tier2')->label('Bulk price (KES, '.config('pricing.bulk_threshold').'+)')->numeric()->step('0.01')->minValue(0)->required(),
            ])->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            ImageColumn::make('image_path')->disk('public'),
            TextColumn::make('title')->label('Product')->state(fn (Decor $record) => $record->title ?: 'Decor #' . $record->id)->searchable(),
            TextColumn::make('prices')->label('KES price')->state(fn (Decor $record) => data_get($record->prices, 'KES.tier1'))->money('KES'),
            TextColumn::make('created_at')->since(),
        ])->actions([EditAction::make(), DeleteAction::make()])
            ->bulkActions([BulkActionGroup::make([DeleteBulkAction::make()])]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListDecors::route('/'),
            'create' => Pages\CreateDecor::route('/create'),
            'edit' => Pages\EditDecor::route('/{record}/edit'),
        ];
    }
}
