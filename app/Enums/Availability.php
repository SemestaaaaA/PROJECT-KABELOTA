<?php

namespace App\Enums;

enum Availability: string
{
    case Tersedia = 'tersedia';
    case TerikatKontrak = 'terikat_kontrak';
    case TidakTersedia = 'tidak_tersedia';

    public function label(): string
    {
        return match ($this) {
            self::Tersedia => 'Tersedia',
            self::TerikatKontrak => 'Terikat kontrak',
            self::TidakTersedia => 'Tidak tersedia',
        };
    }

    /** Only an available talent gets new recruitment offers or job offers. */
    public function acceptsOffers(): bool
    {
        return $this === self::Tersedia;
    }

    /** Short reason shown next to a disabled offer button. */
    public function offerBlockedReason(): ?string
    {
        return match ($this) {
            self::Tersedia => null,
            self::TerikatKontrak => 'Sedang terikat kontrak',
            self::TidakTersedia => 'Sedang tidak menerima tawaran',
        };
    }

    /** Message for the 422 response when an offer is refused. */
    public function offerRefusedMessage(): ?string
    {
        return match ($this) {
            self::Tersedia => null,
            self::TerikatKontrak => 'Talenta ini sedang terikat kontrak, jadi belum bisa menerima tawaran baru.',
            self::TidakTersedia => 'Talenta ini sedang tidak menerima tawaran.',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Tersedia => 'b-avail',
            self::TerikatKontrak => 'b-contract',
            self::TidakTersedia => 'b-off',
        };
    }
}
