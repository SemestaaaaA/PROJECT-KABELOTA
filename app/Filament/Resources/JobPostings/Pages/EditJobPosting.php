<?php

namespace App\Filament\Resources\JobPostings\Pages;

use App\Filament\Resources\JobPostings\JobPostingResource;
use App\Filament\Support\EditsWithSavebar;
use Filament\Resources\Pages\EditRecord;

class EditJobPosting extends EditRecord
{
    use EditsWithSavebar;

    protected static string $resource = JobPostingResource::class;

    protected function deleteWarning(): string
    {
        return 'Lowongan ini beserta semua lamarannya terhapus dan tidak bisa dikembalikan. Kredit dikembalikan hanya bila lowongan masih menunggu verifikasi. Untuk menghentikan tayang, ubah status menjadi Ditutup.';
    }
}
