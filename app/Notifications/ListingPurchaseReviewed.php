<?php

namespace App\Notifications;

use App\Models\ProfileListingPurchase;
use App\Support\JobPrices;
use App\Support\PaidListing;
use Illuminate\Notifications\Messages\MailMessage;

/** Result of the admin transfer check for a listing package (paid_listing). */
class ListingPurchaseReviewed extends KabelotaMail
{
    public function __construct(public ProfileListingPurchase $purchase) {}

    protected function message(object $notifiable): MailMessage
    {
        $p = $this->purchase;

        return $p->status === 'disetujui'
            ? self::facts((new MailMessage)->subject("{$p->quantity} kredit tayang sudah masuk")
                ->line('Pembayaran paket tayang Anda sudah dicek admin Kabelota.')
                ->line('Tekan Tayangkan sekarang kapan saja. Tiap kredit menayangkan profil Anda selama '.PaidListing::days().' hari, dan kredit tidak kedaluwarsa.')
                ->action('Buka Tayang Profil', route('talent.listing')), [
                    'Kredit' => $p->quantity.' kredit',
                    'Dibayar' => JobPrices::rupiah($p->price),
                ])
            : (new MailMessage)->subject('Pembayaran paket tayang belum bisa diterima')
                ->line('Admin Kabelota belum bisa mencocokkan bukti transfer paket tayang Anda.')
                ->line('Alasan: '.self::plain($p->reject_reason ?? '-'))
                ->line('Kalau dana sudah terpotong, balas lewat halaman Kontak dengan menyebut tanggal transfer. Anda juga bisa mengirim bukti baru.')
                ->action('Buka Tayang Profil', route('talent.listing'));
    }
}
