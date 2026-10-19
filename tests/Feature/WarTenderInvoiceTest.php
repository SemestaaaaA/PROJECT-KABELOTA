<?php

namespace Tests\Feature;

use App\Models\Tender;
use App\Support\Invoice;
use App\Support\JobPrices;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\WarTenderHelpers;
use Tests\TestCase;

/** Invoice of a Tender Proyek: INV-T number, lines from the quote, stored total once sent, owner only. */
class WarTenderInvoiceTest extends TestCase
{
    use RefreshDatabase;
    use WarTenderHelpers;

    protected bool $seed = true;

    private function sent(array $attributes = [], ?array $positions = null): Tender
    {
        return $this->makeTender(attributes: $attributes + [
            'status' => 'menunggu', 'payment_proof_path' => 'tender-proofs/b.jpg', 'price' => 750000, 'days' => 30, 'paid_positions' => 20, 'submitted_at' => now(),
        ], positions: $positions);
    }

    public function test_number_lines_and_total_for_the_example_tender(): void
    {
        $tender = $this->sent();
        $invoice = Invoice::forTender($tender);

        $this->assertSame(sprintf('INV-T-%d-%04d', $tender->created_at->year, $tender->id), $invoice->number);
        $this->assertSame('INV-T-'.$tender->created_at->year.'-'.str_pad((string) $tender->id, 4, '0', STR_PAD_LEFT).'.pdf', $invoice->filename());
        $this->assertSame(750000, $invoice->total);
        $this->assertTrue($invoice->itemized);
        $this->assertCount(1, $invoice->lines);
        $this->assertSame('Paket Tender Proyek sampai 20 posisi', $invoice->lines[0]['label']);
        $this->assertSame('menunggu_verifikasi', $invoice->status);
        $this->assertStringContainsString('Proyek Uji', $invoice->subject);
        $this->assertSame('Tender Uji · 30 hari tayang · 16 posisi diminta', $invoice->lines[0]['detail']);
    }

    public function test_extra_blocks_and_days_are_listed(): void
    {
        $rows = self::examplePositions();
        $rows[5]['quota'] = 10; // 21 people
        $tender = $this->sent(['price' => 750000 * 2 + 15 * 10000, 'days' => 45, 'paid_positions' => 40], $rows);
        $invoice = Invoice::forTender($tender);

        $this->assertTrue($invoice->itemized);
        $this->assertSame(['Paket Tender Proyek sampai 20 posisi', 'Tambahan 1 x 20 posisi', 'Tambahan hari tayang'], array_column($invoice->lines, 'label'));
        $this->assertSame([750000, 750000, 150000], array_column($invoice->lines, 'amount'));
        $this->assertSame(1650000, $invoice->total);
        $this->assertStringContainsString('Tambahan 1 x 20 posisi', $invoice->html());
    }

    public function test_total_is_the_stored_price_after_a_price_change(): void
    {
        $tender = $this->sent();
        JobPrices::save(['tender_price' => 900000], $this->admin());
        JobPrices::flush();

        $invoice = Invoice::forTender($tender->fresh());
        $this->assertSame(750000, $invoice->total);
        $this->assertFalse($invoice->itemized);
        $this->assertNull($invoice->lines[0]['amount']);

        // A draft follows today's quote, as its page does.
        $draft = $this->makeTender(attributes: ['price' => 750000]);
        $this->assertSame(900000, Invoice::forTender($draft)->total);
    }

    public function test_status_follows_the_tender(): void
    {
        $map = [
            'draf' => 'menunggu_pembayaran', 'menunggu' => 'menunggu_verifikasi', 'perlu_revisi' => 'menunggu_verifikasi',
            'aktif' => 'lunas', 'ditutup' => 'lunas', 'kedaluwarsa' => 'lunas', 'ditolak' => 'ditolak', 'dibatalkan' => 'dibatalkan',
        ];
        foreach ($map as $status => $expected) {
            $tender = $this->makeTender(attributes: ['status' => $status] + ($status === 'draf' ? [] : ['payment_proof_path' => 'tender-proofs/b.jpg']));
            $this->assertSame($expected, Invoice::forTender($tender)->status, $status);
        }
        $this->assertSame('Dibatalkan', Invoice::forTender($tender)->statusLabel());
        $this->assertStringNotContainsString('Transfer ke', Invoice::forTender($tender)->html());
        $this->assertStringContainsString('unggah bukti transfer dan persyaratan kualifikasi', Invoice::forTender($this->makeTender())->html());
    }

    public function test_owner_downloads_others_get_404(): void
    {
        Storage::fake('local');
        $tender = $this->sent();

        $response = $this->actingAs($this->hrd())->get(route('company.tenders.invoice', $tender))->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('INV-T-', $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertStringStartsWith('%PDF', $response->getContent());
        $this->get(route('company.tenders.show', $tender))->assertSee(route('company.tenders.invoice', $tender));

        $this->actingAs($this->otherHrd())->get(route('company.tenders.invoice', $tender))->assertNotFound();
        auth()->logout();
        $this->get(route('company.tenders.invoice', $tender))->assertRedirect(route('login'));

        config(['kabelota.features.war_tender' => 'pro', 'kabelota.package' => 'basic']);
        $this->actingAs($this->hrd())->get(route('company.tenders.invoice', $tender))->assertNotFound();
    }
}
