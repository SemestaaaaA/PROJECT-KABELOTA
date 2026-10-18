<?php

namespace App\Notifications;

use App\Models\Tender;
use Illuminate\Notifications\Messages\MailMessage;

/** Summary of new applicants to one Tender Proyek (TenderDigest): one email per tender per 6 hours at most. */
class TenderApplicantsDigest extends KabelotaMail
{
    /** @param array<string, int> $counts new applicants per position title */
    public function __construct(public Tender $tender, public array $counts) {}

    protected function message(object $notifiable): MailMessage
    {
        $total = array_sum($this->counts);
        $mail = (new MailMessage)
            ->subject("{$total} pelamar baru di Tender {$this->tender->title}")
            ->line("Ada **{$total} pelamar baru** di Tender Proyek **".self::plain($this->tender->title).'**. Rinciannya per posisi:');

        return self::facts($mail, array_map(fn (int $n) => $n.' pelamar baru', $this->counts))
            ->action('Lihat Tender', route('company.tenders.show', $this->tender));
    }
}
