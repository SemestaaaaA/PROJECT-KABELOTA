<?php

namespace App\Notifications;

use App\Models\CompanyMember;
use Illuminate\Notifications\Messages\MailMessage;

/** Invitation to join a company team (company_members). Sent to an email address, maybe without an account yet. */
class TeamInvitation extends KabelotaMail
{
    public function __construct(public string $companyName, public string $ownerName, public string $url) {}

    protected function message(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject("Undangan bergabung dengan tim {$this->companyName} di Kabelota")
            ->line('**'.self::plain($this->ownerName).'** mengundang Anda bergabung dengan tim **'.self::plain($this->companyName).'** di Kabelota.')
            ->line('Sebagai anggota tim, Anda bisa mengelola lowongan, pelamar, tawaran rekrut, dan Tender Proyek perusahaan ini.');

        return self::facts($mail, ['Perusahaan' => $this->companyName, 'Berlaku' => CompanyMember::EXPIRES_DAYS.' hari'])
            ->action('Terima undangan', $this->url)
            ->line('Belum punya akun? Anda cukup membuat kata sandi di halaman undangan. Abaikan email ini bila Anda tidak mengenal pengirimnya.');
    }
}
