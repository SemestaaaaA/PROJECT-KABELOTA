<?php

namespace App\Filament\Resources\Companies\Pages;

use App\Filament\Resources\Companies\CompanyResource;
use App\Filament\Support\EditsWithSavebar;
use Filament\Resources\Pages\EditRecord;

class EditCompany extends EditRecord
{
    use EditsWithSavebar;

    protected static string $resource = CompanyResource::class;

    protected function deleteWarning(): string
    {
        return 'Perusahaan ini beserta lowongan, tender, pembelian kredit, dan anggota timnya terhapus dan tidak bisa dikembalikan. Akun masuk pemiliknya tidak ikut terhapus.';
    }
}
