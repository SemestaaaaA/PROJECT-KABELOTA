<?php

namespace App\Filament\Support;

use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;

/**
 * Edit pages of the admin resources: a save bar that sticks to the bottom with a "Belum disimpan" note while the
 * form has unsent changes, and the destructive Hapus tucked in a "Lainnya" menu behind a confirmation.
 */
trait EditsWithSavebar
{
    public function areFormActionsSticky(): bool
    {
        return true;
    }

    /** Sections stack at one comfortable width instead of stretching across a wide screen. */
    public function getMaxContentWidth(): Width|string|null
    {
        return Width::FiveExtraLarge;
    }

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make()->label('Lihat ringkasan')->icon(Heroicon::OutlinedEye)->color('gray'),
            ActionGroup::make([
                DeleteAction::make()->modalHeading(fn () => 'Hapus '.static::getResource()::getModelLabel().' ini?')
                    ->modalDescription($this->deleteWarning())
                    ->modalSubmitActionLabel('Ya, hapus'),
            ])->label('Lainnya')->icon(Heroicon::EllipsisVertical)->color('gray')->button(),
        ];
    }

    /** What the admin loses by deleting; each resource says it in its own words. */
    abstract protected function deleteWarning(): string;

    protected function getFormActions(): array
    {
        return [
            Action::make('unsaved')->label('Belum disimpan')->icon(Heroicon::OutlinedPencilSquare)->link()->color('gray')
                ->extraAttributes(['wire:dirty' => '', 'style' => 'display:none', 'class' => 'kb-unsaved', 'tabindex' => '-1', 'aria-live' => 'polite']),
            ...parent::getFormActions(),
        ];
    }
}
