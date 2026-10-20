<?php

namespace App\Filament\Resources\Talent\Pages;

use App\Filament\Resources\Talent\TalentResource;
use App\Filament\Support\EditsWithSavebar;
use Filament\Resources\Pages\EditRecord;

class EditTalent extends EditRecord
{
    use EditsWithSavebar;

    protected static string $resource = TalentResource::class;

    protected function deleteWarning(): string
    {
        return 'Profil ini beserta lamaran, tawaran, SKK, dan dokumen terkait ikut terhapus dan tidak bisa dikembalikan. Akun masuknya tidak ikut terhapus.';
    }
}
