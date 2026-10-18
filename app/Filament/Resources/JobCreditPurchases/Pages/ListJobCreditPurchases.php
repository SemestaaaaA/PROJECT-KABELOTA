<?php

namespace App\Filament\Resources\JobCreditPurchases\Pages;

use App\Filament\Resources\JobCreditPurchases\JobCreditPurchaseResource;
use App\Filament\Support\RequiresFeature;
use Filament\Resources\Pages\ListRecords;

class ListJobCreditPurchases extends ListRecords
{
    use RequiresFeature;

    protected static string $feature = 'job_bundle';

    protected static string $resource = JobCreditPurchaseResource::class;
}
