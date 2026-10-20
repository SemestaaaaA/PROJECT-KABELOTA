<?php

namespace App\Notifications;

use App\Models\Certification;
use Illuminate\Notifications\Messages\MailMessage;

/** Reminder for an SKK that has no barcode/QR image yet, so the admin cannot verify it. */
class SkkBarcodeNeeded extends KabelotaMail
{
    public function __construct(public Certification $certification) {}

    protected function message(object $notifiable): MailMessage
    {
        $c = $this->certification;

        return (new MailMessage)->subject('Unggah barcode SKK Anda')
            ->line("SKK {$c->jabatan_kerja} jenjang {$c->jenjang} di profil Anda belum punya gambar barcode atau QR, jadi admin belum bisa memverifikasinya.")
            ->line('Sampai gambarnya diunggah, SKK Anda tampil sebagai Belum diverifikasi. Gambar hanya terlihat admin dan perusahaan yang sudah diizinkan.')
            ->action('Unggah Barcode SKK', route('profile.edit', ['langkah' => 3]));
    }
}
