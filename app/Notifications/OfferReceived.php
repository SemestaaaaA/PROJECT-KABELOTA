<?php

namespace App\Notifications;

use App\Models\RecruitmentOffer;
use Illuminate\Notifications\Messages\MailMessage;

class OfferReceived extends KabelotaMail
{
    public function __construct(public RecruitmentOffer $offer) {}

    protected function message(object $notifiable): MailMessage
    {
        $o = $this->offer;
        $mail = (new MailMessage)
            ->subject("Tawaran rekrut dari {$o->company_name}")
            ->line(self::plain($o->company_name).' menawarkan posisi **'.self::plain($o->position).'** kepada Anda.');

        return self::facts($mail, [
            'Perusahaan' => $o->company_name,
            'Posisi' => $o->position,
            'Mulai' => $o->start_date?->translatedFormat('j F Y'),
            'Durasi' => $o->duration,
        ])
            ->line('Nomor HP dan email Anda tetap tersembunyi sampai Anda mengambil tawaran kerja dari perusahaan ini.')
            ->action('Lihat dan Jawab Tawaran', route('talent.offers'));
    }
}
