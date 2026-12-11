<?php

namespace App\Notifications;

use App\Models\JobPosting;
use Illuminate\Notifications\Messages\MailMessage;

/** Lowongan ditolak (final). A credit-paid posting gets its credit back through JobPosting's model events. */
class JobPostingRejected extends KabelotaMail
{
    public function __construct(public JobPosting $job) {}

    protected function message(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject("Lowongan ditolak: {$this->job->title}")
            ->line('Admin Kabelota tidak dapat menayangkan lowongan **'.self::plain($this->job->title).'**.')
            ->line('Alasan: '.self::plain($this->job->reject_reason ?: 'Hubungi admin Kabelota untuk keterangan lebih lanjut.'))
            ->lineIf($this->job->paid_with_credit, 'Kredit lowongan yang dipakai sudah dikembalikan ke akun perusahaan Anda.')
            ->line('Anda bisa memasang lowongan baru kapan saja.');

        return self::facts($mail, ['Lowongan' => $this->job->title, 'Lokasi' => $this->job->location])
            ->action('Lihat Lowongan Saya', route('company.jobs', ['tab' => 'riwayat']));
    }
}
