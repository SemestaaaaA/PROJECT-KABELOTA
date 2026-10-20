<?php

namespace App\Filament\Pages;

use App\Support\ImageStore;
use App\Support\PaymentInfo;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use UnitEnum;

/**
 * Rekening pembayaran (`rekening-pembayaran`): bank account(s), static QRIS image and a note, shown to payers and on
 * invoices. Manual transfer only, no payment gateway. Saved through PaymentInfo::save (logged, previous version kept).
 */
class PaymentInfoSettings extends Page
{
    use WithFileUploads;

    protected static ?string $slug = 'rekening-pembayaran';

    protected static ?string $title = 'Rekening pembayaran';

    protected static ?string $navigationLabel = 'Rekening pembayaran';

    protected static string|UnitEnum|null $navigationGroup = 'Pembayaran';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingLibrary;

    protected static ?int $navigationSort = 90;

    protected string $view = 'filament.pages.payment-info-settings';

    public string $bank_name = '';

    public string $bank_number = '';

    public string $bank_holder = '';

    public string $bank2_name = '';

    public string $bank2_number = '';

    public string $bank2_holder = '';

    public string $note = '';

    public bool $showSecond = false;

    public bool $removeQris = false;

    public ?TemporaryUploadedFile $qrisUpload = null;

    public function mount(): void
    {
        $this->fillFrom(PaymentInfo::all());
    }

    private function fillFrom(array $v): void
    {
        foreach (['bank_name', 'bank_number', 'bank_holder', 'bank2_name', 'bank2_number', 'bank2_holder', 'note'] as $f) {
            $this->{$f} = (string) ($v[$f] ?? '');
        }
        $this->showSecond = $this->bank2_number !== '' || $this->bank2_name !== '';
        $this->removeQris = false;
        $this->qrisUpload = null;
    }

    /** @return array<string, string> the draft text fields */
    private function draft(): array
    {
        $out = [];
        foreach (['bank_name', 'bank_number', 'bank_holder', 'bank2_name', 'bank2_number', 'bank2_holder', 'note'] as $f) {
            $out[$f] = $this->showSecond || ! str_starts_with($f, 'bank2') ? trim($this->{$f}) : '';
        }

        return $out;
    }

    /** Labels of what differs from the saved version (what "Belum disimpan" lists). */
    public function pending(): array
    {
        $saved = PaymentInfo::all();
        $labels = [];
        foreach ($this->draft() as $f => $v) {
            if ($v !== (string) ($saved[$f] ?? '')) {
                $labels[] = PaymentInfo::LABELS[$f];
            }
        }
        if ($this->qrisUpload) {
            $labels[] = 'QRIS (gambar baru)';
        } elseif ($this->removeQris && $saved['qris']) {
            $labels[] = 'QRIS (dihapus)';
        }

        return $labels;
    }

    public function updatedQrisUpload(): void
    {
        $this->removeQris = false;
        try {
            $this->validate(['qrisUpload' => ['image', 'mimes:png,jpg,jpeg,webp', 'max:2048']], [
                'qrisUpload.image' => 'Berkas bukan gambar. Unggah PNG, JPG, atau WebP.',
                'qrisUpload.mimes' => 'Format harus PNG, JPG, atau WebP.',
                'qrisUpload.max' => 'Gambar lebih dari 2 MB. Perkecil lalu unggah lagi.',
                'qrisUpload.uploaded' => 'Gambar gagal diunggah. Coba lagi, atau pakai gambar lebih kecil dari 2 MB.',
            ]);
        } catch (ValidationException $e) {
            $this->qrisUpload = null;
            throw $e;
        }
    }

    public function clearUpload(): void
    {
        $this->qrisUpload = null;
    }

    public function markRemoveQris(): void
    {
        $this->qrisUpload = null;
        $this->removeQris = true;
    }

    public function keepQris(): void
    {
        $this->removeQris = false;
    }

    /** Current preview image: the pending upload, else the saved file (never a missing file). */
    public function previewQris(): ?string
    {
        if ($this->qrisUpload) {
            return $this->qrisUpload->temporaryUrl();
        }

        return $this->removeQris ? null : PaymentInfo::qrisUrl();
    }

    public function saveAction(): Action
    {
        return Action::make('save')
            ->label('Simpan')
            ->icon(Heroicon::OutlinedCheck)
            ->requiresConfirmation()
            ->modalHeading('Simpan rekening pembayaran?')
            ->modalDescription(fn () => ($this->pending() ? 'Yang berubah: '.implode(', ', $this->pending()).'. ' : 'Belum ada yang diubah. ')
                .'Halaman bayar dan invoice berikutnya langsung memakai data ini. Versi lama bisa dipulihkan.')
            ->modalSubmitActionLabel('Ya, simpan')
            ->action(fn () => $this->persist());
    }

    public function restoreAction(): Action
    {
        return Action::make('restore')
            ->label('Pulihkan versi sebelumnya')
            ->color('gray')
            ->icon(Heroicon::OutlinedArrowUturnLeft)
            ->visible(fn () => PaymentInfo::previous() !== null)
            ->requiresConfirmation()
            ->modalHeading('Pulihkan versi sebelumnya?')
            ->modalDescription('Data yang tampil sekarang dipindah jadi "versi sebelumnya", jadi pemulihan ini bisa dibatalkan.')
            ->modalSubmitActionLabel('Ya, pulihkan')
            ->action(function (): void {
                PaymentInfo::restore(auth()->user());
                $this->fillFrom(PaymentInfo::all());
                Notification::make()->success()->title('Versi sebelumnya dipulihkan')->send();
            });
    }

    public function persist(): void
    {
        $this->validate([
            'bank_name' => PaymentInfo::rules()['bank_name'], 'bank_number' => PaymentInfo::rules()['bank_number'], 'bank_holder' => PaymentInfo::rules()['bank_holder'],
            'bank2_name' => PaymentInfo::rules()['bank2_name'], 'bank2_number' => PaymentInfo::rules()['bank2_number'], 'bank2_holder' => PaymentInfo::rules()['bank2_holder'],
            'note' => PaymentInfo::rules()['note'],
            'qrisUpload' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
        ], PaymentInfo::messages());

        $qris = null;
        if ($this->qrisUpload) {
            $qris = ImageStore::fit($this->qrisUpload, PaymentInfo::QRIS_DIR, 1200);
            if (! $qris) {
                $this->addError('qrisUpload', 'Gambar tidak bisa dibaca. Ekspor ulang QRIS sebagai PNG atau JPG, lalu unggah lagi.');

                return;
            }
        } elseif ($this->removeQris) {
            $qris = false;
        }

        try {
            $changed = PaymentInfo::save($this->draft(), auth()->user(), $qris);
        } catch (ValidationException $e) {
            if (is_string($qris)) {
                Storage::disk('public')->delete($qris);
            }
            foreach ($e->errors() as $field => $messages) {
                $this->addError($field, $messages[0]);
            }

            return;
        }

        $this->fillFrom(PaymentInfo::all());
        $changed
            ? Notification::make()->success()->title('Rekening pembayaran disimpan')->body('Halaman bayar dan invoice berikutnya memakai data ini.')->send()
            : Notification::make()->info()->title('Tidak ada perubahan')->send();
    }
}
