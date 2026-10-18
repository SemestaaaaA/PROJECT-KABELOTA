<?php

namespace App\Filament\Resources\Tenders\Pages;

use App\Filament\Resources\Tenders\TenderResource;
use App\Filament\Support\RequiresFeature;
use App\Models\Tender;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Database\Eloquent\Model;

class ViewTender extends ViewRecord
{
    use RequiresFeature;

    protected static string $feature = 'war_tender';

    protected static string $resource = TenderResource::class;

    public function getTitle(): string
    {
        return 'Periksa tender';
    }

    /** Everything the page shows, loaded once (positions in display order, company and its account). */
    protected function resolveRecord(int|string $key): Model
    {
        /** @var Tender $record */
        $record = parent::resolveRecord($key);

        return $record->load(['positions', 'company.user']);
    }

    protected function getHeaderActions(): array
    {
        return [...TenderResource::reviewActions(), ...TenderResource::fileActions()];
    }
}
