<?php

namespace Tests\Feature;

use App\Filament\Resources\JobCreditPurchases\Pages\ListJobCreditPurchases;
use App\Filament\Resources\JobPostings\Pages\ListJobPostings;
use App\Models\Company;
use App\Models\JobCreditPurchase;
use App\Models\JobPosting;
use App\Models\User;
use App\Support\Invoice;
use App\Support\JobPrices;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\TestCase;

/** Invoice PDF for a job posting and for a credit bundle: one template, owner or admin only, stored amounts. */
class InvoiceTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function hrd(): User
    {
        return User::where('email', 'hrd@demo.kabelota.test')->firstOrFail();
    }

    private function company(): Company
    {
        return $this->hrd()->company->fresh();
    }

    private function admin(): User
    {
        return User::where('role', 'admin')->firstOrFail();
    }

    private function user(string $role, string $email): User
    {
        return User::forceCreate(['name' => 'Akun Uji', 'email' => $email, 'role' => $role, 'password' => 'password', 'email_verified_at' => now()]);
    }

    private function postJob(array $data = []): JobPosting
    {
        $this->actingAs($this->hrd())->post('/lowongan/pasang', $data + [
            'title' => 'Lowongan Invoice Uji', 'location' => 'Palu', 'duration_months' => 6,
            'description' => 'Mengawasi pekerjaan jalan dan menyusun laporan harian untuk paket uji coba.',
            'package' => 'reguler', 'payment_proof' => UploadedFile::fake()->image('bukti.jpg'),
        ])->assertSessionHasNoErrors();

        return JobPosting::where('title', 'Lowongan Invoice Uji')->latest('id')->firstOrFail();
    }

    private function purchase(string $status = 'menunggu'): JobCreditPurchase
    {
        $purchase = $this->company()->creditPurchases()->create([
            'quantity' => 5, 'price' => 400000, 'discount_percent' => 20, 'status' => $status, 'proof_path' => 'payment-proofs/x.jpg',
        ]);

        return $purchase;
    }

    private function assertPdfDownload(TestResponse $response, string $filename): void
    {
        $response->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertSame('attachment; filename="'.$filename.'"', $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', $response->headers->get('Cache-Control'));
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function test_numbers_use_the_year_of_creation_and_four_digit_ids(): void
    {
        $job = $this->postJob();
        $job->forceFill(['created_at' => now()->setDate(2025, 3, 1)])->saveQuietly();
        $purchase = $this->purchase();

        $this->assertSame('INV-2025-'.str_pad((string) $job->id, 4, '0', STR_PAD_LEFT), Invoice::forJob($job)->number);
        $this->assertSame('INV-K-'.now()->year.'-'.str_pad((string) $purchase->id, 4, '0', STR_PAD_LEFT), Invoice::forPurchase($purchase)->number);
        $this->assertSame(Invoice::forJob($job)->number.'.pdf', Invoice::forJob($job)->filename());
    }

    public function test_owner_downloads_the_job_invoice(): void
    {
        $job = $this->postJob();

        $this->assertPdfDownload(
            $this->actingAs($this->hrd())->get(route('jobs.posting.invoice', $job)),
            Invoice::forJob($job)->filename(),
        );
    }

    public function test_other_company_guest_and_talent_cannot_download(): void
    {
        $job = $this->postJob();
        $purchase = $this->purchase();
        $other = $this->user('perusahaan', 'lain@contoh.kabelota.test');
        Company::where('id', '!=', $this->company()->id)->firstOrFail()->update(['user_id' => $other->id]);

        $this->actingAs($other)->get(route('jobs.posting.invoice', $job))->assertNotFound();
        $this->actingAs($other)->get(route('company.credits.invoice', $purchase))->assertNotFound();

        auth()->logout();
        $this->get(route('jobs.posting.invoice', $job))->assertRedirect(route('login'));
        $this->get(route('company.credits.invoice', $purchase))->assertRedirect(route('login'));

        // A talent account is turned away by the role guard before any PDF is made.
        $talent = $this->user('talenta', 'talenta@contoh.kabelota.test');
        $res = $this->actingAs($talent)->get(route('jobs.posting.invoice', $job));
        $res->assertRedirect(route('home'));
        $this->assertStringNotContainsString('%PDF', (string) $res->getContent());
        $this->actingAs($talent)->get(route('company.credits.invoice', $purchase))->assertRedirect(route('home'));
    }

    public function test_total_comes_from_the_stored_price_not_the_current_price_list(): void
    {
        $job = $this->postJob(['days' => 40, 'featured' => '1']);
        $this->assertSame(100000 + 10 * 10000 + 100000, $job->price);

        // The admin raises every price afterwards: the invoice keeps what was paid.
        JobPrices::save(['packages' => ['reguler' => 150000], 'extra_day' => 20000, 'featured' => 250000], $this->admin());

        $invoice = Invoice::forJob($job->fresh());
        $this->assertSame(300000, $invoice->total);
        $html = $invoice->html();
        $this->assertStringContainsString('Rp300.000', $html);
        $this->assertStringNotContainsString('Rp150.000', $html);
        $this->assertStringNotContainsString('Rp250.000', $html);
        // The breakdown no longer matches today's prices, so it is listed without per-line amounts.
        $this->assertStringContainsString('Tambahan hari tayang', $html);
        $this->assertStringContainsString('Lowongan Disorot', $html);
    }

    public function test_extra_days_and_featured_lines(): void
    {
        $job = $this->postJob(['days' => 45, 'featured' => '1']);
        $html = Invoice::forJob($job)->html();

        $this->assertStringContainsString('Paket Reguler', $html);
        $this->assertStringContainsString('30 hari tayang', $html);
        $this->assertStringContainsString('Tambahan hari tayang', $html);
        $this->assertStringContainsString('15 hari x Rp10.000', $html);
        $this->assertStringContainsString('Rp150.000', $html);
        $this->assertStringContainsString('Lowongan Disorot', $html);
        $this->assertStringContainsString('Rp350.000', $html);
        $this->assertStringContainsString('Menunggu verifikasi', $html);
    }

    public function test_plain_posting_has_no_extra_lines(): void
    {
        $html = Invoice::forJob($this->postJob())->html();

        $this->assertStringContainsString('Rp100.000', $html);
        $this->assertStringNotContainsString('Tambahan hari tayang', $html);
        $this->assertStringNotContainsString('Lowongan Disorot', $html);
    }

    public function test_credit_paid_posting_reads_paid_with_one_credit(): void
    {
        $this->company()->forceFill(['job_credits' => 2])->save();
        $this->actingAs($this->hrd())->post('/lowongan/pasang', [
            'title' => 'Lowongan Invoice Uji', 'location' => 'Palu', 'duration_months' => 6,
            'description' => 'Mengawasi pekerjaan jalan dan menyusun laporan harian untuk paket uji coba.',
            'package' => 'reguler', 'use_credit' => '1',
        ])->assertSessionHasNoErrors();
        $job = JobPosting::where('title', 'Lowongan Invoice Uji')->firstOrFail();

        $invoice = Invoice::forJob($job);
        $this->assertSame(0, $invoice->total);
        $this->assertSame('Lunas', $invoice->statusLabel());
        $html = $invoice->html();
        $this->assertStringContainsString('Dibayar dengan 1 kredit lowongan', $html);
        $this->assertStringContainsString('Rp0', $html);
        $this->assertCount(1, $invoice->lines);
    }

    public function test_payment_status_follows_the_posting(): void
    {
        $job = $this->postJob();
        $this->assertSame('Menunggu verifikasi', Invoice::forJob($job)->statusLabel());

        $job->forceFill(['payment_proof_path' => null])->saveQuietly();
        $this->assertSame('Menunggu pembayaran', Invoice::forJob($job->fresh())->statusLabel());

        $job->forceFill(['status' => 'aktif'])->saveQuietly();
        $this->assertSame('Lunas', Invoice::forJob($job->fresh())->statusLabel());

        $job->forceFill(['status' => 'ditolak'])->saveQuietly();
        $this->assertSame('Ditolak', Invoice::forJob($job->fresh())->statusLabel());
    }

    public function test_invoice_shows_customer_admin_contact_and_bank_and_escapes_user_content(): void
    {
        $this->company()->update(['name' => 'PT <b>Uji</b> & Rekan']);
        $html = Invoice::forJob($this->postJob(['title' => 'Lowongan Invoice Uji']))->html();

        $this->assertStringContainsString('PT &lt;b&gt;Uji&lt;/b&gt; &amp; Rekan', $html);
        $this->assertStringNotContainsString('<b>Uji</b>', $html);
        $this->assertStringContainsString('hrd@demo.kabelota.test', $html);
        $this->assertStringContainsString(e($this->company()->city), $html);
        $this->assertStringContainsString(config('kabelota.contact.email'), $html);
        $this->assertStringContainsString(config('kabelota.contact.whatsapp'), $html);
        $this->assertStringContainsString(e(config('kabelota.bank.name')), $html);
        $this->assertStringContainsString(config('kabelota.bank.number'), $html);
        $this->assertStringContainsString(e(config('kabelota.bank.holder')), $html);
    }

    public function test_bundle_invoice_for_owner_and_not_for_rejected(): void
    {
        $purchase = $this->purchase();
        $invoice = Invoice::forPurchase($purchase);
        $this->assertSame(400000, $invoice->total);
        $this->assertSame('Menunggu verifikasi', $invoice->statusLabel());
        $html = $invoice->html();
        $this->assertStringContainsString('Bundel 5 kredit lowongan', $html);
        $this->assertStringContainsString('Diskon 20%', $html);
        $this->assertStringContainsString('Rp400.000', $html);

        $this->assertPdfDownload($this->actingAs($this->hrd())->get(route('company.credits.invoice', $purchase)), $invoice->filename());

        $purchase->forceFill(['status' => 'disetujui', 'approved_at' => now()])->save();
        $this->assertSame('Lunas', Invoice::forPurchase($purchase->fresh())->statusLabel());

        $rejected = $this->purchase('ditolak');
        $this->actingAs($this->hrd())->get(route('company.credits.invoice', $rejected))->assertNotFound();
    }

    public function test_download_buttons_on_company_pages(): void
    {
        $job = $this->postJob();
        $purchase = $this->purchase();
        $rejected = $this->purchase('ditolak');
        $this->actingAs($this->hrd());

        $this->get(route('company.jobs'))->assertOk()->assertSee('Unduh invoice')->assertSee(route('jobs.posting.invoice', $job), false);
        $this->get(route('jobs.posting.status', $job))->assertOk()->assertSee('Unduh invoice')->assertSee(route('jobs.posting.invoice', $job), false);
        $this->get(route('company.credits'))->assertOk()->assertSee(route('company.credits.invoice', $purchase), false)
            ->assertDontSee(route('company.credits.invoice', $rejected), false);
    }

    public function test_admin_downloads_invoices_from_the_panel(): void
    {
        $job = $this->postJob();
        $purchase = $this->purchase();
        $rejected = $this->purchase('ditolak');
        $this->actingAs($this->admin());

        Livewire::test(ListJobPostings::class)->callTableAction('invoice', $job)->assertFileDownloaded(Invoice::forJob($job)->filename());
        Livewire::test(ListJobCreditPurchases::class)
            ->callTableAction('invoice', $purchase)->assertFileDownloaded(Invoice::forPurchase($purchase)->filename())
            ->assertTableActionHidden('invoice', $rejected);
    }
}
