<?php

namespace App\Filament\Resources\TenderInfos\Pages;

use App\Filament\Resources\TenderInfos\TenderInfoResource;
use Filament\Resources\Pages\CreateRecord;

class CreateTenderInfo extends CreateRecord
{
    protected static string $resource = TenderInfoResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return $data + ['created_by' => auth()->id()];
    }
}
