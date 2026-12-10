<?php

namespace App\Filament\Resources\TenderInfos\Pages;

use App\Filament\Resources\TenderInfos\TenderInfoResource;
use App\Models\TenderInfo;
use App\Support\TenderInfoImport;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class ListTenderInfos extends ListRecords
{
    protected static string $resource = TenderInfoResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('sirup')->label('Buka SIRUP')->icon(Heroicon::OutlinedArrowTopRightOnSquare)->color('gray')
                ->url(TenderInfo::SIRUP_SEARCH, shouldOpenInNewTab: true),
            Action::make('import')->label('Impor CSV')->icon(Heroicon::OutlinedArrowUpTray)->color('gray')
                ->modalHeading('Impor paket dari CSV')
                ->modalDescription('Cari paket Sulawesi Tengah di SIRUP, salin tabelnya ke Excel atau Google Sheets, lalu simpan sebagai CSV. Baris judul minimal memuat "Nama Paket" dan "K/L/PD". Kolom lain yang dikenali: Kode RUP, Satuan Kerja, Lokasi, Pagu, Jenis Pengadaan, Metode Pemilihan, Sumber Dana, Waktu Pemilihan, Tahun Anggaran, Link. Paket dengan Kode RUP yang sama diperbarui.')
                ->schema([
                    FileUpload::make('file')->label('Berkas CSV')->required()->storeFiles(false)->maxSize(2048)
                        ->acceptedFileTypes(['text/csv', 'text/plain', 'application/csv', 'application/vnd.ms-excel']),
                ])
                ->modalSubmitActionLabel('Impor')
                ->action(function (array $data): void {
                    /** @var TemporaryUploadedFile $file */
                    $file = $data['file'];
                    $r = TenderInfoImport::fromCsv($file->getRealPath(), auth()->user());
                    $body = "{$r['created']} paket baru, {$r['updated']} diperbarui, {$r['skipped']} dilewati.".($r['problems'] ? ' '.implode(' ', array_slice($r['problems'], 0, 5)) : '');
                    Notification::make()->title('Impor selesai')->body($body)->{$r['created'] + $r['updated'] > 0 ? 'success' : 'warning'}()->persistent()->send();
                }),
            CreateAction::make(),
        ];
    }
}
