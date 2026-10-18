<?php

namespace Tests\Feature;

use App\Filament\Resources\JobPostings\Pages\ListJobPostings;
use App\Models\JobPosting;
use App\Models\User;
use App\Support\JobPrices;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** N5 Durasi tayang kustom: base days of the package up to 90, extra days at the per-day rate, no discount. */
class JobDurationTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public static function packages(): array
    {
        return ['basic' => ['basic', false], 'standard' => ['standard', true], 'pro' => ['pro', true]];
    }

    private function hrd(): User
    {
        return User::where('email', 'hrd@demo.kabelota.test')->firstOrFail();
    }

    private function postJob(array $data): TestResponse
    {
        Storage::fake('local');

        return $this->actingAs($this->hrd())->post('/lowongan/pasang', $data + [
            'title' => 'Lowongan Durasi Uji', 'location' => 'Palu', 'duration_months' => 6,
            'description' => 'Mengawasi pekerjaan jalan dan menyusun laporan harian untuk paket uji coba.',
            'package' => 'reguler', 'payment_proof' => UploadedFile::fake()->image('bukti.jpg'),
        ]);
    }

    private function job(): JobPosting
    {
        return JobPosting::where('title', 'Lowongan Durasi Uji')->firstOrFail();
    }

    public function test_quote_adds_the_per_day_rate_above_the_base_days(): void
    {
        $this->assertSame(['package' => 100000, 'days' => 30, 'extra_days' => 0, 'extra' => 0, 'featured' => 0, 'total' => 100000], JobPrices::quote('reguler'));
        $this->assertSame(250000, JobPrices::quote('reguler', 45)['total']);
        $this->assertSame(50000 + 76 * 10000, JobPrices::quote('magang', 90)['total']);
        // Fewer days than the base never lowers the price.
        $this->assertSame(['package' => 100000, 'days' => 30, 'extra_days' => 0, 'extra' => 0, 'featured' => 0, 'total' => 100000], JobPrices::quote('reguler', 10));
    }

    #[DataProvider('packages')]
    public function test_duration_field_and_price_follow_the_package(string $package, bool $on): void
    {
        config(['kabelota.package' => $package]);

        $form = $this->actingAs($this->hrd())->get('/lowongan/pasang')->assertOk();
        foreach (['name="days"', 'Lama tayang', 'Tambahan hari'] as $text) {
            $on ? $form->assertSee($text, false) : $form->assertDontSee($text, false);
        }
        $form->assertSee('Ringkasan harga');

        $this->postJob(['days' => 45])->assertRedirect()->assertSessionHasNoErrors();
        $job = $this->job();

        // Outside the package the requested days are ignored: the base days and price apply.
        $this->assertSame($on ? 45 : 30, $job->days);
        $this->assertSame($on ? 250000 : 100000, $job->paidPrice());
        $this->assertSame(today()->addDays($on ? 45 : 30)->toDateString(), $job->closes_at->toDateString());

        $status = $this->get(route('jobs.posting.status', $job))->assertOk()->assertSee($on ? 'Rp250.000' : 'Rp100.000');
        $on ? $status->assertSee('45 hari') : $status->assertSee('30 hari');
    }

    public function test_server_validates_the_days(): void
    {
        foreach ([[29, 'reguler'], [91, 'reguler'], [13, 'magang'], ['banyak', 'reguler'], [45.5, 'reguler']] as [$days, $package]) {
            $this->postJob(['days' => $days, 'package' => $package])->assertSessionHasErrors('days');
        }
        $this->assertSame(0, JobPosting::where('title', 'Lowongan Durasi Uji')->count());

        $this->postJob(['days' => 14, 'package' => 'magang'])->assertSessionHasNoErrors();
        $this->assertSame(50000, $this->job()->paidPrice());

        // Leaving it empty means the base days.
        JobPosting::where('title', 'Lowongan Durasi Uji')->delete();
        $this->postJob(['days' => ''])->assertSessionHasNoErrors();
        $this->assertSame(30, $this->job()->days);
    }

    public function test_array_inputs_fail_validation_instead_of_crashing(): void
    {
        $this->postJob(['package' => ['reguler']])->assertSessionHasErrors('package');
        $this->postJob(['days' => ['45']])->assertSessionHasErrors('days');
        $this->assertSame(0, JobPosting::where('title', 'Lowongan Durasi Uji')->count());
    }

    public function test_price_uses_the_current_per_day_rate_and_is_kept_afterwards(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();
        JobPrices::save(['extra_day' => 15000], $admin);

        $this->postJob(['days' => 40])->assertSessionHasNoErrors();
        $this->assertSame(100000 + 10 * 15000, $this->job()->paidPrice());

        JobPrices::save(['extra_day' => 50000], $admin);
        $this->assertSame(250000, $this->job()->fresh()->paidPrice());
    }

    public function test_admin_approval_uses_the_stored_days(): void
    {
        $this->postJob(['days' => 60])->assertSessionHasNoErrors();
        $job = $this->job();
        // Even if the client stops paying for custom durations, the bought days stay.
        config(['kabelota.package' => 'basic']);

        $this->actingAs(User::where('role', 'admin')->firstOrFail());
        Livewire::test(ListJobPostings::class)->callTableAction('setujui', $job);

        $job->refresh();
        $this->assertSame('aktif', $job->status);
        $this->assertSame(today()->addDays(60)->toDateString(), $job->closes_at->toDateString());
    }

    public function test_existing_postings_were_backfilled_with_their_base_days(): void
    {
        $this->assertSame(0, JobPosting::whereNull('days')->count());
        $this->assertSame(14, JobPosting::where('package', 'magang')->first()->days);
    }
}
