<?php

namespace App\Filament\Resources\Tenders\Pages;

use App\Filament\Resources\Tenders\TenderResource;
use App\Filament\Resources\Tenders\Widgets\TenderStats;
use App\Filament\Support\RequiresFeature;
use Filament\Resources\Pages\ListRecords;

class ListTenders extends ListRecords
{
    use RequiresFeature;

    protected static string $feature = 'war_tender';

    protected static string $resource = TenderResource::class;

    protected function getHeaderWidgets(): array
    {
        return [TenderStats::class];
    }
}
