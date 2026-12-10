<?php

namespace Tests\Feature;

use App\Filament\Pages\JobPriceSettings;
use App\Filament\Resources\JobCreditPurchases\Pages\ListJobCreditPurchases;
use App\Filament\Resources\JobPostings\Pages\EditJobPosting;
use App\Filament\Resources\JobPostings\Pages\ListJobPostings;
use App\Filament\Resources\JobPostings\Widgets\JobPostingStats;
use App\Models\AdminActivity;
use App\Models\Company;
use App\Models\JobCreditPurchase;
use App\Models\JobPosting;
use App\Models\User;
use App\Support\JobCredits;
use App\Support\JobPrices;
use App\Support\JobReview;
use Filament\Actions\DeleteAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** N4 Bundel lowongan prabayar (pro): buy 5 or 10 credits at a discount, spend one per Reguler/Magang posting. */
class JobBundleTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public static function packages(): array
    {
        return ['basic' => ['basic', false], 'standard' => ['standard', false], 'pro' => ['pro', true]];
    }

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

    private function buy(int $quantity = 5, bool $proof = true): TestResponse
    {
        return $this->actingAs($this->hrd())->post('/perusahaan/kredit', array_filter([
            'quantity' => $quantity,
            'payment_proof' => $proof ? UploadedFile::fake()->image('bukti.jpg') : null,
        ]));
    }

    private function postJob(array $data = []): TestResponse
    {
        return $this->actingAs($this->hrd())->post('/lowongan/pasang', $data + [
            'title' => 'Lowongan Kredit Uji', 'location' => 'Palu', 'duration_months' => 6,
            'description' => 'Mengawasi pekerjaan jalan dan menyusun laporan harian untuk paket uji coba.',
            'package' => 'reguler',
        ]);
    }

    private function giveCredits(int $n): void
    {
        $this->company()->forceFill(['job_credits' => $n])->save();
    }

    public function test_bundle_price_uses_the_reguler_price_and_the_discount(): void
    {
        $this->assertSame(['quantity' => 5, 'unit' => 100000, 'discount' => 20, 'price' => 400000], JobPrices::bundle(5));
        $this->assertSame(700000, JobPrices::bundle(10)['price']);

        JobPrices::save(['packages' => ['reguler' => 120000], 'bundle_discount' => [5 => 15]], $this->admin());
        $this->assertSame(510000, JobPrices::bundle(5)['price']);
        $this->assertSame(840000, JobPrices::bundle(10)['price']);

        $this->expectException(\InvalidArgumentException::class);
        JobPrices::bundle(7);
    }

    #[DataProvider('packages')]
    public function test_everything_is_absent_outside_pro(string $package, bool $on): void
    {
        config(['kabelota.package' => $package]);
        $this->giveCredits(2);

        $this->actingAs($this->hrd());
        $this->get('/perusahaan/kredit')->assertStatus($on ? 200 : 404);
        $this->buy()->assertStatus($on ? 302 : 404);
        $this->assertSame($on ? 1 : 0, JobCreditPurchase::count());

        $dashboard = $this->get(route('company.dashboard'))->assertOk();
        $wizard = $this->get('/lowongan/pasang')->assertOk();
        foreach ([[$dashboard, 'Kredit lowongan'], [$wizard, 'name="use_credit"'], [$wizard, 'Pakai 1 kredit']] as [$response, $text]) {
            $on ? $response->assertSee($text, false) : $response->assertDontSee($text, false);
        }

        // Outside pro a credit request is ignored: the normal transfer proof is required.
        $posted = $this->postJob(['use_credit' => '1']);
        $on ? $posted->assertSessionHasNoErrors() : $posted->assertSessionHasErrors('payment_proof');
        $this->assertSame($on ? 1 : 2, $this->company()->job_credits);

        $this->actingAs($this->admin());
        $this->get('/admin/job-credit-purchases')->assertStatus($on ? 200 : 404);
        $nav = $this->get('/admin')->assertOk();
        $on ? $nav->assertSee('Bundel kredit') : $nav->assertDontSee('Bundel kredit');
        $prices = $this->get('/admin/harga-lowongan');
        if ($package !== 'basic') {
            $on ? $prices->assertSee('Diskon bundel 5 kredit') : $prices->assertDontSee('Diskon bundel 5 kredit');
        }
    }

    public function test_company_buys_a_bundle_and_admin_approves_it(): void
    {
        $this->actingAs($this->hrd())->get('/perusahaan/kredit')->assertOk()
            ->assertSee('Rp400.000')->assertSee('Rp700.000')->assertSee('Hemat 20%')->assertSee('Hemat 30%');

        $this->buy(5)->assertRedirect(route('company.credits'))->assertSessionHasNoErrors();
        $purchase = JobCreditPurchase::sole();
        $this->assertSame('menunggu', $purchase->status);
        $this->assertSame(5, $purchase->quantity);
        $this->assertSame(400000, $purchase->price);
        $this->assertNotNull($purchase->proof_path);
        $this->assertSame(0, $this->company()->job_credits);
        $this->get('/perusahaan/kredit')->assertSee('Menunggu verifikasi');

        // A later price change does not touch the purchase.
        JobPrices::save(['packages' => ['reguler' => 200000]], $this->admin());
        $this->assertSame(400000, $purchase->fresh()->price);

        $revenue = $this->revenue();
        $this->actingAs($this->admin());
        Livewire::test(ListJobCreditPurchases::class)
            ->assertCanSeeTableRecords([$purchase])
            ->callTableAction('setujui', $purchase);

        $purchase->refresh();
        $this->assertSame('disetujui', $purchase->status);
        $this->assertNotNull($purchase->approved_at);
        $this->assertSame(5, $this->company()->job_credits);
        $activity = AdminActivity::where('action', 'bundle_approved')->sole();
        $this->assertTrue($activity->subject->is($purchase));
        $this->assertSame('Bundel kredit disetujui', $activity->actionLabel());

        // Approving twice never adds the credits again.
        Livewire::test(ListJobCreditPurchases::class)->assertTableActionHidden('setujui', $purchase);
        try {
            JobCredits::approve($purchase, $this->admin());
        } catch (ValidationException) {
        }
        $this->assertSame(5, $this->company()->job_credits);

        // Approved bundles count as revenue in the month they were approved.
        $this->assertSame($revenue + 400000, $this->revenue());
    }

    private function revenue(): int
    {
        $this->actingAs($this->admin());
        preg_match('/Pendapatan bulan ini.*?Rp([\d.]+)/s', Livewire::test(JobPostingStats::class)->html(), $m);

        return (int) str_replace('.', '', $m[1]);
    }

    public function test_admin_rejects_a_bundle(): void
    {
        $this->buy(10)->assertSessionHasNoErrors();
        $purchase = JobCreditPurchase::sole();
        $this->assertSame(700000, $purchase->price);

        $this->actingAs($this->admin());
        Livewire::test(ListJobCreditPurchases::class)->callTableAction('tolak', $purchase, data: ['reason' => 'Dana belum masuk.']);

        $this->assertSame('ditolak', $purchase->fresh()->status);
        $this->assertSame(0, $this->company()->job_credits);
        $this->assertStringContainsString('Dana belum masuk.', AdminActivity::where('action', 'bundle_rejected')->sole()->description);
        Livewire::test(ListJobCreditPurchases::class)->assertTableActionHidden('setujui', $purchase)->assertTableActionHidden('tolak', $purchase);
    }

    public function test_purchase_is_validated_on_the_server(): void
    {
        $this->buy(7)->assertSessionHasErrors('quantity');
        $this->buy(5, proof: false)->assertSessionHasErrors('payment_proof');
        $this->assertSame(0, JobCreditPurchase::count());

        // Only a verified company buys.
        $this->company()->update(['status' => 'menunggu']);
        $this->buy()->assertRedirect(route('company.profile'));
        $this->assertSame(0, JobCreditPurchase::count());
    }

    public function test_posting_with_one_credit_skips_the_transfer_proof(): void
    {
        $this->giveCredits(1);

        $this->postJob(['use_credit' => '1'])->assertSessionHasNoErrors()->assertRedirect();
        $job = JobPosting::where('title', 'Lowongan Kredit Uji')->sole();
        $this->assertSame('menunggu_verifikasi', $job->status);
        $this->assertTrue($job->paid_with_credit);
        $this->assertSame(0, $job->paidPrice());
        $this->assertNull($job->payment_proof_path);
        $this->assertSame(0, $this->company()->job_credits);
        $this->get(route('jobs.posting.status', $job))->assertSee('1 kredit');

        // No credit left: refused, nothing created, never negative.
        $this->postJob(['use_credit' => '1', 'title' => 'Lowongan Kredit Kedua'])->assertSessionHasErrors('use_credit');
        $this->assertSame(0, JobPosting::where('title', 'Lowongan Kredit Kedua')->count());
        $this->assertSame(0, $this->company()->job_credits);

        // The admin still approves it as usual.
        $this->actingAs($this->admin());
        Livewire::test(ListJobPostings::class)->callTableAction('setujui', $job);
        $this->assertSame('aktif', $job->fresh()->status);
    }

    public function test_credit_only_covers_a_plain_reguler_or_magang_posting(): void
    {
        $this->giveCredits(3);

        $this->postJob(['use_credit' => '1', 'package' => 'tenaga_ahli'])->assertSessionHasErrors('use_credit');
        $this->postJob(['use_credit' => '1', 'days' => 45])->assertSessionHasErrors('use_credit');
        $this->postJob(['use_credit' => '1', 'featured' => '1'])->assertSessionHasErrors('use_credit');
        $this->assertSame(3, $this->company()->job_credits);
        $this->assertSame(0, JobPosting::where('title', 'Lowongan Kredit Uji')->count());

        $this->postJob(['use_credit' => '1', 'package' => 'magang'])->assertSessionHasNoErrors();
        $this->assertSame(2, $this->company()->job_credits);
    }

    public function test_spending_is_atomic_and_rejecting_a_credit_posting_refunds_it(): void
    {
        $company = $this->company();
        $company->forceFill(['job_credits' => 1])->save();

        // Two spends against one credit: the second one is refused by the guarded update.
        $this->assertTrue(JobCredits::spend($company));
        $this->assertFalse(JobCredits::spend($company));
        $this->assertSame(0, $company->fresh()->job_credits);

        $company->forceFill(['job_credits' => 1])->save();
        $this->postJob(['use_credit' => '1'])->assertSessionHasNoErrors();
        $job = JobPosting::where('title', 'Lowongan Kredit Uji')->sole();
        $this->assertSame(0, $this->company()->job_credits);

        $this->actingAs($this->admin());
        Livewire::test(ListJobPostings::class)->callTableAction('tolak', $job, data: ['note' => 'Dana belum masuk.']);
        $this->assertSame('ditolak', $job->fresh()->status);
        $this->assertSame(1, $this->company()->job_credits);
    }

    /** A waiting credit-paid posting, with the credit already spent. */
    private function creditPosting(string $title = 'Lowongan Kredit Uji'): JobPosting
    {
        $this->giveCredits(1);
        $this->postJob(['use_credit' => '1', 'title' => $title])->assertSessionHasNoErrors();
        $this->assertSame(0, $this->company()->job_credits);

        return JobPosting::where('title', $title)->sole();
    }

    public function test_every_admin_path_refunds_a_credit_exactly_once(): void
    {
        // 1. Tolak action, then a second edit to the same status and a delete: still one credit back.
        $job = $this->creditPosting('Kredit Tolak');
        $this->actingAs($this->admin());
        Livewire::test(ListJobPostings::class)->callTableAction('tolak', $job, data: ['note' => 'Dana belum masuk.']);
        $this->assertSame(1, $this->company()->job_credits);
        $job->refresh()->update(['status' => 'ditolak', 'title' => 'Kredit Tolak lagi']);
        $job->delete();
        $this->assertSame(1, $this->company()->job_credits);

        // 2. Edit form: status changed to ditolak.
        $job = $this->creditPosting('Kredit Edit');
        $this->actingAs($this->admin());
        Livewire::test(EditJobPosting::class, ['record' => $job->getKey()])
            ->fillForm(['status' => 'ditolak'])->call('save')->assertHasNoFormErrors();
        $this->assertSame('ditolak', $job->fresh()->status);
        $this->assertSame(1, $this->company()->job_credits);
        // Back to waiting and rejected again: the credit was already returned.
        $job->refresh()->update(['status' => 'menunggu_verifikasi']);
        $job->refresh()->update(['status' => 'ditolak']);
        $this->assertSame(1, $this->company()->job_credits);

        // 3. Delete from the edit page.
        $job = $this->creditPosting('Kredit Hapus');
        $this->actingAs($this->admin());
        Livewire::test(EditJobPosting::class, ['record' => $job->getKey()])->callAction(DeleteAction::class);
        $this->assertModelMissing($job);
        $this->assertSame(1, $this->company()->job_credits);

        // An approved credit posting used its credit: deleting it later refunds nothing.
        $job = $this->creditPosting('Kredit Tayang');
        $this->actingAs($this->admin());
        Livewire::test(ListJobPostings::class)->callTableAction('setujui', $job);
        $job->fresh()->delete();
        $this->assertSame(0, $this->company()->job_credits);

        // A posting paid by transfer never adds credits.
        $paid = JobPosting::where('paid_with_credit', false)->where('status', 'menunggu_verifikasi')->first()
            ?? JobPosting::where('paid_with_credit', false)->firstOrFail();
        $paid->update(['status' => 'menunggu_verifikasi']);
        $paid->update(['status' => 'ditolak']);
        $this->assertSame(0, $this->company()->job_credits);
    }

    public function test_approve_and_reject_act_only_on_a_waiting_posting(): void
    {
        $job = $this->creditPosting();
        $this->actingAs($this->admin());

        // Someone else rejected it in the meantime (the action was already open): nothing changes, nothing is logged.
        JobPosting::whereKey($job->getKey())->update(['status' => 'ditolak']);
        $this->assertFalse(JobReview::approve($job));
        $this->assertSame('ditolak', $job->fresh()->status);
        $this->assertNull($job->fresh()->approved_at);
        $this->assertSame(0, AdminActivity::where('action', 'job_approved')->count());

        $this->assertFalse(JobReview::reject($job));
        $this->assertSame(0, AdminActivity::where('action', 'job_rejected')->count());

        // A waiting one goes through exactly once.
        JobPosting::whereKey($job->getKey())->update(['status' => 'menunggu_verifikasi']);
        $this->assertTrue(JobReview::approve($job));
        $this->assertFalse(JobReview::approve($job));
        $this->assertSame(1, AdminActivity::where('action', 'job_approved')->count());
        $this->assertSame('aktif', $job->fresh()->status);
    }

    public function test_credit_postings_wait_in_the_payment_queue(): void
    {
        $job = $this->creditPosting();
        $expected = JobPosting::where('status', 'menunggu_verifikasi')->where(fn ($q) => $q->whereNotNull('payment_proof_path')->orWhere('paid_with_credit', true))->count();
        $this->actingAs($this->admin());

        preg_match('/Menunggu cek bayar\s*(\d+)/', preg_replace('/\s+/', ' ', strip_tags(Livewire::test(JobPostingStats::class)->html())), $m);
        $this->assertSame($expected, (int) $m[1]);
        Livewire::test(ListJobPostings::class)->filterTable('payment_pending', true)->assertCanSeeTableRecords([$job]);
    }

    public function test_an_invalid_old_quantity_falls_back_to_a_bundle_on_sale(): void
    {
        $page = $this->actingAs($this->hrd())->withSession(['_old_input' => ['quantity' => '7']])->get('/perusahaan/kredit')->assertOk();
        $page->assertSee('qty: 5', false)->assertSee('>Rp400.000</b>', false);
    }

    public function test_bundle_discounts_are_set_on_the_price_page(): void
    {
        $this->actingAs($this->admin());

        Livewire::test(JobPriceSettings::class)
            ->assertSee('Diskon bundel 10 kredit')
            ->call('step', 'bundle_discount.5', 5)->assertSet('values.bundle_discount.5', 25)
            ->call('step', 'bundle_discount.5', 5000)->assertSet('values.bundle_discount.5', 25)
            ->call('step', 'bundle_discount.10', -5)->call('step', 'bundle_discount.10', -5)->call('step', 'bundle_discount.10', -5)
            ->call('step', 'bundle_discount.10', -5)->call('step', 'bundle_discount.10', -5)->call('step', 'bundle_discount.10', -5)
            ->call('step', 'bundle_discount.10', -5)->assertSet('values.bundle_discount.10', 0)
            ->callAction('save');

        $this->assertSame(['quantity' => 5, 'unit' => 100000, 'discount' => 25, 'price' => 375000], JobPrices::bundle(5));
        $this->assertStringContainsString('Diskon bundel 5 kredit: 20% → 25%', AdminActivity::where('action', 'price_changed')->sole()->description);
    }
}
