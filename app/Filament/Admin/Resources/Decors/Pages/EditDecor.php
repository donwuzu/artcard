<?php
namespace App\Filament\Admin\Resources\Decors\Pages;
use App\Filament\Admin\Resources\Decors\DecorResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
class EditDecor extends EditRecord {
    protected static string $resource = DecorResource::class;
    protected function getHeaderActions(): array { return [DeleteAction::make()]; }
}
