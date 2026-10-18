<?php

namespace App\Notifications;

use App\Models\JobApplication;
use App\Models\RecruitmentOffer;
use Illuminate\Notifications\Messages\MailMessage;

class JobOfferReceived extends KabelotaMail
{
    public function __construct(public RecruitmentOffer|JobApplication $record) {}

    protected function message(object $notifiable): MailMessage
    {
        $r = $this->record;
        $start = $r->job_offer_start_date?->translatedFormat('j F Y');

        $mail = (new MailMessage)
            ->subject("Tawaran kerja dari {$r->companyName()}: {$r->job_offer_position}")
            ->line(self::plain($r->companyName()).' mengirim tawaran kerja final untuk Anda.');

        return self::facts($mail, [
            'Perusahaan' => $r->companyName(),
            'Posisi' => $r->job_offer_position,
            'Mulai kerja' => $start,
            'Batas jawab' => $r->job_offer_expires_at->translatedFormat('j F Y'),
        ])
            ->lineIf(filled($r->job_offer_note), 'Catatan perusahaan: "'.self::plain($r->job_offer_note).'"')
            ->lineIf($r->typeKey() === 'lamaran', 'Nomor HP dan email Anda tetap tersembunyi dan baru terbuka untuk perusahaan ini setelah Anda mengambil tawaran.')
            ->line('Kalau Anda mengambilnya, proses Anda dengan perusahaan lain ditutup otomatis. Tanpa jawaban sampai batas jawab, tawaran ini kedaluwarsa.')
            ->action('Jawab Tawaran Kerja', route($r->talentInboxRoute()));
    }
}
