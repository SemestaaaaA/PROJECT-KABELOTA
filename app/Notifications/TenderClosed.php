<?php

namespace App\Notifications;

use App\Models\Tender;
use App\Support\TenderClosing;
use Illuminate\Notifications\Messages\MailMessage;

/** To the company: its Tender Proyek closed by itself (every position filled, or the deadline passed), with the summary. */
class TenderClosed extends KabelotaMail
{
    public function __construct(public Tender $tender) {}

    protected function message(object $notifiable): MailMessage
    {
        $this->tender->loadMissing('positions');
        $summary = TenderClosing::summary($this->tender);
        $total = $summary['total'];
        $filled = $this->tender->status === 'ditutup';

        $mail = (new MailMessage)
            ->subject(($filled ? 'Tender selesai: ' : 'Tender kedaluwarsa: ').$this->tender->title)
            ->line($filled
                ? 'Semua posisi di Tender Proyek **'.self::plain($this->tender->title).'** sudah terisi, jadi tender ditutup otomatis.'
                : 'Masa tayang Tender Proyek **'.self::plain($this->tender->title).'** sudah habis, jadi tender ditutup dan lamaran yang masih terbuka diberi tahu dengan sopan.');

        $facts = ['Tender' => $this->tender->title, 'Terisi' => "{$total['filled']} dari {$total['quota']} orang"];
        foreach (array_diff_key($summary, ['total' => true]) as $group => $row) {
            $facts[Tender::GROUP_META[$group]['short'] ?? $group] = "{$row['filled']} dari {$row['quota']} orang";
        }

        return self::facts($mail, $facts)
            ->line('Daftar talenta yang direkrut dan invoice ada di tab Riwayat.')
            ->action('Lihat Riwayat Tender', route('company.tenders.show', $this->tender));
    }
}
