<?php

namespace App\Notifications;

use App\Models\RecruitmentOffer;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Str;

class OfferAnswered extends KabelotaMail
{
    public function __construct(public RecruitmentOffer $offer) {}

    protected function message(object $notifiable): MailMessage
    {
        $name = Str::before($this->offer->talent->name, ',');
        $mail = (new MailMessage)->subject($this->offer->status === 'diterima'
            ? "{$name} tertarik dengan tawaran Anda"
            : "{$name} menolak tawaran Anda");

        return $this->offer->status === 'diterima'
            ? $mail->line("{$name} tertarik dengan tawaran untuk posisi **{$this->offer->position}**.")
                ->line('Langkah berikutnya: kirim tawaran kerja final dari halaman Tawaran Terkirim, lengkap dengan kontak HRD Anda. Nomor HP dan email talenta terbuka setelah ia mengambil tawaran itu.')
                ->action('Kirim Tawaran Kerja', route('company.offers'))
            : $mail->line("{$name} menolak tawaran untuk posisi **{$this->offer->position}**.")
                ->lineIf((bool) $this->offer->response_note, 'Catatan: "'.$this->offer->response_note.'"')
                ->action('Cari Talenta Lain', route('talents.index'));
    }
}
