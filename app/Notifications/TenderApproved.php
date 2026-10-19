<?php

namespace App\Notifications;

use App\Models\Tender;
use Illuminate\Notifications\Messages\MailMessage;

/** Tender Proyek disetujui: tayang sampai closes_at. */
class TenderApproved extends KabelotaMail
{
    public function __construct(public Tender $tender, public int $headcount) {}

    protected function message(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject("Tender tayang: {$this->tender->title}")
            ->line('Pembayaran dan persyaratan kualifikasi Anda sudah diperiksa. Tender **'.self::plain($this->tender->title).'** sudah tayang dan talenta bisa melamar per posisi.');

        return self::facts($mail, [
            'Tender' => $this->tender->title,
            'Proyek' => $this->tender->project_name,
            'Posisi' => $this->headcount.' orang',
            'Tayang sampai' => $this->tender->closes_at?->translatedFormat('j F Y'),
        ])
            ->action('Lihat Tender', route('company.tenders.show', $this->tender));
    }
}
