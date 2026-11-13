<?php

namespace Tests\Feature;

use App\Filament\Pages\JobPriceSettings;
use App\Filament\Resources\JobPostings\Widgets\JobPostingStats;
use App\Models\AdminActivity;
use App\Models\AppSetting;
use App\Models\JobPosting;
use App\Models\User;
use App\Support\JobPrices;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** N6 Harga lowongan: admin overrides the config prices; postings keep the price they were created with. */
class JobPricesTest extends TestCase
{
    /** Each fake transfer slip gets its own size, so it is a different file (one slip pays once, K-15). */
    private static int $slips = 0;

    use RefreshDatabase;

    protected bool $seed = true;

    public static function packages(): array
    {
        return ['basic' => ['basic', false], 'standard' => ['standard', true], 'pro' => ['pro', true]];
    }

    private function admin(): User
    {
        return User::where('role', 'admin')->firstOrFail();
    }

    private function hrd(): User
    {
        return User::where('email', 'hrd@demo.kabelota.test')->firstOrFail();
    }

    private function postJob(string $title, string $package = 'reguler'): JobPosting
    {
        Storage::fake('local');
        $this->actingAs($this->hrd())->post('/lowongan/pasang', [
            'title' => $title, 'location' => 'Palu', 'duration_months' => 6,
            'description' => 'Mengawasi pekerjaan jalan dan menyusun laporan harian untuk paket uji coba.',
            'package' => $package, 'payment_proof' => UploadedFile::fake()->image('bukti.jpg', 10 + self::$slips++),
        ])->assertRedirect();

        return JobPosting::where('title', $title)->firstOrFail();
    }

    public function test_defaults_come_from_config(): void
    {
        $this->assertSame(50000, JobPrices::package('magang'));
        $this->assertSame(100000, JobPrices::package('reguler'));
        $this->assertSame(200000, JobPrices::package('tenaga_ahli'));
        $this->assertSame(10000, JobPrices::extraDay());
        $this->assertSame(100000, JobPrices::featured());
        $this->assertSame(30, JobPrices::days('reguler'));
        $this->assertSame(['label' => 'Magang', 'price' => 50000, 'days' => 14], JobPrices::packages()['magang']);
        $this->assertSame('Rp1.250.000', JobPrices::rupiah(1250000));
    }

    public function test_existing_postings_were_backfilled_with_their_price(): void
    {
        $this->assertSame(0, JobPosting::whereNull('price')->count());
        $this->assertSame(200000, JobPosting::where('package', 'tenaga_ahli')->first()->paidPrice());
    }

    #[DataProvider('packages')]
    public function test_override_applies_only_inside_the_package(string $package, bool $on): void
    {
        JobPrices::save(['packages' => ['reguler' => 150000], 'extra_day' => 15000, 'featured' => 120000], $this->admin());
        config(['kabelota.package' => $package]);
        JobPrices::flush();

        $this->assertSame($on ? 150000 : 100000, JobPrices::package('reguler'));
        $this->assertSame($on ? 15000 : 10000, JobPrices::extraDay());
        $this->assertSame($on ? 120000 : 100000, JobPrices::featured());
        $this->assertSame(50000, JobPrices::package('magang'));

        // The public price list and the posting wizard read the same values.
        $this->get('/untuk-perusahaan')->assertOk()->assertSee($on ? 'Rp150.000' : 'Rp100.000');
        $this->actingAs($this->hrd())->get('/lowongan/pasang')->assertOk()->assertSee($on ? 'Rp150.000' : 'Rp100.000');
    }

    #[DataProvider('packages')]
    public function test_price_page_is_absent_outside_the_package(string $package, bool $on): void
    {
        config(['kabelota.package' => $package]);
        $this->actingAs($this->admin());

        // Job prices need price_settings; the page itself also exists for the paid listing switch (paid_listing).
        $page = $this->get('/admin/harga-lowongan')->assertOk()->assertSee('Tayang profil talenta');
        $on ? $page->assertSee('Paket Reguler') : $page->assertDontSee('Paket Reguler');
        $this->assertTrue(JobPriceSettings::canAccess());

        config(['kabelota.features.paid_listing' => 'pro']);
        $this->get('/admin/harga-lowongan')->assertStatus($on || $package === 'pro' ? 200 : 404);
        $this->assertSame($on, JobPriceSettings::canAccess());
    }

    public function test_steps_change_the_draft_and_never_go_below_zero(): void
    {
        $this->actingAs($this->admin());

        Livewire::test(JobPriceSettings::class)
            ->assertSee('Rp50.000')
            ->call('step', 'packages.magang', 5000)->assertSet('values.packages.magang', 55000)
            ->call('step', 'packages.magang', 100000)->assertSet('values.packages.magang', 155000)
            ->call('step', 'packages.magang', -100000)->call('step', 'packages.magang', -100000)->assertSet('values.packages.magang', 0)
            ->call('step', 'extra_day', -20000)->assertSet('values.extra_day', 0)
            // Only the offered steps and known prices.
            ->call('step', 'packages.magang', 7000)->assertSet('values.packages.magang', 0)
            ->call('step', 'packages.premium', 5000)->assertSet('values.packages', ['magang' => 0, 'reguler' => 100000, 'tenaga_ahli' => 200000]);

        // Nothing is stored until Simpan.
        $this->assertSame(50000, JobPrices::package('magang'));
    }

