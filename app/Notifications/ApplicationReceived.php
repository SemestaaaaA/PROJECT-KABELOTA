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
        $mail = (new MailMessage)
            ->subject("Pelamar baru: {$job->title}")
            ->line(self::plain(Str::before($talent->name, ',')).' melamar lowongan **'.self::plain($job->title).'**.');

        return self::facts($mail, [
            'Lowongan' => $job->title,
            'Pelamar' => Str::before($talent->name, ','),
            'Keahlian' => $talent->headline,
        ])
            ->action('Lihat Pelamar', route('company.applicants', $job));
    }
}
