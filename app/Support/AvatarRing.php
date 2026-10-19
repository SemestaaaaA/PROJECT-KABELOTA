<?php

namespace App\Support;

use App\Models\Talent;
use Illuminate\Support\Facades\Storage;

/**
 * The optional ring badge around a talent's photo (like LinkedIn's #OpenToWork). The web draws it as an SVG over
 * the photo (components/avatar-ring); the PDF gets a PNG drawn here with GD, because dompdf cannot put text on a
 * path. The photo file itself is never changed. Text colours on the band keep at least 4.5:1 contrast.
 */
final class AvatarRing
{
    /** @var array<string, array{text: string, from: string, to: string, ink: string, label: string}> */
    public const VARIANTS = [
        'intern' => ['text' => '#INTERNREADY', 'from' => '#7CC8F2', 'to' => '#7CC8F2', 'ink' => '#0A2540', 'label' => 'Lencana #InternReady: mahasiswa yang terbuka untuk magang'],
        'hmts' => ['text' => '#OPENTOWORK', 'from' => '#F5B800', 'to' => '#F28A1E', 'ink' => '#111113', 'label' => 'Lencana #OpenToWork: alumni anggota HMTS yang terbuka untuk pekerjaan'],
        'open' => ['text' => '#OPENTOWORK', 'from' => '#8EDB9B', 'to' => '#8EDB9B', 'ink' => '#0E3B1C', 'label' => 'Lencana #OpenToWork: alumni yang terbuka untuk pekerjaan'],
    ];

    /** @return array{text: string, from: string, to: string, ink: string, label: string}|null */
    public static function for(Talent $talent): ?array
    {
        return $talent->showsRing() ? self::VARIANTS[$talent->ringVariant()] : null;
    }

    /**
     * Round photo (or initials) with the ring when it shows, as a PNG data URI for the PDF.
     * Drawn at 2x and scaled down, so edges stay smooth.
     */
    public static function pngDataUri(Talent $talent, int $size = 240): string
    {
        $ring = self::for($talent);
        $big = $size * 2;
        $img = imagecreatetruecolor($big, $big);
        imagealphablending($img, false);
        imagesavealpha($img, true);
        imagefill($img, 0, 0, imagecolorallocatealpha($img, 0, 0, 0, 127));
        imagealphablending($img, true);
        $c = $big / 2;
        $inner = $ring ? (int) round($big * 0.37) : $c;

        if ($ring) {
            [$r, $g, $b] = self::rgb($ring['from']);
            imagefilledellipse($img, (int) $c, (int) $c, $big, $big, imagecolorallocatealpha($img, $r, $g, $b, 112));
            imagealphablending($img, false); // overlapping slices replace each other instead of stacking alpha
            // Same look as the SVG: the band over 220 degrees, turned 36 degrees, mirrored so the solid end is on the left, fading from solid (under the
            // text) to transparent, one slice per step. Approximate, not identical to the web version.
            for ($i = 0; $i < 22; $i++) {
                [$r, $g, $b] = self::mix($ring['to'], $ring['from'], 1 - $i / 21);
                $alpha = (int) round(127 * ($i / 21)); // slice 0 is the arc's right end (transparent); the solid end is on the left
                $start = (15 + $i * 10) % 360;
                imagefilledarc($img, (int) $c, (int) $c, $big, $big, $start, $start + 11, imagecolorallocatealpha($img, $r, $g, $b, $alpha), IMG_ARC_PIE);
            }
            imagealphablending($img, true);
        }

        // Photo (square WebP from ImageStore) or initials, clipped to a circle.
        $disc = imagecreatetruecolor($inner * 2, $inner * 2);
        $photo = $talent->photo_path && Storage::disk('public')->exists($talent->photo_path)
            ? @imagecreatefromstring((string) Storage::disk('public')->get($talent->photo_path)) : false;
        if ($photo) {
            $edge = min(imagesx($photo), imagesy($photo));
            imagecopyresampled($disc, $photo, 0, 0, (int) ((imagesx($photo) - $edge) / 2), (int) ((imagesy($photo) - $edge) / 2), $inner * 2, $inner * 2, $edge, $edge);
        } else {
            imagefill($disc, 0, 0, imagecolorallocate($disc, 17, 17, 19));
            $font = self::font();
            $text = $talent->initials();
            $fs = $inner * 0.62;
            $box = imagettfbbox($fs, 0, $font, $text);
            imagettftext($disc, $fs, 0, (int) ($inner - ($box[2] - $box[0]) / 2), (int) ($inner + $fs / 2), imagecolorallocate($disc, 245, 184, 0), $font, $text);
        }
        $ringGap = $ring ? (int) round($big * 0.02) : 0;
        $white = imagecolorallocate($img, 255, 255, 255);
        for ($y = 0; $y < $inner * 2; $y++) {
            for ($x = 0; $x < $inner * 2; $x++) {
                $d = sqrt(($x - $inner + .5) ** 2 + ($y - $inner + .5) ** 2);
                if ($d <= $inner - $ringGap) {
                    imagesetpixel($img, (int) ($c - $inner + $x), (int) ($c - $inner + $y), imagecolorat($disc, $x, $y));
                } elseif ($ring && $d <= $inner) {
                    imagesetpixel($img, (int) ($c - $inner + $x), (int) ($c - $inner + $y), $white);
                }
            }
        }

        if ($ring) {
            self::arcText($img, $ring['text'], $c, ($big / 2 + $inner) / 2, self::rgb($ring['ink']), $big * 0.052);
        }

        $out = imagecreatetruecolor($size, $size);
        imagealphablending($out, false);
        imagesavealpha($out, true);
        imagefill($out, 0, 0, imagecolorallocatealpha($out, 0, 0, 0, 127));
        imagecopyresampled($out, $img, 0, 0, 0, 0, $size, $size, $big, $big);
        ob_start();
        imagepng($out);

        return 'data:image/png;base64,'.base64_encode((string) ob_get_clean());
    }

