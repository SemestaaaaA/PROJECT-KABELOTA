<?php

namespace App\Notifications;

use App\Models\JobApplication;
use App\Models\RecruitmentOffer;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Str;

class JobOfferAnswered extends KabelotaMail
{
    public function __construct(public RecruitmentOffer|JobApplication $record) {}

    protected function message(object $notifiable): MailMessage
    {
        $r = $this->record;
        $name = Str::before($r->talent->name, ',');

        if ($r->status === 'diambil') {
            $mail = (new MailMessage)
                ->subject("{$name} mengambil tawaran kerja Anda")
                ->line(self::plain($name).' menerima tawaran kerja untuk posisi **'.self::plain($r->job_offer_position).'**.');

            return self::facts($mail, [
                'Talenta' => $name,
                'Posisi' => $r->job_offer_position,
                'Mulai kerja' => $r->job_offer_start_date?->translatedFormat('j F Y'),
            ])
                ->line('Hubungi talenta untuk langkah berikutnya. Nomor HP dan emailnya ada di Kabelota.')
                ->action('Lihat Detail', $r->companyInboxUrl());
        }

        return (new MailMessage)
            ->subject("{$name} menolak tawaran kerja Anda")
            ->line(self::plain($name).' menolak tawaran kerja untuk posisi **'.self::plain($r->job_offer_position).'**.')
            ->lineIf(filled($r->closed_note), 'Alasan: "'.self::plain($r->closed_note).'"')
            ->action('Cari Talenta Lain', route('talents.index'));
    }
}
