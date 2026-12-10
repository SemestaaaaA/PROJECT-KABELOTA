<?php

namespace App\Filament\Resources\JobPostings\Pages;

use App\Filament\Resources\JobPostings\JobPostingResource;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;

/** Read-only overview of a posting. Setujui and Tolak sit here as header actions (same logic as the table). */
class ViewJobPosting extends ViewRecord
{
    protected static string $resource = JobPostingResource::class;

    public function getTitle(): string
    {
        return 'Ringkasan lowongan';
    }

    public function getBreadcrumb(): string
    {
        return $this->getRecord()->title;
    }

    protected function resolveRecord(int|string $key): Model
    {
        return parent::resolveRecord($key)->load('company');
    }

    protected function getHeaderActions(): array
    {
        [$primary, $more] = collect(JobPostingResource::reviewActions())
            ->partition(fn ($action) => in_array($action->getName(), ['setujui', 'revisi', 'tolak'], true));

        return [
            ...$primary->all(),
            EditAction::make()->label('Edit data')->icon(Heroicon::OutlinedPencilSquare),
            ActionGroup::make($more->all())->label('Lainnya')->icon(Heroicon::EllipsisVertical)->color('gray')->button(),
        ];
    }
}
