<?php

namespace App\Http\Controllers;

use App\Models\TenderInfo;
use App\Support\ListQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Papan Info Tender (publik): paket pengadaan Sulawesi Tengah dari SIRUP LKPP. Hanya informasi. */
class TenderInfoController extends Controller
{
    public function index(Request $request): View
    {
        $list = new ListQuery($request);
        $years = TenderInfo::published()->distinct()->orderByDesc('tahun_anggaran')->pluck('tahun_anggaran')->map(fn ($y) => (string) $y)->all();
        $filters = [
            'q' => $list->search('q', 100),
            'lokasi' => $list->choice('lokasi', TenderInfo::LOKASI),
            'jenis' => $list->choice('jenis', TenderInfo::JENIS),
            'metode' => $list->choice('metode', TenderInfo::METODE),
            'tahun' => $list->choice('tahun', $years),
        ];

        $infos = TenderInfo::published()
            ->when($filters['q'] !== '', fn (Builder $q) => $q->where(fn (Builder $w) => ListQuery::whereContains(
                ListQuery::whereContains(ListQuery::whereContains($w, 'nama_paket', $filters['q']), 'instansi', $filters['q'], 'or'), 'satuan_kerja', $filters['q'], 'or')))
            ->when($filters['lokasi'], fn (Builder $q, string $v) => $q->where('lokasi', $v))
            ->when($filters['jenis'], fn (Builder $q, string $v) => $q->where('jenis_pengadaan', $v))
            ->when($filters['metode'], fn (Builder $q, string $v) => $q->where('metode_pemilihan', $v))
            ->when($filters['tahun'], fn (Builder $q, string $v) => $q->where('tahun_anggaran', (int) $v))
            ->orderByDesc('tahun_anggaran')->orderByDesc('updated_at')->orderByDesc('id')
            ->paginate(20)->withQueryString();

        return view('info-tender.index', [
            'infos' => $infos, 'filters' => $filters, 'years' => $years,
            'updatedAt' => TenderInfo::published()->max('updated_at'),
        ]);
    }
}
