<?php

namespace App\Notifications;

use App\Models\Tender;
use Illuminate\Notifications\Messages\MailMessage;

/** Tender Proyek ditolak, with the admin's reason. */
class TenderRejected extends KabelotaMail
{
    public function __construct(public Tender $tender) {}

    protected function message(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject("Tender belum bisa tayang: {$this->tender->title}")
            ->line('Admin Kabelota belum bisa menayangkan tender **'.self::plain($this->tender->title).'**.')
            ->line('Alasan: '.self::plain($this->tender->reject_reason))
            ->line('Untuk pertanyaan atau pengembalian dana, hubungi admin Kabelota lewat halaman Kontak.');

        return self::facts($mail, [
            'Tender' => $this->tender->title,
            'Proyek' => $this->tender->project_name,
        ])
            ->action('Lihat Tender', route('company.tenders.show', $this->tender));
    }
}
