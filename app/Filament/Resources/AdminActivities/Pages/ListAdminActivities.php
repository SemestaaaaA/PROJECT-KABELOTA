<?php

namespace App\Filament\Resources\AdminActivities\Pages;

use App\Filament\Resources\AdminActivities\AdminActivityResource;
use App\Support\Package;
use Filament\Resources\Pages\ListRecords;

class ListAdminActivities extends ListRecords
{
    protected static string $resource = AdminActivityResource::class;

    // Outside the package the page does not exist (404), before Filament's own 403 check.
    public function mountCanAuthorizeAccess(): void
    {
        abort_unless(Package::has('admin_profile'), 404);
        parent::mountCanAuthorizeAccess();
    }

    public function hydrateCanAuthorizeAccess(): void
    {
        abort_unless(Package::has('admin_profile'), 404);
        parent::hydrateCanAuthorizeAccess();
    }
}
