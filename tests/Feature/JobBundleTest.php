<?php

namespace Tests\Feature;

use App\Filament\Pages\JobPriceSettings;
use App\Filament\Resources\JobCreditPurchases\Pages\ListJobCreditPurchases;
use App\Filament\Resources\JobPostings\Pages\ListJobPostings;
use App\Filament\Resources\JobPostings\Widgets\JobPostingStats;
use App\Models\AdminActivity;
use App\Models\Company;
use App\Models\JobCreditPurchase;
use App\Models\JobPosting;
use App\Models\User;
use App\Support\JobCredits;
use App\Support\JobPrices;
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
        $this->assertSame(['quantity' => 5, 'unit' => 100000, 'discount' => 10, 'price' => 450000], JobPrices::bundle(5));
        $this->assertSame(800000, JobPrices::bundle(10)['price']);

        JobPrices::save(['packages' => ['reguler' => 120000], 'bundle_discount' => [5 => 15]], $this->admin());
        $this->assertSame(510000, JobPrices::bundle(5)['price']);
        $this->assertSame(960000, JobPrices::bundle(10)['price']);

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
            ->assertSee('Rp450.000')->assertSee('Rp800.000')->assertSee('Hemat 10%');

        $this->buy(5)->assertRedirect(route('company.credits'))->assertSessionHasNoErrors();
        $purchase = JobCreditPurchase::sole();
        $this->assertSame('menunggu', $purchase->status);
        $this->assertSame(5, $purchase->quantity);
        $this->assertSame(450000, $purchase->price);
        $this->assertNotNull($purchase->proof_path);
        $this->assertSame(0, $this->company()->job_credits);
        $this->get('/perusahaan/kredit')->assertSee('Menunggu verifikasi');

        // A later price change does not touch the purchase.
        JobPrices::save(['packages' => ['reguler' => 200000]], $this->admin());
        $this->assertSame(450000, $purchase->fresh()->price);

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
        $this->assertSame($revenue + 450000, $this->revenue());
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
        $this->assertSame(800000, $purchase->price);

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
        Livewire::test(ListJobPostings::class)->callTableAction('tolak', $job);
        $this->assertSame('ditolak', $job->fresh()->status);
        $this->assertSame(1, $this->company()->job_credits);
    }

    public function test_bundle_discounts_are_set_on_the_price_page(): void
    {
        $this->actingAs($this->admin());

        Livewire::test(JobPriceSettings::class)
            ->assertSee('Diskon bundel 10 kredit')
            ->call('step', 'bundle_discount.5', 5)->assertSet('values.bundle_discount.5', 15)
            ->call('step', 'bundle_discount.5', 5000)->assertSet('values.bundle_discount.5', 15)
            ->call('step', 'bundle_discount.10', -5)->call('step', 'bundle_discount.10', -5)->call('step', 'bundle_discount.10', -5)
            ->call('step', 'bundle_discount.10', -5)->call('step', 'bundle_discount.10', -5)->assertSet('values.bundle_discount.10', 0)
            ->callAction('save');

        $this->assertSame(['quantity' => 5, 'unit' => 100000, 'discount' => 15, 'price' => 425000], JobPrices::bundle(5));
        $this->assertStringContainsString('Diskon bundel 5 kredit: 10% → 15%', AdminActivity::where('action', 'price_changed')->sole()->description);
    }
}
