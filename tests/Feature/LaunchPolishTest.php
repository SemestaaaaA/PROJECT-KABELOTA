<?php

namespace Tests\Feature;

use App\Models\JobPosting;
use App\Models\Talent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** Small issues found auditing the first live deploy (empty database, shared links). */
class LaunchPolishTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_typed_daftar_link_opens_the_sign_up_tab(): void
    {
        $this->get('/daftar')->assertRedirect(route('home'))->assertSessionHas('open_auth', 'daftar');
    }

    public function test_empty_talent_list_without_filters_does_not_blame_the_filters(): void
    {
        Talent::query()->delete(); // another class may have seeded the shared test database
        $this->get(route('talents.index'))->assertOk()
            ->assertSee('Belum ada talenta yang tampil')->assertDontSee('Filter yang dipilih terlalu ketat');

        $this->get(route('talents.index', ['jenjang' => [9]]))->assertOk()->assertSee('Filter yang dipilih terlalu ketat');
    }

    public function test_home_hides_the_latest_jobs_band_when_there_are_none(): void
    {
        JobPosting::query()->delete();
        $this->get(route('home'))->assertOk()->assertDontSee('id="job-h"', false);
    }

    public function test_www_is_redirected_to_the_bare_domain(): void
    {
        $this->assertStringContainsString('RewriteCond %{HTTP_HOST} ^www\.(.+)$ [NC]', file_get_contents(public_path('.htaccess')));
    }

    public function test_public_counters_wait_for_ten_talents(): void
    {
        Talent::query()->delete();
        Talent::factory()->count(9)->create(['is_visible' => true]);
        $this->get(route('home'))->assertOk()->assertDontSee('Kabelota dalam angka');
        $this->get(route('talents.index'))->assertOk()->assertDontSee('<dl class="pool">', false);

        Talent::factory()->create(['is_visible' => true]);
        Cache::flush();
        $this->get(route('home'))->assertOk()->assertSee('Kabelota dalam angka');
        $this->get(route('talents.index'))->assertOk()->assertSee('<dl class="pool">', false);
    }

    public function test_legal_pages_have_no_draft_banner_or_placeholders(): void
    {
        foreach (['privacy', 'terms'] as $name) {
            $html = $this->get(route($name))->assertOk()->assertDontSee('draft-note', false)->getContent();
            $this->assertDoesNotMatchRegularExpression('/\[(jangka waktu|kurung siku|ketentuan refund|pengadilan yang dipilih|email petugas[^\]]*)\]/', $html);
        }
    }

    public function test_php_version_is_not_advertised(): void
    {
        $this->get(route('home'))->assertHeaderMissing('X-Powered-By');
    }

    public function test_two_factor_code_boxes_have_indonesian_labels(): void
    {
        $this->assertSame('Karakter ke-2 dari 6', __('filament::components/input/one-time-code.aria_label', ['position' => 2, 'count' => 6]));
    }
}
