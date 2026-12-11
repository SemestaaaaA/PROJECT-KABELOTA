<?php

namespace App\Notifications;

use App\Models\JobPosting;
use Illuminate\Notifications\Messages\MailMessage;

/** Lowongan perlu revisi: the company edits and sends again without paying again. */
class JobRevisionRequested extends KabelotaMail
{
    public function __construct(public JobPosting $job) {}

    protected function message(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject("Lowongan perlu revisi: {$this->job->title}")
            ->line('Admin Kabelota meminta perbaikan pada lowongan **'.self::plain($this->job->title).'** sebelum tayang.')
            ->line('Catatan admin: '.self::plain($this->job->revision_note))
            ->line('Perbaiki lowongan, lalu kirim lagi. Anda tidak perlu membayar ulang.');

        return self::facts($mail, ['Lowongan' => $this->job->title, 'Lokasi' => $this->job->location])
            ->action('Perbaiki Lowongan', route('jobs.posting.revise', $this->job));
    }
}
