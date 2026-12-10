<?php

namespace App\Filament\Resources\Companies\Pages;

use App\Filament\Resources\Companies\CompanyResource;
use App\Filament\Support\DeleteAccountAction;
use Filament\Actions\ActionGroup;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;

/** Read-only overview of a company. Verifikasi and Tolak sit here as header actions (same logic as the table). */
class ViewCompany extends ViewRecord
{
    protected static string $resource = CompanyResource::class;

    public function getTitle(): string
    {
        return 'Ringkasan perusahaan';
    }

    public function getBreadcrumb(): string
    {
        return $this->getRecord()->name;
    }

    protected function resolveRecord(int|string $key): Model
    {
        return parent::resolveRecord($key)->load('user');
    }

    protected function getHeaderActions(): array
    {
        [$primary, $more] = collect(CompanyResource::reviewActions())
            ->partition(fn ($action) => in_array($action->getName(), ['verifikasi', 'tolak'], true));

        return [
            ...$primary->all(),
            ActionGroup::make([...$more->all(), DeleteAccountAction::make(static::getResource()::getUrl('index'))])->label('Lainnya')->icon(Heroicon::EllipsisVertical)->color('gray')->button(),
        ];
    }
}
