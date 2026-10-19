<?php

namespace App\Notifications;

use App\Models\Talent;
use Illuminate\Notifications\Messages\MailMessage;

/** Result of the admin LPJK check. Never includes the registration number. */
class SkkReviewed extends KabelotaMail
{
    public function __construct(public Talent $talent, public bool $verified, public ?string $note = null) {}

    protected function message(object $notifiable): MailMessage
    {
        return $this->verified
            ? (new MailMessage)->subject('SKK Anda sudah terverifikasi')
                ->line('Admin Kabelota sudah mengecek nomor registrasi SKK Anda di situs LPJK dan datanya cocok dengan profil Anda.')
                ->line('Profil Anda sekarang memakai tanda SKK Terverifikasi dan muncul di filter "Hanya SKK terverifikasi".')
                ->action('Lihat Profil', route('talents.show', $this->talent))
            : (new MailMessage)->subject('SKK Anda belum bisa diverifikasi')
                ->line('Admin Kabelota belum bisa mencocokkan data SKK di profil Anda dengan situs LPJK.')
                ->line('Alasan: '.self::plain($this->note ?? '-'))
                ->line('Perbaiki data SKK (jabatan kerja, jenjang, nomor registrasi, atau masa berlaku), lalu simpan profil. Admin akan mengecek lagi.')
                ->action('Perbaiki Profil', route('profile.edit', ['langkah' => 3]));
    }
}
