<?php

namespace Tests\Feature\Security;

use App\Enums\Availability;
use App\Models\JobCreditPurchase;
use App\Models\JobPosting;
use App\Support\PaidListing;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

/**
 * K-15: one transfer slip pays for one thing. The same file (by content) is refused the second time, on any of the
 * paid flows (job posting, credit bundle, profile listing), also when it was first used on another flow or by
 * another account.
 */
class PaymentProofReuseTest extends SecurityTestCase
{
    private const SLIP = "%PDF-1.4\n% bukti transfer uji K-15 BCA 1.250.000\n";

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Notification::fake();
        config(['kabelota.package' => 'pro', 'kabelota.features.paid_listing' => 'pro']);
        PaidListing::flush();
    }

    private function slip(string $content = self::SLIP): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('bukti.pdf', $content);
    }

    private function postJob(string $title, UploadedFile $proof)
    {
        return $this->post('/lowongan/pasang', [
            'title' => $title, 'location' => 'Palu', 'duration_months' => 6, 'package' => 'reguler',
            'description' => 'Mengawasi pekerjaan jalan dan menyusun laporan harian untuk paket uji coba.',
            'payment_proof' => $proof,
        ]);
    }

    public function test_the_same_slip_cannot_pay_for_two_job_postings(): void
    {
        $this->actingAs($this->hrd());
        $this->postJob('Lowongan Bukti Pertama', $this->slip())->assertSessionHasNoErrors();
        $this->postJob('Lowongan Bukti Kedua', $this->slip())->assertSessionHasErrors('payment_proof');

        $this->assertSame(0, JobPosting::where('title', 'Lowongan Bukti Kedua')->count(), 'Satu bukti transfer membayar dua lowongan.');
        // Positive control: a different slip goes through.
        $this->postJob('Lowongan Bukti Ketiga', $this->slip(self::SLIP.'beda'))->assertSessionHasNoErrors();
        $this->assertSame(1, JobPosting::where('title', 'Lowongan Bukti Ketiga')->count());
    }

    public function test_the_same_slip_cannot_pay_for_two_credit_bundles(): void
    {
        $this->actingAs($this->hrd());
        $before = JobCreditPurchase::count();
        $this->post('/perusahaan/kredit', ['quantity' => 5, 'payment_proof' => $this->slip()])->assertSessionHasNoErrors();
        $this->post('/perusahaan/kredit', ['quantity' => 5, 'payment_proof' => $this->slip()])->assertSessionHasErrors('payment_proof');

        $this->assertSame($before + 1, JobCreditPurchase::count(), 'Satu bukti transfer membayar dua bundel kredit.');
    }

    public function test_a_slip_used_on_one_flow_or_account_is_refused_on_another(): void
    {
        $this->actingAs($this->hrd());
        $this->postJob('Lowongan Bukti Silang', $this->slip())->assertSessionHasNoErrors();

        // Same company, other flow.
        $this->post('/perusahaan/kredit', ['quantity' => 5, 'payment_proof' => $this->slip()])->assertSessionHasErrors('payment_proof');

        // Another account entirely.
        PaidListing::save(['enabled' => true], $this->admin());
        $talent = $this->talentUser(['type' => 'alumni', 'availability' => Availability::Tersedia]);
        $this->app['auth']->forgetGuards();
        $this->actingAs($talent)->post('/talenta/tayang/beli', ['payment_proof' => $this->slip()])->assertSessionHasErrors('payment_proof');
        $this->assertSame(0, $talent->talent->listingPurchases()->count());
    }

    /** A rejected payment never consumed the money, so its slip may be sent again (e.g. on a corrected posting). */
    public function test_the_slip_of_a_rejected_payment_can_be_sent_again(): void
    {
        $this->actingAs($this->hrd());
        $this->postJob('Lowongan Ditolak Admin', $this->slip())->assertSessionHasNoErrors();
        JobPosting::where('title', 'Lowongan Ditolak Admin')->update(['status' => 'ditolak']);

        $this->postJob('Lowongan Diperbaiki', $this->slip())->assertSessionHasNoErrors();
        $this->assertSame(1, JobPosting::where('title', 'Lowongan Diperbaiki')->count());

        // Once it pays for something again, it is spent.
        $this->post('/perusahaan/kredit', ['quantity' => 5, 'payment_proof' => $this->slip()])->assertSessionHasErrors('payment_proof');
    }
}
