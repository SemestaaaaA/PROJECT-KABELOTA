<?php

namespace App\Notifications;

use App\Models\JobApplication;
use Illuminate\Notifications\Messages\MailMessage;

/** To a talent: their application to a Tender Proyek position closed because the position filled or the tender closed. */
class TenderApplicationClosed extends KabelotaMail
{
    public function __construct(public JobApplication $application) {}

    protected function message(object $notifiable): MailMessage
    {
        $job = $this->application->jobPosting;
        $tender = $job?->tender;

        return (new MailMessage)
            ->subject("Lamaran {$job?->title} ditutup")
            ->line('Lamaran Anda untuk posisi **'.self::plain($job?->title).'**'.($tender ? ' di Tender Proyek **'.self::plain($tender->title).'**' : '').' sudah ditutup.')
            ->line(self::plain($this->application->company_note))
            ->line('Masih ada tender dan lowongan lain yang bisa Anda coba.')
            ->action('Lihat Lamaran Saya', route('talent.applications'));
    }
}
