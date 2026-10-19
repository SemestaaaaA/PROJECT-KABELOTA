<?php

namespace App\Notifications;

use App\Models\Testimonial;
use Illuminate\Notifications\Messages\MailMessage;

/** Result of the admin check of a self-submitted testimonial. */
class TestimonialReviewed extends KabelotaMail
{
    public function __construct(public Testimonial $testimonial) {}

    protected function message(object $notifiable): MailMessage
    {
        return $this->testimonial->status === 'disetujui'
            ? (new MailMessage)->subject('Testimoni Anda sudah tayang')
                ->line('Terima kasih sudah berbagi pengalaman. Testimoni Anda sudah disetujui admin dan tampil di halaman Testimoni.')
                ->action('Lihat Testimoni', route('testimonials'))
            : (new MailMessage)->subject('Testimoni Anda belum bisa tayang')
                ->line('Admin Kabelota belum bisa menayangkan testimoni Anda.')
                ->line('Alasan: '.self::plain($this->testimonial->reject_reason ?? '-'))
                ->line('Anda bisa menyunting dan mengirim ulang kapan saja.')
                ->action('Sunting Testimoni', route('testimonials.write'));
    }
}
