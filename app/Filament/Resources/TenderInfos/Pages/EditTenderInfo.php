<?php

namespace App\Filament\Resources\TenderInfos\Pages;

use App\Filament\Resources\TenderInfos\TenderInfoResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditTenderInfo extends EditRecord
{
    protected static string $resource = TenderInfoResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()];
    }
}
