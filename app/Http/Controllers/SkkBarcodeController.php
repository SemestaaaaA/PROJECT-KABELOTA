<?php

namespace App\Http\Controllers;

use App\Models\Certification;
use App\Support\SkkBarcode;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** The decrypted SKK barcode image for the viewers SkkBarcode::canView allows; a 404 for everyone else. */
class SkkBarcodeController extends Controller
{
    public function __invoke(Request $request, Certification $certification): Response
    {
        $certification->loadMissing('talent');
        abort_unless(SkkBarcode::canView($request->user(), $certification), 404);
        $bytes = SkkBarcode::read($certification) ?? abort(404);

        return response($bytes, 200, [
            'Content-Type' => $certification->barcode_mime ?: 'image/png',
            'Content-Disposition' => 'inline; filename="barcode-skk"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }
}
