<?php

namespace App\Filament\Resources\Talent\Pages;

use App\Filament\Resources\Talent\TalentResource;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;

/** Read-only overview of a talent. The SKK decisions sit here as header actions (same modal as the table). */
class ViewTalent extends ViewRecord
{
    protected static string $resource = TalentResource::class;

    public function getTitle(): string
    {
        return 'Ringkasan talenta';
    }

    public function getBreadcrumb(): string
    {
        return $this->getRecord()->name;
    }

    /** Everything the page shows, loaded once. */
    protected function resolveRecord(int|string $key): Model
    {
        return parent::resolveRecord($key)->load(['certifications', 'educations', 'user']);
    }

    protected function getHeaderActions(): array
    {
        [$primary, $more] = collect(TalentResource::reviewActions())
            ->partition(fn ($action) => in_array($action->getName(), ['verifikasi_skk', 'tolak_skk'], true));

        return [
            ...$primary->all(),
            EditAction::make()->label('Ubah data')->icon(Heroicon::OutlinedPencilSquare),
            ActionGroup::make($more->all())->label('Lainnya')->icon(Heroicon::EllipsisVertical)->color('gray')->button(),
        ];
    }
}
