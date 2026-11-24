<?php

namespace App\Support;

use App\Models\Company;
use App\Models\JobCreditPurchase;
use App\Models\JobPosting;
use App\Models\ProfileListingPurchase;
use App\Models\Tender;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonInterface;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Invoice for a job posting (INV-{year}-{id}), a credit bundle (INV-K-{year}-{id}) or a Tender Proyek
 * (INV-T-{year}-{id}) or a talent's listing package (INV-L-{year}-{id}), rendered from one template
 * (resources/views/pdf/invoice.blade.php). The total is always the price stored on the row when it was created,
 * never recomputed from today's price list.
 */
final class Invoice
{
    public const STATUSES = [
        'menunggu_pembayaran' => 'Menunggu pembayaran',
        'menunggu_verifikasi' => 'Menunggu verifikasi',
        'lunas' => 'Lunas',
        'ditolak' => 'Ditolak',
        'dibatalkan' => 'Dibatalkan',
    ];

    /**
     * @param  list<array{label: string, detail: ?string, amount: ?int}>  $lines  amount null: part of the total,
     *                                                                            no own figure (see $itemized)
     */
    private function __construct(
        public readonly string $number,
        public readonly string $title,
        public readonly string $subject,
        public readonly CarbonInterface $date,
        public readonly ?Company $company,
        public readonly array $lines,
        public readonly int $total,
        public readonly string $status,
        public readonly bool $paidWithCredit,
        public readonly bool $itemized,
        public readonly ?string $paymentNote = null,
        /** Bill-to for a buyer that is not a company (a talent): name, city, email. */
        public readonly ?array $billTo = null,
    ) {}

    public static function forJob(JobPosting $job): self
    {
        $job->loadMissing('company.user');
        $total = $job->paidPrice();
        $base = JobPrices::days((string) $job->package);
        $days = $job->daysOnAir();
        $extraDays = max(0, $days - $base);

        if ($job->free_trial) {
            $lines = [['label' => 'Gratis (masa coba Kabelota)', 'detail' => 'Paket '.$job->packageLabel().', '.$days.' hari tayang', 'amount' => 0]];
            $itemized = true;
        } elseif ($job->paid_with_credit) {
            $lines = [['label' => 'Dibayar dengan 1 kredit lowongan', 'detail' => 'Paket '.$job->packageLabel().', '.$days.' hari tayang', 'amount' => 0]];
            $itemized = true;
        } else {
            // The posting only stores its total. Today's rates rebuild the per-line amounts when they still add up
            // to it; after a price change the lines are listed without their own figures and the total stays.
            $package = JobPrices::package((string) $job->package);
            $rate = JobPrices::extraDay();
            $featured = $job->is_featured ? JobPrices::featured() : 0;
            $itemized = $package + $extraDays * $rate + $featured === $total;

            $lines = [['label' => 'Paket '.$job->packageLabel(), 'detail' => $base.' hari tayang', 'amount' => $itemized ? $package : null]];
            if ($extraDays > 0) {
                $lines[] = ['label' => 'Tambahan hari tayang', 'detail' => $itemized ? $extraDays.' hari x '.JobPrices::rupiah($rate) : $extraDays.' hari', 'amount' => $itemized ? $extraDays * $rate : null];
            }
            if ($job->is_featured) {
                $lines[] = ['label' => 'Lowongan Disorot', 'detail' => 'Tampil paling atas selama masa tayang', 'amount' => $itemized ? $featured : null];
            }
        }

        $status = match (true) {
            $job->status === 'ditolak' => 'ditolak',
            $job->paid_with_credit, $job->free_trial, in_array($job->status, ['aktif', 'ditutup'], true) => 'lunas',
            filled($job->payment_proof_path) => 'menunggu_verifikasi',
            default => 'menunggu_pembayaran',
        };

        return new self(
            number: sprintf('INV-%d-%04d', $job->created_at->year, $job->id),
            title: 'Pemasangan lowongan',
            subject: $job->title,
            date: $job->created_at,
            company: $job->company,
            lines: $lines,
            total: $total,
            status: $status,
            paidWithCredit: (bool) $job->paid_with_credit,
            itemized: $itemized,
        );
    }