    public function test_page_groups_prices_per_product_and_flags_unsaved_changes(): void
    {
        $this->actingAs($this->admin());

        $page = Livewire::test(JobPriceSettings::class);
        $this->assertSame(['lowongan', 'kredit', 'tender'], array_keys($page->instance()->groups()));
        $page->assertSee('Lowongan')->assertSee('Kredit dan bundel')->assertSee('Tender Proyek')->assertSee('Tayang profil talenta')
            ->assertSee('Semua harga sudah tersimpan')->assertDontSee('Belum disimpan');

        $page->call('step', 'packages.reguler', 20000)
            ->assertSee('Rp120.000')->assertSee('Tersimpan: Rp100.000')->assertSee('Belum disimpan: 1 perubahan');
    }

    public function test_saving_is_logged_with_old_and_new_values(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);

        Livewire::test(JobPriceSettings::class)
            ->call('step', 'packages.reguler', 20000)
            ->call('step', 'featured', -50000)
            ->callAction('save')
            ->assertHasNoErrors()
            ->assertNotified('Harga lowongan disimpan');

        $this->assertSame(120000, JobPrices::package('reguler'));
        $this->assertSame(50000, JobPrices::featured());

        $activity = AdminActivity::where('action', 'price_changed')->sole();
        $this->assertSame($admin->id, $activity->user_id);
        $this->assertSame('Harga lowongan diubah', $activity->actionLabel());
        $this->assertStringContainsString('Reguler: Rp100.000 → Rp120.000', $activity->description);
        $this->assertStringContainsString('Harga Disorot: Rp100.000 → Rp50.000', $activity->description);
        $this->assertStringNotContainsString('Magang', $activity->description);

        // Saving again without changes writes nothing.
        Livewire::test(JobPriceSettings::class)->callAction('save')->assertNotified('Tidak ada perubahan harga');
        $this->assertSame(1, AdminActivity::where('action', 'price_changed')->count());
    }

    public function test_server_rejects_negative_or_non_numeric_values(): void
    {
        $this->actingAs($this->admin());

        Livewire::test(JobPriceSettings::class)
            ->set('values.packages.magang', -5000)
            ->callAction('save')
            ->assertHasErrors(['values.packages.magang']);
        Livewire::test(JobPriceSettings::class)
            ->set('values.extra_day', 'gratis')
            ->callAction('save')
            ->assertHasErrors(['values.extra_day']);

        $this->assertSame(50000, JobPrices::package('magang'));
        $this->assertSame(0, AdminActivity::where('action', 'price_changed')->count());

        $this->expectException(ValidationException::class);
        JobPrices::save(['packages' => ['reguler' => -1]], $this->admin());
    }

    public function test_limits_keep_every_total_within_the_price_column(): void
    {
        $admin = $this->admin();
        $this->assertSame(1_000_000, JobPrices::max('extra_day'));
        try {
            JobPrices::save(['extra_day' => 1_000_001], $admin);
            $this->fail('extra_day above its maximum must be refused.');
        } catch (ValidationException) {
        }

        // Every price at its maximum, longest duration, Disorot: still fits an unsigned INT price column.
        JobPrices::save([
            'packages' => ['tenaga_ahli' => JobPrices::max('packages.tenaga_ahli')],
            'extra_day' => JobPrices::max('extra_day'), 'featured' => JobPrices::max('featured'),
        ], $admin);
        $this->assertLessThan(4_294_967_295, JobPrices::quote('tenaga_ahli', JobPrices::maxDays(), featured: true)['total']);
        $this->assertLessThan(4_294_967_295, JobPrices::bundle(10)['price']);

        // The page never steps past the per-price maximum.
        $this->actingAs($admin);
        $page = Livewire::test(JobPriceSettings::class)->set('values.extra_day', 950000);
        foreach (range(1, 3) as $i) {
            $page->call('step', 'extra_day', 100000);
        }
        $page->assertSet('values.extra_day', 1_000_000);
    }

    public function test_first_save_works_when_the_settings_row_already_exists(): void
    {
        // Another request created the row first (empty value): saving must update it, not fail on the unique key.
        AppSetting::create(['key' => JobPrices::SETTING, 'value' => []]);
        JobPrices::save(['packages' => ['magang' => 60000]], $this->admin());

        $this->assertSame(1, AppSetting::where('key', JobPrices::SETTING)->count());
        $this->assertSame(60000, JobPrices::package('magang'));
    }

    public function test_price_change_does_not_touch_existing_postings_or_revenue(): void
    {
        $old = $this->postJob('Lowongan Harga Lama');
        $this->assertSame(100000, $old->paidPrice());
        $old->update(['status' => 'aktif', 'approved_at' => now()]);
        $before = $this->revenue();

        JobPrices::save(['packages' => ['reguler' => 175000]], $this->admin());

        $this->assertSame(100000, $old->fresh()->paidPrice());
        $this->assertSame($before, $this->revenue());
        $this->actingAs($this->hrd())->get(route('jobs.posting.status', $old))->assertSee('Rp100.000');

        $new = $this->postJob('Lowongan Harga Baru');
        $this->assertSame(175000, $new->paidPrice());
        $this->get(route('jobs.posting.status', $new))->assertSee('Rp175.000');
    }

    private function revenue(): string
    {
        $this->actingAs($this->admin());
        $html = Livewire::test(JobPostingStats::class)->html();
        preg_match('/Pendapatan bulan ini.*?(Rp[\d.]+)/s', $html, $m);

        return $m[1];
    }
}
