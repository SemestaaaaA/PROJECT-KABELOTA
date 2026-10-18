<?php

namespace Tests\Feature;

use App\Filament\Pages\JobPriceSettings;
use App\Models\AdminActivity;
use App\Support\JobPrices;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\WarTenderHelpers;
use Tests\TestCase;

/** War Tender price: one fixed package up to 20 positions and 30 days, extra blocks of 20, extra days per day. */
class WarTenderPriceTest extends TestCase
{
    use RefreshDatabase;
    use WarTenderHelpers;

    protected bool $seed = true;

    public function test_defaults_come_from_config(): void
    {
        $this->assertSame(750000, JobPrices::tenderPrice());
        $this->assertSame(750000, JobPrices::tenderExtraBlock());
        $this->assertSame(30, JobPrices::tenderDays());
        $this->assertSame(20, JobPrices::tenderBlockSize());
    }

    public function test_sixteen_positions_cost_the_fixed_package(): void
    {
        $quote = JobPrices::tenderQuote(16, null);

        $this->assertSame([
            'positions' => 16, 'covered' => 20, 'base' => 750000, 'blocks' => 0, 'block_price' => 750000, 'extra_blocks' => 0,
            'days' => 30, 'extra_days' => 0, 'day_rate' => 10000, 'extra' => 0, 'total' => 750000,
        ], $quote);
        $this->assertSame(750000, JobPrices::tenderQuote(1, null)['total']);
        $this->assertSame(750000, JobPrices::tenderQuote(20, null)['total']);
    }

    public function test_more_than_twenty_positions_add_a_block_each_twenty(): void
    {
        $this->assertEquals(['blocks' => 1, 'covered' => 40, 'extra_blocks' => 750000, 'total' => 1500000], array_intersect_key(JobPrices::tenderQuote(21, null), array_flip(['blocks', 'covered', 'extra_blocks', 'total'])));
        $this->assertSame(1500000, JobPrices::tenderQuote(40, null)['total']);
        $this->assertSame(2250000, JobPrices::tenderQuote(41, null)['total']);
        $this->assertSame(2250000, JobPrices::tenderQuote(60, null)['total']);
        $this->assertSame(60, JobPrices::tenderQuote(60, null)['covered']);
    }

    public function test_extra_days_use_the_per_day_rate_between_base_and_max(): void
    {
        $quote = JobPrices::tenderQuote(16, 45);
        $this->assertSame([45, 15, 150000, 900000], [$quote['days'], $quote['extra_days'], $quote['extra'], $quote['total']]);

        // Never below the base days, never above max_days.
        $this->assertSame([30, 750000], [JobPrices::tenderQuote(16, 10)['days'], JobPrices::tenderQuote(16, 10)['total']]);
        $max = JobPrices::tenderQuote(60, 500);
        $this->assertSame(90, $max['days']);
        $this->assertSame(2250000 + 60 * 10000, $max['total']);
    }

    public function test_without_custom_duration_the_days_stay_at_the_base(): void
    {
        config(['kabelota.package' => 'basic']);
        JobPrices::flush();

        $quote = JobPrices::tenderQuote(16, 60);
        $this->assertSame([30, 0, 750000], [$quote['days'], $quote['extra'], $quote['total']]);
    }

    public static function packages(): array
    {
        return ['basic' => ['basic', false], 'standard' => ['standard', true], 'pro' => ['pro', true]];
    }

    #[DataProvider('packages')]
    public function test_admin_override_applies_only_with_price_settings(string $package, bool $on): void
    {
        JobPrices::save(['tender_price' => 900000, 'tender_extra_block_price' => 500000], $this->admin());
        config(['kabelota.package' => $package]);
        JobPrices::flush();

        $this->assertSame($on ? 900000 : 750000, JobPrices::tenderPrice());
        $this->assertSame($on ? 1400000 : 1500000, JobPrices::tenderQuote(21, null)['total']);
    }

    public function test_price_page_steps_and_saves_the_tender_prices(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);

        Livewire::test(JobPriceSettings::class)
            ->assertSee('Paket Tender Proyek')
            ->assertSee('Tambahan per 20 posisi Tender Proyek')
            ->assertSee('Rp750.000')
            ->call('step', 'tender_price', 50000)->assertSet('values.tender_price', 800000)
            ->call('step', 'tender_extra_block_price', -100000)->assertSet('values.tender_extra_block_price', 650000)
            ->call('step', 'tender_price', 7000)->assertSet('values.tender_price', 800000)
            ->callAction('save')
            ->assertHasNoErrors();

        $this->assertSame(800000, JobPrices::tenderPrice());
        $this->assertSame(650000, JobPrices::tenderExtraBlock());
        $this->assertStringContainsString('Paket Tender Proyek: Rp750.000 → Rp800.000', AdminActivity::where('action', 'price_changed')->sole()->description);
    }

    public function test_price_page_validates_the_tender_prices(): void
    {
        $this->actingAs($this->admin());

        Livewire::test(JobPriceSettings::class)->set('values.tender_price', -1)->callAction('save')->assertHasErrors(['values.tender_price']);
        Livewire::test(JobPriceSettings::class)->set('values.tender_extra_block_price', JobPrices::max('tender_extra_block_price') + 1)->callAction('save')->assertHasErrors(['values.tender_extra_block_price']);

        $page = Livewire::test(JobPriceSettings::class)->set('values.tender_price', JobPrices::max('tender_price') - 50000);
        $page->call('step', 'tender_price', 100000)->assertSet('values.tender_price', JobPrices::max('tender_price'));
        $this->assertSame(750000, JobPrices::tenderPrice());
    }

    public function test_tender_prices_are_hidden_from_the_page_without_war_tender(): void
    {
        config(['kabelota.features.war_tender' => 'pro', 'kabelota.package' => 'standard']);
        $this->actingAs($this->admin());

        Livewire::test(JobPriceSettings::class)->assertDontSee('Paket Tender Proyek')
            ->call('step', 'tender_price', 50000)->assertSet('values.tender_price', 750000);
    }

    public function test_largest_tender_stays_within_the_price_column(): void
    {
        JobPrices::save([
            'tender_price' => JobPrices::max('tender_price'), 'tender_extra_block_price' => JobPrices::max('tender_extra_block_price'),
            'extra_day' => JobPrices::max('extra_day'),
        ], $this->admin());

        $this->assertLessThan(4_294_967_295, JobPrices::tenderQuote(60, JobPrices::maxDays())['total']);
    }
}
