<?php

namespace App\Support;

use App\Models\Tender;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

/**
 * "Laporan penutupan tender" PDF for the owning company, in the Kabelota style (like the invoice). Generated on
 * demand from the tender and its positions, only for a closed tender (ditutup or kedaluwarsa). No file is stored.
 */
final class TenderReport
{
    public const CLOSED = ['ditutup', 'kedaluwarsa'];

    public static function number(Tender $tender): string
    {
        return sprintf('LTP-%d-%04d', $tender->created_at->year, $tender->id);
    }

    public static function html(Tender $tender): string
    {
        $tender->loadMissing('company.user', 'positions');

        return view('pdf.tender-report', [
            'tender' => $tender,
            'number' => self::number($tender),
            'summary' => TenderClosing::summary($tender),
        ])->render();
    }

    public static function download(Tender $tender): Response
    {
        $pdf = Pdf::loadHTML(self::html($tender))
            ->setPaper('a4')
            ->setOption(['isFontSubsettingEnabled' => true, 'isJavascriptEnabled' => false, 'isRemoteEnabled' => false, 'defaultFont' => 'DejaVu Sans'])
            ->output();

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.self::number($tender).'.pdf"',
            'Cache-Control' => 'private, no-store',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }
}
