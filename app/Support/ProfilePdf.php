<?php

namespace App\Support;

use App\Models\Talent;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/**
 * "Unduh profil PDF" for the talent herself, in the Kabelota style (black band, yellow stripe, round photo with the
 * ring when it shows). Never contains contact data, documents, the SKK registration number or the barcode.
 * Expects certifications, projects and educations loaded.
 */
final class ProfilePdf
{
    public static function html(Talent $talent): string
    {
        return view('pdf.profile', [
            'talent' => $talent,
            'avatar' => AvatarRing::pngDataUri($talent),
            'ring' => AvatarRing::for($talent),
        ])->render();
    }

    public static function download(Talent $talent): Response
    {
        $pdf = Pdf::loadHTML(self::html($talent))
            ->setPaper('a4')
            ->setOption(['isFontSubsettingEnabled' => true, 'isJavascriptEnabled' => false, 'isRemoteEnabled' => false, 'defaultFont' => 'DejaVu Sans'])
            ->output();

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="profil-'.Str::slug(Str::before($talent->name, ',')).'.pdf"',
            'Cache-Control' => 'private, no-store',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }
}
