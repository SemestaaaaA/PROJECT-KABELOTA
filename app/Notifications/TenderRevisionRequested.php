<?php

namespace App\Notifications;

use App\Models\Tender;
use Illuminate\Notifications\Messages\MailMessage;

/** Tender Proyek perlu revisi: the company edits and sends again without paying again. */
class TenderRevisionRequested extends KabelotaMail
{
    public function __construct(public Tender $tender) {}

    protected function message(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject("Tender perlu revisi: {$this->tender->title}")
            ->line('Admin Kabelota meminta perbaikan pada tender **'.self::plain($this->tender->title).'** sebelum tayang.')
            ->line('Catatan admin: '.self::plain($this->tender->revision_note))
            ->line('Perbaiki tender, lalu kirim lagi. Anda tidak perlu membayar ulang.');

        return self::facts($mail, [
            'Tender' => $this->tender->title,
            'Proyek' => $this->tender->project_name,
        ])
            ->action('Perbaiki Tender', route('company.tenders.edit', $this->tender));
    }
}
