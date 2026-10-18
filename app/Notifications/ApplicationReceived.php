<?php

namespace App\Notifications;

use App\Models\JobApplication;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Str;

class ApplicationReceived extends KabelotaMail
{
    public function __construct(public JobApplication $application) {}

    protected function message(object $notifiable): MailMessage
    {
        $job = $this->application->jobPosting;

        $talent = $this->application->talent;
        // Tender Proyek position: the per-position applicants page comes with W4, so link to the tender for now.
        $tender = $job->tender_id ? $job->tender : null;
        $mail = (new MailMessage)
            ->subject("Pelamar baru: {$job->title}")
            ->line(self::plain(Str::before($talent->name, ',')).($tender ? ' melamar posisi **'.self::plain($job->title).'** di Tender Proyek **'.self::plain($tender->title).'**.' : ' melamar lowongan **'.self::plain($job->title).'**.'));

        return self::facts($mail, [
            $tender ? 'Posisi' : 'Lowongan' => $job->title,
            'Pelamar' => Str::before($talent->name, ','),
            'Keahlian' => $talent->headline,
        ])
            ->action($tender ? 'Lihat Tender' : 'Lihat Pelamar', $tender ? route('company.tenders.show', $tender) : route('company.applicants', $job));
    }
}
