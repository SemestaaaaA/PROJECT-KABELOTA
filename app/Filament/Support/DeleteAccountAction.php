<?php

namespace App\Filament\Support;

use App\Models\AdminActivity;
use App\Models\Company;
use App\Models\Talent;
use App\Support\AccountDeletion;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

/**
 * "Hapus akun" on a talent or company: removes the profile/company, the login account behind it and every
 * uploaded file (AccountDeletion). Typing the exact name confirms it, since it cannot be undone.
 */
class DeleteAccountAction
{
    public static function make(?string $redirectTo = null): Action
    {
        return Action::make('hapus_akun')->label('Hapus akun')->icon(Heroicon::OutlinedTrash)->color('danger')
            ->modalHeading(fn (Talent|Company $record) => 'Hapus akun '.$record->name.'?')
            ->modalDescription(fn (Talent|Company $record) => $record instanceof Company
                ? 'Perusahaan, akun masuk pemiliknya, semua lowongan, lamaran, tender, pembelian kredit, anggota tim, dan file unggahannya dihapus permanen. Tidak bisa dibatalkan.'
                : 'Profil talenta, akun masuknya, SKK, riwayat, lamaran, tawaran, dan file unggahannya (foto, CV, barcode) dihapus permanen. Tidak bisa dibatalkan.')
            ->modalIcon(Heroicon::OutlinedExclamationTriangle)
            ->modalSubmitActionLabel('Hapus permanen')
            ->schema([
                TextInput::make('confirm')->label(fn (Talent|Company $record) => 'Ketik nama akun untuk konfirmasi: '.$record->name)
                    ->required()->autocomplete(false)
                    ->rule(fn (Talent|Company $record) => function (string $attribute, mixed $value, \Closure $fail) use ($record) {
                        if (trim((string) $value) !== trim($record->name)) {
                            $fail('Nama tidak cocok. Ketik persis seperti tertulis.');
                        }
                    }),
            ])
            ->action(function (Talent|Company $record, Action $action) use ($redirectTo) {
                $name = $record->name;
                $kind = $record instanceof Company ? 'Perusahaan' : 'Talenta';
                // Logged first: the subject row is gone afterwards, the description keeps the name.
                AdminActivity::record('account_deleted', $record, "{$kind} {$name} beserta akunnya dihapus");
                $record instanceof Company ? AccountDeletion::company($record) : AccountDeletion::talent($record);
                Notification::make()->title("Akun {$name} dihapus")->success()->send();
                $redirectTo && $action->redirect($redirectTo);
            });
    }
}
