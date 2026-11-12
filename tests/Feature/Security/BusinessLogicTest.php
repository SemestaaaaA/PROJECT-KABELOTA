<?php

namespace Tests\Feature\Security;

use App\Enums\Availability;
use App\Models\JobCreditPurchase;
use App\Models\JobPosting;
use App\Models\Talent;
use App\Support\JobCredits;
use App\Support\JobPrices;
use App\Support\PaidListing;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

/**
 * What an attacker tries with DevTools: add or change form fields on the money flows (price, status, credits, owner),
 * spend one credit twice, answer the same approval twice. The server must decide every one of these values itself.
 */
class BusinessLogicTest extends SecurityTestCase
{
    /** Fields that must never come from a form on a purchase or a posting. */
    private const TAMPER = [
        'price' => 1, 'total' => 1, 'status' => 'aktif', 'approved_at' => '2026-01-01', 'is_featured' => 1, 'featured_until' => '2030-01-01',
        'paid_with_credit' => 1, 'quantity_paid' => 99, 'listing_credits' => 99, 'job_credits' => 99, 'discount_percent' => 100,
        'credit_refunded_at' => '2026-01-01', 'user_id' => 1, 'talent_id' => 1, 'proof_path' => '../../.env', 'proof_hash' => 'x',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Notification::fake();
        config(['kabelota.package' => 'pro', 'kabelota.features.paid_listing' => 'pro']);
        PaidListing::flush();
    }

    public function test_job_posting_takes_price_status_owner_and_featuring_from_the_server(): void
    {
        $hrd = $this->hrd();
        $rival = $this->rivalCompany()->company;

        $this->actingAs($hrd)->post('/lowongan/pasang', self::TAMPER + [
            'company_id' => $rival->id,
            'title' => 'Lowongan Pemalsuan Harga', 'location' => 'Palu', 'duration_months' => 6,
            'description' => 'Mengawasi pekerjaan jalan dan menyusun laporan harian untuk paket uji coba.',
            'package' => 'reguler', 'payment_proof' => UploadedFile::fake()->image('bukti.jpg'),
        ]);

        $job = JobPosting::where('title', 'Lowongan Pemalsuan Harga')->firstOrFail();
        $this->assertSame($hrd->company->id, $job->company_id, 'Lowongan bisa dipasang atas nama perusahaan lain.');
        $this->assertSame('menunggu_verifikasi', $job->status);
        $this->assertNull($job->approved_at);
        $this->assertSame(JobPrices::quote('reguler', null, false)['total'], (int) $job->price);
        $this->assertFalse((bool) $job->is_featured);
        $this->assertFalse((bool) $job->paid_with_credit);
        $this->assertNotSame('../../.env', $job->payment_proof_path);
        $this->assertSame(0, JobPosting::where('company_id', $rival->id)->where('title', 'Lowongan Pemalsuan Harga')->count());

        // Days beyond the price list are refused, not priced.
        $this->post('/lowongan/pasang', [
            'title' => 'Lowongan Hari Palsu', 'location' => 'Palu', 'duration_months' => 6, 'days' => 999, 'custom_days' => 1,
            'description' => 'Mengawasi pekerjaan jalan dan menyusun laporan harian untuk paket uji coba.',
            'package' => 'reguler', 'payment_proof' => UploadedFile::fake()->image('bukti2.jpg'),
        ]);
        $this->assertNotSame(999, (int) JobPosting::where('title', 'Lowongan Hari Palsu')->value('days'));
    }

    public function test_credit_bundle_price_quantity_and_status_come_from_the_price_list(): void
    {
        $company = $this->hrd()->company;
        $creditsBefore = (int) $company->job_credits;
        $size = JobPrices::bundleSizes()[0];

        $this->actingAs($this->hrd())->post('/perusahaan/kredit', self::TAMPER + [
            'quantity' => $size, 'payment_proof' => UploadedFile::fake()->image('bukti.jpg'),
        ]);

        $purchase = JobCreditPurchase::latest('id')->firstOrFail();
        $this->assertSame(JobPrices::bundle($size)['price'], (int) $purchase->price);
        $this->assertSame($size, (int) $purchase->quantity);
        $this->assertSame('menunggu', $purchase->status);
        $this->assertSame($creditsBefore, (int) $company->fresh()->job_credits, 'Kredit bertambah sebelum admin menyetujui.');

        // A quantity outside the price list is refused instead of priced.
        $this->post('/perusahaan/kredit', ['quantity' => 1000, 'payment_proof' => UploadedFile::fake()->image('b.jpg')])->assertSessionHasErrors('quantity');
        $this->post('/perusahaan/kredit', ['quantity' => -5, 'payment_proof' => UploadedFile::fake()->image('c.jpg')])->assertSessionHasErrors('quantity');
    }

    public function test_listing_purchase_ignores_quantity_price_and_credits_from_the_form(): void
    {
        PaidListing::save(['enabled' => true], $this->admin());
        $user = $this->talentUser(['type' => 'alumni', 'availability' => Availability::Tersedia]);

        $this->actingAs($user)->post('/talenta/tayang/beli', self::TAMPER + [
            'quantity' => 99, 'payment_proof' => UploadedFile::fake()->image('bukti.jpg'),
        ])->assertSessionHasNoErrors();

        $purchase = $user->talent->listingPurchases()->firstOrFail();
        $this->assertSame(PaidListing::credits(), (int) $purchase->quantity);
        $this->assertSame(PaidListing::price(), (int) $purchase->price);
        $this->assertSame('menunggu', $purchase->status);
        $this->assertSame(0, (int) $user->talent->fresh()->listing_credits, 'Kredit tayang bertambah sebelum admin menyetujui.');
    }

    public function test_one_credit_cannot_be_spent_twice(): void
    {
        $company = $this->hrd()->company;
        $company->forceFill(['job_credits' => 1])->save();

        $this->assertTrue(JobCredits::spend($company));
        $this->assertFalse(JobCredits::spend($company), 'Kredit terakhir terpakai dua kali.');
        $this->assertSame(0, (int) $company->fresh()->job_credits);

        // A stale copy of the model (a second request that loaded the row earlier) still cannot spend it.
        $stale = $company->replicate();
        $stale->id = $company->id;
        $stale->job_credits = 1;
        $this->assertFalse(JobCredits::spend($stale));
        $this->assertSame(0, (int) $company->fresh()->job_credits);
    }

    public function test_a_listing_credit_cannot_go_negative_or_be_used_while_already_listed(): void
    {
        PaidListing::save(['enabled' => true], $this->admin());
        $user = $this->talentUser(['type' => 'alumni', 'availability' => Availability::Tersedia]);
        $user->talent->forceFill(['listing_credits' => 1])->save();

        $this->actingAs($user)->post('/talenta/tayang/aktifkan')->assertRedirect();
        $this->post('/talenta/tayang/aktifkan');
        $this->post('/talenta/tayang/aktifkan');

        $this->assertSame(0, (int) $user->talent->fresh()->listing_credits);
        $this->assertSame(1, $user->talent->listings()->count(), 'Satu kredit menghasilkan lebih dari satu tayang.');
    }

    public function test_mass_assignment_cannot_hand_out_listing_credits(): void
    {
        $talent = Talent::factory()->create();
        $talent->fill(['listing_credits' => 50]);
        $this->assertNotSame(50, (int) $talent->listing_credits, 'listing_credits bisa diisi lewat mass assignment.');
    }
}