    /**
     * Tender Proyek (war_tender): INV-T-{year}-{id}. Once sent the total is the stored price, never recomputed;
     * a draft shows today's quote. Lines are rebuilt from today's rates when they still add up to it, like forJob.
     */
    public static function forTender(Tender $tender): self
    {
        $tender->loadMissing(['company.user', 'positions']);
        // Sent: the stored price. A draft (not paid yet): today's quote, the same figure its page shows.
        $total = $tender->isPaid() ? (int) $tender->price : JobPrices::tenderQuote($tender->headcount(), $tender->days)['total'];
        $size = JobPrices::tenderBlockSize();
        $covered = (int) ($tender->paid_positions ?: max(1, (int) ceil(max(1, $tender->headcount()) / $size)) * $size);
        $blocks = max(0, (int) ceil($covered / $size) - 1);
        $base = JobPrices::tenderDays();
        $extraDays = max(0, (int) $tender->days - $base);
        $price = JobPrices::tenderPrice();
        $blockPrice = JobPrices::tenderExtraBlock();
        $rate = JobPrices::extraDay();
        $itemized = $price + $blocks * $blockPrice + $extraDays * $rate === $total;

        $lines = [['label' => "Paket Tender Proyek sampai {$size} posisi", 'detail' => $tender->title.' · '.$base.' hari tayang · '.$tender->headcount().' posisi diminta', 'amount' => $itemized ? $price : null]];
        if ($blocks > 0) {
            $lines[] = ['label' => 'Tambahan '.$blocks.' x '.$size.' posisi', 'detail' => $itemized ? $blocks.' blok x '.JobPrices::rupiah($blockPrice) : $blocks.' blok', 'amount' => $itemized ? $blocks * $blockPrice : null];
        }
        if ($extraDays > 0) {
            $lines[] = ['label' => 'Tambahan hari tayang', 'detail' => $itemized ? $extraDays.' hari x '.JobPrices::rupiah($rate) : $extraDays.' hari', 'amount' => $itemized ? $extraDays * $rate : null];
        }

        $status = match (true) {
            $tender->status === 'ditolak' => 'ditolak',
            $tender->status === 'dibatalkan' => 'dibatalkan',
            in_array($tender->status, ['aktif', 'ditutup', 'kedaluwarsa'], true) => 'lunas',
            $tender->isPaid() => 'menunggu_verifikasi',
            default => 'menunggu_pembayaran',
        };

        return new self(
            number: sprintf('INV-T-%d-%04d', $tender->created_at->year, $tender->id),
            title: 'Tender Proyek',
            subject: $tender->title.' · '.$tender->project_name,
            date: $tender->submitted_at ?? $tender->created_at,
            company: $tender->company,
            lines: $lines,
            total: $total,
            status: $status,
            paidWithCredit: false,
            itemized: $itemized,
            paymentNote: 'Setelah transfer, unggah bukti transfer dan persyaratan kualifikasi di halaman Tender Proyek, lalu tekan Kirim untuk verifikasi.',
        );
    }

    public static function forPurchase(JobCreditPurchase $purchase): self
    {
        $purchase->loadMissing('company.user');

        $status = match (true) {
            $purchase->status === 'ditolak' => 'ditolak',
            $purchase->status === 'disetujui' => 'lunas',
            filled($purchase->proof_path) => 'menunggu_verifikasi',
            default => 'menunggu_pembayaran',
        };

        return new self(
            number: sprintf('INV-K-%d-%04d', $purchase->created_at->year, $purchase->id),
            title: 'Bundel kredit lowongan',
            subject: $purchase->quantity.' kredit lowongan',
            date: $purchase->created_at,
            company: $purchase->company,
            lines: [[
                'label' => 'Bundel '.$purchase->quantity.' kredit lowongan',
                'detail' => $purchase->discount_percent ? 'Diskon '.$purchase->discount_percent.'% dari harga Reguler' : null,
                'amount' => $purchase->price,
            ]],
            total: $purchase->price,
            status: $status,
            paidWithCredit: false,
            itemized: true,
        );
    }

    /** Paket tayang profil (paid_listing): INV-L-{year}-{id}, the stored price only. */
    public static function forListingPurchase(ProfileListingPurchase $purchase): self
    {
        $purchase->loadMissing('talent.user');
        $talent = $purchase->talent;

        $status = match (true) {
            $purchase->status === 'ditolak' => 'ditolak',
            $purchase->status === 'disetujui' => 'lunas',
            filled($purchase->proof_path) => 'menunggu_verifikasi',
            default => 'menunggu_pembayaran',
        };

        return new self(
            number: sprintf('INV-L-%d-%04d', $purchase->created_at->year, $purchase->id),
            title: 'Paket tayang profil',
            subject: $purchase->quantity.' kredit tayang profil',
            date: $purchase->created_at,
            company: null,
            lines: [[
                'label' => 'Paket tayang profil talenta',
                'detail' => $purchase->quantity.' kredit, tiap kredit tayang '.PaidListing::days().' hari',
                'amount' => $purchase->price,
            ]],
            total: $purchase->price,
            status: $status,
            paidWithCredit: false,
            itemized: true,
            billTo: ['name' => $talent?->name ?? 'Talenta terhapus', 'city' => $talent?->city, 'email' => $talent?->user?->email],
        );
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status];
    }

    public function filename(): string
    {
        return $this->number.'.pdf';
    }

    public function html(): string
    {
        return view('pdf.invoice', ['invoice' => $this])->render();
    }

    public function pdf(): string
    {
        return Pdf::loadHTML($this->html())
            ->setPaper('a4')
            ->setOption(['isFontSubsettingEnabled' => true, 'isJavascriptEnabled' => false, 'isRemoteEnabled' => false, 'defaultFont' => 'DejaVu Sans'])
            ->output();
    }

    /** Private data: a download, never cached by a browser or proxy. */
    public function download(): Response
    {
        return response($this->pdf(), 200, $this->headers());
    }

    /** Same file for a Filament action (Livewire only forwards streamed or file responses). */
    public function streamDownload(): StreamedResponse
    {
        $pdf = $this->pdf();

        return response()->streamDownload(function () use ($pdf) {
            echo $pdf;
        }, $this->filename(), $this->headers());
    }

    /** @return array<string, string> */
    private function headers(): array
    {
        return [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$this->filename().'"',
            'Cache-Control' => 'private, no-store',
        ];
    }
}
