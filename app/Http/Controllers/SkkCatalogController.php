<?php

namespace App\Http\Controllers;

use App\Support\SkkCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Daftar jabatan SKK untuk kotak pencarian di form profil. Publik, statis, di-cache browser satu hari. */
class SkkCatalogController extends Controller
{
    public function __invoke(Request $request): JsonResponse|Response
    {
        $etag = '"'.SkkCatalog::version().'"';
        $headers = ['Cache-Control' => 'public, max-age=86400', 'ETag' => $etag];
        if ($request->header('If-None-Match') === $etag) {
            return response('', 304, $headers);
        }

        return response()->json(SkkCatalog::rows(), 200, $headers, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
