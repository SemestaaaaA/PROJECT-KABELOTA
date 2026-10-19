<?php

namespace App\Notifications;

use App\Models\ProfileListing;
use Illuminate\Notifications\Messages\MailMessage;

/** A paid listing ended (paid_listing). The profile stays visible without the boost. */
class ListingEnded extends KabelotaMail
{
    public function __construct(public ProfileListing $listing) {}

    protected function message(object $notifiable): MailMessage
    {
        $credits = (int) ($this->listing->talent?->listing_credits ?? 0);

        return (new MailMessage)->subject('Masa tayang profil Anda sudah selesai')
            ->line('Masa tayang profil Anda berakhir pada '.$this->listing->ends_at->translatedFormat('j F Y, H.i').'.')
            ->line('Profil Anda tetap tampil di pencarian talenta, tanpa lencana Tayang dan tanpa urutan teratas.')
            ->line($credits > 0 ? "Anda masih punya {$credits} kredit tayang. Tayangkan lagi kapan saja." : 'Kredit tayang Anda sudah habis. Beli paket baru untuk tayang lagi.')
            ->action('Buka Tayang Profil', route('talent.listing'));
    }
}
