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

/** N1 Lowongan Disorot: an extra fee at posting time; live featured postings lead /lowongan with a badge. */
class JobFeaturedTest extends TestCase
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

    private function admin(): User
    {
        return User::where('role', 'admin')->firstOrFail();
    }

    private function postJob(array $data = []): TestResponse
    {
        Storage::fake('local');

        return $this->actingAs($this->hrd())->post('/lowongan/pasang', $data + [
            'title' => 'Lowongan Sorot Uji', 'location' => 'Palu', 'duration_months' => 6,
            'description' => 'Mengawasi pekerjaan jalan dan menyusun laporan harian untuk paket uji coba.',
            'package' => 'magang', 'payment_proof' => UploadedFile::fake()->image('bukti.jpg'),
        ]);
    }

    private function job(): JobPosting
    {
        return JobPosting::where('title', 'Lowongan Sorot Uji')->firstOrFail();
    }

    private function approve(JobPosting $job): void
    {
        $this->actingAs($this->admin());
        Livewire::test(ListJobPostings::class)->callTableAction('setujui', $job);
    }

    /** Title of the first job card on the page. */
    private function firstCard(string $html): string
    {
        preg_match('#<h3><a href="[^"]+">([^<]+)</a></h3>#', $html, $m);

        return html_entity_decode($m[1] ?? '');
    }

    public function test_quote_adds_the_featured_price(): void
    {
        $this->assertSame(150000, JobPrices::quote('magang', null, featured: true)['total']);
        $this->assertSame(100000, JobPrices::quote('magang', null, featured: true)['featured']);
        $this->assertSame(50000 + 6 * 10000 + 100000, JobPrices::quote('magang', 20, featured: true)['total']);

        JobPrices::save(['featured' => 125000], $this->admin());
        $this->assertSame(175000, JobPrices::quote('magang', null, featured: true)['total']);

        config(['kabelota.package' => 'basic']);
        JobPrices::flush();
        $this->assertSame(['package' => 50000, 'days' => 14, 'extra_days' => 0, 'extra' => 0, 'featured' => 0, 'total' => 50000], JobPrices::quote('magang', null, featured: true));
    }

    #[DataProvider('packages')]
    public function test_featured_option_follows_the_package(string $package, bool $on): void
    {
        config(['kabelota.package' => $package]);

        $form = $this->actingAs($this->hrd())->get('/lowongan/pasang')->assertOk();
        foreach (['name="featured"', 'Sorot lowongan ini'] as $text) {
            $on ? $form->assertSee($text, false) : $form->assertDontSee($text, false);
        }

        $this->postJob(['featured' => '1'])->assertSessionHasNoErrors();
        $job = $this->job();
        $this->assertSame($on, $job->is_featured);
        $this->assertSame($on ? 150000 : 50000, $job->paidPrice());

        $this->approve($job);
        $job->refresh();
        $on ? $this->assertSame($job->closes_at->toDateString(), $job->featured_until->toDateString()) : $this->assertNull($job->featured_until);

        $list = $this->get('/lowongan')->assertOk();
        if ($on) {
            $this->assertSame('Lowongan Sorot Uji', $this->firstCard($list->getContent()));
            $list->assertSee('b-featured', false);
            $this->get(route('jobs.show', $job))->assertSee('Disorot');
        } else {
            $this->assertNotSame('Lowongan Sorot Uji', $this->firstCard($list->getContent()));
            $list->assertDontSee('b-featured', false);
        }
    }

    public function test_featured_badge_and_order_drop_when_the_package_is_downgraded_or_the_period_ends(): void
    {
        $this->postJob(['featured' => '1'])->assertSessionHasNoErrors();
        $job = $this->job();
        $this->approve($job);
        $this->assertSame('Lowongan Sorot Uji', $this->firstCard($this->get('/lowongan')->getContent()));

        // Downgrade: the posting keeps its data, the highlight is gone.
        config(['kabelota.package' => 'basic']);
        $this->get('/lowongan')->assertDontSee('b-featured', false);
        $this->assertTrue($job->fresh()->is_featured);

        config(['kabelota.package' => 'pro']);
        $job->update(['featured_until' => today()->subDay()]);
        $html = $this->get('/lowongan')->getContent();
        $this->assertNotSame('Lowongan Sorot Uji', $this->firstCard($html));
        $this->assertStringNotContainsString('b-featured', $html);
    }

    public function test_a_free_featured_price_still_features_the_posting(): void
    {
        JobPrices::save(['featured' => 0], $this->admin());

        $this->postJob(['featured' => '1'])->assertSessionHasNoErrors();
        $this->assertTrue($this->job()->is_featured);
        $this->assertSame(50000, $this->job()->paidPrice());
    }

    public function test_unchecked_box_is_a_normal_posting(): void
    {
        $this->postJob()->assertSessionHasNoErrors();
        $this->assertFalse($this->job()->is_featured);
        $this->assertSame(50000, $this->job()->paidPrice());

        JobPosting::where('title', 'Lowongan Sorot Uji')->delete();
        $this->postJob(['featured' => 'ya'])->assertSessionHasErrors('featured');
    }

    public function test_featured_frame_shows_on_list_home_company_page_and_detail(): void
    {
        $this->member();
        $this->postJob(['featured' => '1'])->assertSessionHasNoErrors();
        $job = $this->job();
        $this->approve($job);
        auth()->logout();

        foreach (['/lowongan', '/', route('companies.show', $job->company)] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertMatchesRegularExpression('#<article class="job[^"]*\bis-featured\b#', $html, $url);
            $this->assertStringContainsString('<span class="badge b-featured"><i class="ph ph-star" aria-hidden="true"></i> Disorot</span>', $html, $url);
        }

        $this->member()->get(route('jobs.show', $job))->assertOk()->assertSee('<article class="cv is-featured">', false)->assertSee('b-featured', false);

        $job->update(['featured_until' => today()->subDay()]);
        $this->get(route('jobs.show', $job))->assertDontSee('cv is-featured', false);
    }

    #[DataProvider('packages')]
    public function test_admin_sees_and_filters_featured_postings(string $package, bool $on): void
    {
        $this->postJob(['featured' => '1'])->assertSessionHasNoErrors();
        $featured = $this->job();
        $plain = JobPosting::where('title', '!=', 'Lowongan Sorot Uji')->firstOrFail();
        config(['kabelota.package' => $package]);
        $this->actingAs($this->admin());

        $list = Livewire::test(ListJobPostings::class);
        if ($on) {
            $list->assertTableColumnVisible('is_featured')->assertTableFilterVisible('is_featured')
                ->filterTable('is_featured', true)
                ->assertCanSeeTableRecords([$featured])->assertCanNotSeeTableRecords([$plain]);
        } else {
            $list->assertTableColumnHidden('is_featured')->assertTableFilterHidden('is_featured');
        }
    }
}
