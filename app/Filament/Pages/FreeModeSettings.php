<?php

namespace App\Filament\Pages;

use App\Support\FreeMode;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use UnitEnum;

/**
 * Mode gratis (`mode-gratis`): one switch that waives the payments for job postings and profile listings during a
 * trial, with an optional end date. Verification by the admin keeps running. See FreeMode.
 */
class FreeModeSettings extends Page
{
    protected static ?string $slug = 'mode-gratis';

    protected static ?string $title = 'Mode gratis';

    protected static ?string $navigationLabel = 'Mode gratis';

    protected static string|UnitEnum|null $navigationGroup = 'Pembayaran';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGift;

    protected static ?int $navigationSort = 80;

    protected string $view = 'filament.pages.free-mode-settings';

    public bool $enabled = false;

    public string $until = '';

    public function mount(): void
    {
        $s = FreeMode::settings();
        $this->enabled = $s['on'];
        $this->until = (string) $s['until'];
    }

    public static function getNavigationBadge(): ?string
    {
        return FreeMode::active() ? 'Aktif' : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'success';
    }

    public function changed(): bool
    {
        $s = FreeMode::settings();

        return $this->enabled !== $s['on'] || ($this->enabled && $this->until !== (string) $s['until']);
    }

    public function saveAction(): Action
    {
        return Action::make('save')
            ->label('Simpan')
            ->icon(Heroicon::OutlinedCheck)
            ->color($this->enabled ? 'success' : 'warning')
            ->requiresConfirmation()
            ->modalHeading(fn () => $this->enabled ? 'Nyalakan mode gratis?' : 'Kembali ke mode berbayar?')
            ->modalDescription(fn () => $this->enabled
                ? 'Lowongan baru dan tayang profil tidak perlu bayar'.($this->until ? ' sampai '.Carbon::parse($this->until)->translatedFormat('j F Y') : ' sampai Anda mematikannya').'. Semua halaman menampilkan banner masa coba. Verifikasi admin tetap berjalan.'
                : 'Lowongan dan tayang profil berikutnya kembali berbayar. Yang sudah tayang gratis tetap berjalan sampai masa tayangnya habis.')
            ->modalSubmitActionLabel('Ya, simpan')
            ->action(fn () => $this->persist());
    }

    public function persist(): void
    {
        $this->validate(['enabled' => ['boolean'], 'until' => ['nullable', 'date', 'after_or_equal:today']], [
            'until.after_or_equal' => 'Tanggal berakhir tidak boleh sebelum hari ini.',
            'until.date' => 'Tanggal berakhir tidak valid.',
        ]);
        $changed = FreeMode::save($this->enabled, $this->until ?: null, auth()->user());
        $this->mount();
        $changed
            ? Notification::make()->success()->title($this->enabled ? 'Mode gratis menyala' : 'Kembali ke mode berbayar')->send()
            : Notification::make()->info()->title('Tidak ada perubahan')->send();
    }
}
