<?php

namespace App\Filament\Resources\PartnerLogos\Pages;

use App\Filament\Resources\PartnerLogos\PartnerLogoResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditPartnerLogo extends EditRecord
{
    protected static string $resource = PartnerLogoResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()->after(fn ($record) => PartnerLogoResource::dropFiles($record->logo_path, $record->logo_dark_path))];
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $old = [$record->logo_path, $record->logo_dark_path];
        $record->update($data);

        // A replaced or cleared upload leaves the old file behind otherwise.
        foreach ([['logo_path', $old[0]], ['logo_dark_path', $old[1]]] as [$field, $was]) {
            if ($was && $was !== $record->{$field}) {
                PartnerLogoResource::dropFiles($was);
            }
        }

        return $record;
    }
}
