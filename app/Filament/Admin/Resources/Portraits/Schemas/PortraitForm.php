<?php

namespace App\Filament\Admin\Resources\Portraits\Schemas;

use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class PortraitForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                FileUpload::make('image_path')
                    ->image()
                    ->required(),
                TextInput::make('prices.KES.tier1')->label('Regular price (KES)')->numeric()->required(),
                TextInput::make('prices.KES.tier2')->label('Bulk price (KES)')->numeric()->required(),
            ]);
    }
}
