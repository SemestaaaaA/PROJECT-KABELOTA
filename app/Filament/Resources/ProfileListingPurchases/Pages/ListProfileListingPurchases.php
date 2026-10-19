<?php

namespace App\Filament\Resources\ProfileListingPurchases\Pages;

use App\Filament\Resources\ProfileListingPurchases\ProfileListingPurchaseResource;
use App\Filament\Resources\ProfileListingPurchases\Widgets\ProfileListingStats;
use App\Filament\Support\RequiresFeature;
use Filament\Resources\Pages\ListRecords;

class ListProfileListingPurchases extends ListRecords
{
    use RequiresFeature;

    protected static string $feature = 'paid_listing';

    protected static string $resource = ProfileListingPurchaseResource::class;

    protected function getHeaderWidgets(): array
    {
        return [ProfileListingStats::class];
    }
}
