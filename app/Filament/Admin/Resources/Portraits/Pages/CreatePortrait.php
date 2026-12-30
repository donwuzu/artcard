<?php

namespace App\Filament\Admin\Resources\Portraits\Pages;

use App\Filament\Admin\Resources\Portraits\PortraitResource;
use Filament\Resources\Pages\CreateRecord;
use App\Models\Decor;
use App\Models\Portrait;
use Illuminate\Database\Eloquent\Model;

class CreatePortrait extends CreateRecord
{
    protected static string $resource = PortraitResource::class;

    protected ?string $createdType = null;

    protected function handleRecordCreation(array $data): Model
    {
        $this->createdType = $data['product_type'] ?? 'portrait';
        unset($data['product_type']);
        return $this->createdType === 'decor'
            ? Decor::create($data)
            : Portrait::create($data);
    }

    protected function getRedirectUrl(): string
    {
        return $this->createdType === 'decor'
            ? url('/admin/decors')
            : parent::getRedirectUrl();
    }
}
