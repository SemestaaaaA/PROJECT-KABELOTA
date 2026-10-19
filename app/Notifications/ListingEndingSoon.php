<?php

namespace App\Notifications;

use App\Models\ProfileListing;
use Illuminate\Notifications\Messages\MailMessage;

/** Day 12 of a 14-day paid listing (paid_listing). */
class ListingEndingSoon extends KabelotaMail
{
    public function __construct(public ProfileListing $listing) {}

    protected function message(object $notifiable): MailMessage
    {
        return self::facts((new MailMessage)->subject('Masa tayang profil Anda segera berakhir')
            ->line('Profil Anda masih tampil paling atas di pencarian talenta dengan lencana Tayang.')
            ->line('Setelah masa tayang selesai, profil tetap tampil seperti biasa. Anda bisa memakai kredit berikutnya untuk tayang lagi.')
            ->action('Buka Tayang Profil', route('talent.listing')), [
                'Berakhir' => $this->listing->ends_at->translatedFormat('j F Y, H.i'),
                'Sisa kredit' => ($this->listing->talent?->listing_credits ?? 0).' kredit',
            ]);
    }
}
