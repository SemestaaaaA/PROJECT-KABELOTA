<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\JobPosting;
use App\Models\Talent;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductionReadinessTest extends TestCase
{
    use RefreshDatabase;

    // Same seeded database as the other feature tests; assertions below count changes, not totals.
    protected bool $seed = true;

    /** Calls the seeder directly: `db:seed` would ask for confirmation once the env is production. */
    private function runSeeder(): void
    {
        app(DatabaseSeeder::class)->setContainer(app())->__invoke();
    }

    public function test_production_seeder_creates_only_the_admin(): void
    {
        $this->app['env'] = 'production'; // deployed servers seed only the admin
        config(['kabelota.admin_password' => 'sandi-admin-yang-panjang', 'kabelota.admin_email' => 'admin@kabelota.id']);

        $before = [User::count(), Talent::count(), Company::count()];

        $this->runSeeder();
        $this->runSeeder(); // safe to run twice

        $this->assertSame([$before[0] + 1, $before[1], $before[2]], [User::count(), Talent::count(), Company::count()]);
        $this->assertSame('admin', User::where('email', 'admin@kabelota.id')->value('role'));
    }

    public function test_production_seeder_refuses_a_weak_admin_password(): void
    {
        $this->app['env'] = 'production';
        config(['kabelota.admin_password' => 'pendek']);

        $this->expectException(\RuntimeException::class);
        $this->runSeeder();
    }

    public function test_demo_seeder_fills_sample_data(): void
    {
        $this->assertSame(50, Talent::count());
        $this->artisan('kabelota:seed-if-empty')->expectsOutputToContain('dilewati')->assertSuccessful();
        $this->assertSame(50, Talent::count());
    }

    public function test_security_headers_and_noindex_outside_production(): void
    {
        $this->get('/')->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }

    public function test_quick_login_is_closed_by_default(): void
    {
        $this->post('/masuk-cepat', ['role' => 'perusahaan'])->assertNotFound();
        $this->assertGuest();
        $this->get('/')->assertDontSee('Masuk tanpa akun', false)->assertDontSee('form="quick-hrd"', false);
    }

    public function test_quick_login_works_on_a_server_with_only_the_admin(): void
    {
        config(['kabelota.admin_password' => 'sandi-admin-yang-panjang', 'kabelota.quick_login' => true]);
        $this->app['env'] = 'production';
        $this->runSeeder(); // admin only; no sample HRD exists yet
        $this->app['env'] = 'testing'; // production would turn CSRF checks back on

        $this->get('/')->assertSee('form="quick-hrd"', false);

        $this->post('/masuk-cepat', ['role' => 'perusahaan']);
        $this->assertTrue(auth()->user()->isCompany());
        $this->assertTrue(auth()->user()->company->isVerified());
        $this->post('/keluar');

        $this->post('/masuk-cepat', ['role' => 'talenta'])->assertRedirect(route('profile.edit'));
        $this->assertTrue(auth()->user()->isTalent());
        $this->assertNotNull(auth()->user()->email_verified_at);
    }

    public function test_preflight_fails_while_quick_login_is_on(): void
    {
        config(['kabelota.quick_login' => true]);
        $this->artisan('kabelota:preflight')->expectsOutputToContain('Masuk cepat')->assertFailed();
    }

    public function test_admin_two_factor_is_required_only_outside_local_and_testing(): void
    {
        $panel = Filament::getPanel('admin');

        $this->assertFalse($panel->isMultiFactorAuthenticationRequired());

        $this->app['env'] = 'production';
        $this->assertTrue($panel->isMultiFactorAuthenticationRequired());
    }

    public function test_robots_blocks_everything_outside_production(): void
    {
        $this->get('/robots.txt')->assertOk()->assertSee('Disallow: /');
    }

    public function test_robots_and_sitemap_in_production(): void
    {
        $this->app['env'] = 'production';
        $job = JobPosting::open()->firstOrFail();

        $this->get('/robots.txt')->assertOk()->assertSee('Disallow: /admin')->assertSee('Sitemap: ');
        $this->get('/sitemap.xml')->assertOk()
            ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
            ->assertSee(route('jobs.index'), false)
            ->assertDontSee(route('jobs.show', $job), false)
            ->assertDontSee('/talenta/', false);

        // Talent profiles never get indexed. Job details need an account now, so crawlers (guests) get no JobPosting data;
        // signed-in users still see it.
        $this->member()->get(route('talents.show', Talent::first()))->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get(route('jobs.show', $job))->assertOk()->assertSee('"@type":"JobPosting"', false)->assertHeaderMissing('X-Robots-Tag');
    }

    public function test_analytics_script_only_when_configured(): void
    {
        $this->get('/')->assertDontSee('data-website-id', false);

        config(['kabelota.analytics' => ['host' => 'https://cloud.umami.is', 'website_id' => 'abc-123']]);
        $this->get('/')->assertSee('https://cloud.umami.is/script.js', false)->assertSee('data-website-id="abc-123"', false);
    }

    public function test_preflight_blocks_launch_with_placeholder_settings(): void
    {
        config(['kabelota.bank' => ['name' => 'Bank Mandiri', 'number' => '000-00-0000000-0', 'holder' => 'Kabelota (placeholder)']]);
        $this->artisan('kabelota:preflight')
            ->expectsOutputToContain('APP_ENV=testing')
            ->expectsOutputToContain('Rekening pembayaran masih placeholder')
            ->assertFailed();
    }

    public function test_preflight_accepts_the_built_in_real_account(): void
    {
        $this->artisan('kabelota:preflight')->expectsOutputToContain('Rekening: Bank Sulteng')->assertFailed();
    }
}