    /** Letters along the lower arc of a circle, reading left to right, centred about 28 degrees below 9 o'clock. */
    private static function arcText(\GdImage $img, string $text, float $c, float $radius, array $ink, float $fs): void
    {
        $font = self::font();
        $color = imagecolorallocate($img, ...$ink);
        $spacing = $fs * 0.18;
        $widths = array_map(fn ($ch) => (($b = imagettfbbox($fs, 0, $font, $ch))[2] - $b[0]) + $spacing, mb_str_split($text));
        $baseline = $radius + $fs * 0.36; // the letters stand inwards, so the baseline sits outside the middle line
        // Angles in screen degrees (clockwise from 3 o'clock); the text runs from left to right, so the angle drops.
        $phi = 152 + rad2deg(array_sum($widths) / $baseline) / 2; // text centre at 38% of the arc, on the left, turned 36 degrees
        foreach (mb_str_split($text) as $i => $ch) {
            $x = $c + $baseline * cos(deg2rad($phi));
            $y = $c + $baseline * sin(deg2rad($phi));
            imagettftext($img, $fs, 90 - $phi, (int) round($x), (int) round($y), $color, $font, $ch);
            $phi -= rad2deg($widths[$i] / $baseline);
        }
    }

    private static function font(): string
    {
        return base_path('vendor/dompdf/dompdf/lib/fonts/DejaVuSans-Bold.ttf');
    }

    /** @return array{int, int, int} */
    private static function rgb(string $hex): array
    {
        return array_map('hexdec', str_split(ltrim($hex, '#'), 2));
    }

    /** @return array{int, int, int} */
    private static function mix(string $from, string $to, float $t): array
    {
        $a = self::rgb($from);
        $b = self::rgb($to);

        return [(int) round($a[0] + ($b[0] - $a[0]) * $t), (int) round($a[1] + ($b[1] - $a[1]) * $t), (int) round($a[2] + ($b[2] - $a[2]) * $t)];
    }
}
