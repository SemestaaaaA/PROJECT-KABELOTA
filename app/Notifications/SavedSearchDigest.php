<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

/** New talents for one saved search (SavedSearchAlerts): name and headline only, never contact data. */
class SavedSearchDigest extends KabelotaMail
{
    /** @param list<array{name: string, headline: string}> $talents */
    public function __construct(public string $searchName, public string $url, public array $talents, public int $total) {}

    protected function message(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject("{$this->total} talenta baru untuk pencarian \"{$this->searchName}\"")
            ->line("Ada **{$this->total} talenta baru** yang cocok dengan pencarian tersimpan **".self::plain($this->searchName).'**.');

        if ($this->total > count($this->talents)) {
            $mail->line('Berikut '.count($this->talents).' yang terbaru:');
        }
        foreach ($this->talents as $talent) {
            $mail->line('**'.self::plain($talent['name']).'**'.($talent['headline'] !== '' ? ', '.self::plain($talent['headline']) : ''));
        }

        return $mail
            ->action('Lihat hasil pencarian', $this->url)
            ->line('Kontak talenta terbuka setelah talenta menerima tawaran rekrut Anda. Atur email ini di halaman Pencarian Tersimpan.');
    }
}
