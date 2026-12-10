<?php

namespace Tests\Feature;

use App\Models\JobPosting;
use App\Models\Talent;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
