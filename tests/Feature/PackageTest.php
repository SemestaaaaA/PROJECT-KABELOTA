<?php

namespace Tests\Feature;

use App\Filament\Pages\Auth\EditProfile;
use App\Filament\Resources\AdminActivities\AdminActivityResource;
use App\Filament\Widgets;
use App\Models\AdminActivity;
use App\Models\Certification;
use App\Models\JobApplication;
use App\Models\Talent;
use App\Models\User;
use App\Notifications\SkkExpiring;
use App\Support\JobPrices;
use App\Support\Package;
use App\Support\SiteText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Paket basic < standard < pro: features outside the package are absent (404, no markup, no menu), data stays. */
class PackageTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    /** Features each package includes (existing plus reserved keys). */
    private const INCLUDED = [
        'basic' => ['war_tender', 'paid_listing', 'testimonials'],
        'standard' => ['war_tender', 'paid_listing', 'testimonials', 'cms', 'skk_verification', 'profile_completeness', 'admin_profile', 'hire_to_experience', 'price_settings', 'custom_duration', 'featured_listing', 'endorsement', 'shortlist', 'company_members'],
        'pro' => ['war_tender', 'paid_listing', 'testimonials', 'cms', 'skk_verification', 'profile_completeness', 'admin_profile', 'hire_to_experience', 'price_settings', 'custom_duration', 'featured_listing', 'endorsement', 'admin_dashboard', 'job_bundle', 'shortlist', 'compare_talents', 'saved_searches', 'company_members'],
    ];

    /** Add-ons => minimum tier (all enabled in testing via KABELOTA_ADDONS=*). */
    private const ADDONS = ['war_tender' => 'basic', 'shortlist' => 'standard', 'compare_talents' => 'pro', 'saved_searches' => 'pro', 'company_members' => 'standard'];

    public static function packages(): array
    {
        return ['basic' => ['basic'], 'standard' => ['standard'], 'pro' => ['pro']];
    }

    private function use(?string $package): void
    {
        config(['kabelota.package' => $package]);
    }

    private function on(string $package, string $feature): bool
    {
        return in_array($feature, self::INCLUDED[$package], true);
    }

    private function admin(): User
    {
        return User::where('role', 'admin')->firstOrFail();
    }

    /** A visible alumni with one expired certificate. */
    private function talent(): Talent
    {
        $user = User::factory()->create(['role' => 'talenta']);
        $talent = Talent::factory()->create([
            'user_id' => $user->id, 'name' => 'Talenta Uji Paket', 'type' => 'alumni', 'is_visible' => true,
        ]);
        Certification::create([
            'talent_id' => $talent->id, 'jabatan_kerja' => 'Ahli Teknik Jalan', 'jenjang' => 7,
            'issued_at' => today()->subYears(6), 'expires_at' => today()->subMonth(),
        ]);

        return $talent;
    }

    // ---- Helper ----

    public function test_current_package_comes_from_config_and_defaults_to_pro(): void
    {
        $this->assertSame('pro', Package::current());
        $this->assertSame('pro', env('KABELOTA_PACKAGE'));

        $this->use('Standard ');
        $this->assertSame('standard', Package::current());

        // Empty or unknown values fail closed (preflight flags them).
        foreach (['', null, 'premium'] as $bad) {
            $this->use($bad);
            $this->assertSame('basic', Package::current());
            $this->assertFalse(Package::valid());
        }
    }

    #[DataProvider('packages')]
    public function test_has_follows_the_tier_order(string $package): void
    {
        $this->use($package);

        foreach (array_keys(config('kabelota.features')) as $feature) {
            $this->assertSame($this->on($package, $feature), Package::has($feature), "$package / $feature");
        }
    }

    public function test_feature_map_lists_existing_and_reserved_keys(): void
    {
        $this->assertSame([
            'cms' => 'standard',
            'skk_verification' => 'standard',
            'profile_completeness' => 'standard',
            'admin_profile' => 'standard',
            'admin_dashboard' => 'pro',
            'hire_to_experience' => 'standard',
            'war_tender' => ['tier' => 'basic', 'addon' => true],
            'paid_listing' => 'basic',
            'testimonials' => 'basic',
            'price_settings' => 'standard',
            'custom_duration' => 'standard',
            'featured_listing' => 'standard',
            'endorsement' => 'standard',
            'job_bundle' => 'pro',
            'shortlist' => ['tier' => 'standard', 'addon' => true],
            'compare_talents' => ['tier' => 'pro', 'addon' => true],
            'saved_searches' => ['tier' => 'pro', 'addon' => true],
            'company_members' => ['tier' => 'standard', 'addon' => true],
        ], config('kabelota.features'));
    }

    public static function addonCases(): array
    {
        $cases = [];
        foreach (['basic', 'standard', 'pro'] as $package) {
            foreach (['on' => ['*'], 'off' => [], 'list' => ['shortlist', 'saved_searches']] as $mode => $addons) {
                $cases["$package / $mode"] = [$package, $addons];
            }
        }

        return $cases;
    }

    #[DataProvider('addonCases')]
    public function test_addons_need_both_the_tier_and_the_addon_list(string $package, array $addons): void
    {
        $this->use($package);
        config(['kabelota.addons' => $addons]);
        $rank = array_flip(Package::TIERS);

        foreach (self::ADDONS as $feature => $tier) {
            $listed = in_array('*', $addons, true) || in_array($feature, $addons, true);
            $this->assertSame($listed && $rank[$package] >= $rank[$tier], Package::has($feature), "$package / $feature");
        }
        // Plain (non add-on) features ignore the add-on list.
        $this->assertSame($this->on($package, 'cms'), Package::has('cms'));
        $this->assertSame(in_array('*', $addons, true) ? array_keys(self::ADDONS) : array_values(array_intersect(array_keys(self::ADDONS), $addons)), Package::enabledAddons());
    }

    public function test_addon_list_parses_the_env_string_and_flags_unknown_keys(): void
    {
        config(['kabelota.addons' => ' Shortlist , tidak_ada,company_members ']);
        $this->assertSame(['shortlist', 'company_members'], Package::enabledAddons());
        $this->assertSame(['tidak_ada'], Package::unknownAddons());
        $this->assertTrue(Package::has('shortlist'));
        $this->assertFalse(Package::has('compare_talents'));

        $this->artisan('kabelota:preflight')
            ->expectsOutputToContain('Add-on aktif: shortlist, company_members')
            ->expectsOutputToContain('KABELOTA_ADDONS berisi kunci tidak dikenal: tidak_ada');

        config(['kabelota.addons' => []]);
        $this->artisan('kabelota:preflight')->expectsOutputToContain('Add-on: tidak ada');
    }

    public function test_addons_are_off_unless_kabelota_addons_lists_them(): void
    {
        $read = function (string $appEnv): array {
            $saved = [getenv('APP_ENV'), getenv('KABELOTA_ADDONS'), $_ENV, $_SERVER];
            putenv("APP_ENV=$appEnv");
            $_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = $appEnv;
            putenv('KABELOTA_ADDONS');
            unset($_ENV['KABELOTA_ADDONS'], $_SERVER['KABELOTA_ADDONS']);
            try {
                return (require config_path('kabelota.php'))['addons'];
            } finally {
                [$env, $addons, $_ENV, $_SERVER] = $saved;
                putenv($env === false ? 'APP_ENV' : "APP_ENV=$env");
                putenv($addons === false ? 'KABELOTA_ADDONS' : "KABELOTA_ADDONS=$addons");
            }
        };

        $this->assertSame([], $read('local'));
        $this->assertSame([], $read('testing'));
        $this->assertSame([], $read('production'));
        $this->assertSame([], $read('staging'));
    }

    public function test_unknown_feature_throws_outside_production_and_is_off_in_production(): void
    {
        try {
            Package::has('tidak_ada');
            $this->fail('Unknown feature key should throw in testing.');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('tidak_ada', $e->getMessage());
        }

        $this->app['env'] = 'production';
        $this->assertFalse(Package::has('tidak_ada'));
    }

    #[DataProvider('packages')]
    public function test_feature_blade_directive_and_middleware(string $package): void
    {
        $this->use($package);
        $on = $this->on($package, 'cms');

        $html = Blade::render("@feature('cms') <b>ada</b> @else <i>tidak</i> @endfeature", deleteCachedView: true);
        $this->assertSame($on ? '<b>ada</b>' : '<i>tidak</i>', trim($html));

        // Middleware: 404 when off (for everyone, also guests), never a redirect.
        $this->postJson('/cms/mode')->assertStatus($on ? 403 : 404);
        $this->post('/cms/mode')->assertStatus($on ? 403 : 404);
    }

    // ---- CMS ----

    #[DataProvider('packages')]
    public function test_cms(string $package): void
    {
        $admin = $this->admin();
        SiteText::save('home.hero.title', 'Judul Ubahan Admin', $admin, 0);
        $this->use($package);
        $on = $this->on($package, 'cms');
        $this->actingAs($admin);

        $home = $this->withSession(['cms_edit' => true])->get('/')->assertOk();
        if ($on) {
            $home->assertSee('data-cms-toggle', false)->assertSee('data-cms-key', false)->assertSee('Judul Ubahan Admin');
        } else {
            // Default text from the Blade slot, no toggle, no editor markup, no cms.js.
            $home->assertDontSee('data-cms-toggle', false)->assertDontSee('data-cms-key', false)
                ->assertDontSee('cms-editable', false)->assertDontSee('Judul Ubahan Admin')->assertDontSee('Mode edit');
            $this->assertStringNotContainsString('cms', implode(' ', $this->assetUrls($home->getContent())));
            $this->assertFalse(SiteText::editing());
        }

        $calls = [['post', '/cms/mode'], ['put', '/cms/home.hero.title'], ['get', '/cms/home.hero.title/riwayat'], ['post', '/cms/home.hero.title/pulihkan']];
        foreach ($calls as [$method, $url]) {
            $status = $this->json($method, $url, ['html' => 'Coba', 'expected' => 1])->status();
            $on ? $this->assertNotSame(404, $status, $url) : $this->assertSame(404, $status, $url);
        }

        // Without the CMS the stored override is kept untouched for an upgrade.
        if (! $on) {
            $this->assertSame('Judul Ubahan Admin', SiteText::get('home.hero.title'));
        }
    }

    /** @return list<string> */
    private function assetUrls(string $html): array
    {
        preg_match_all('/<(?:script|link)[^>]+(?:src|href)="([^"]+)"/', $html, $m);

        return $m[1];
    }

    // ---- Profile completeness + SKK validity ----

    #[DataProvider('packages')]
    public function test_profile_completeness(string $package): void
    {
        Notification::fake();
        $talent = $this->talent();
        $expiring = Certification::create([
            'talent_id' => $talent->id, 'jabatan_kerja' => 'Ahli Geoteknik', 'jenjang' => 6,
            'issued_at' => today()->subYears(4), 'expires_at' => today()->addDays(10),
        ]);
        $this->use($package);
        $on = $this->on($package, 'profile_completeness');

        $owner = $talent->user;
        $show = $this->actingAs($owner)->get(route('talents.show', $talent))->assertOk();
        $edit = $this->get(route('profile.edit'))->assertOk();
        $index = $this->get(route('talents.index', ['q' => 'Talenta Uji Paket']))->assertOk()->assertSee('Talenta Uji Paket');
        foreach ([[$show, 'Kelengkapan'], [$show, 'Berlaku s.d.'], [$show, '>Kedaluwarsa</span>'], [$edit, 'Kelengkapan profil'], [$index, 'SKK kedaluwarsa']] as [$response, $text]) {
            $on ? $response->assertSee($text, false) : $response->assertDontSee($text, false);
        }

        $company = $this->actingAs(User::where('email', 'hrd@demo.kabelota.test')->firstOrFail())->get(route('company.dashboard'))->assertOk()->assertSee('Profil perusahaan');
        $on ? $company->assertSee('meter-bar', false) : $company->assertDontSee('meter-bar', false);

        // The scheduled reminder is a no-op when off, and never fails.
        $this->artisan('kabelota:remind-skk')->assertSuccessful();
        $on ? Notification::assertSentTo($owner, SkkExpiring::class) : Notification::assertNothingSent();
        $this->assertSame($on, $expiring->fresh()->reminded_at !== null);
    }

    // ---- Admin profile + activity log ----

    #[DataProvider('packages')]
    public function test_admin_profile(string $package): void
    {
        $this->use($package);
        $on = $this->on($package, 'admin_profile');
        $admin = $this->admin();
        $this->actingAs($admin);

        $profile = $this->get('/admin/profile')->assertOk()->assertSee('Aplikasi authenticator');
        foreach (['Foto profil', 'Sesi aktif', 'Aktivitas terakhir Anda', 'Pilih cara Anda diberi tahu'] as $text) {
            $on ? $profile->assertSee($text) : $profile->assertDontSee($text);
        }

        $this->get('/admin/admin-activities')->assertStatus($on ? 200 : 404);
        $this->assertSame($on, AdminActivityResource::canAccess());
        $nav = $this->get('/admin')->assertOk();
        $on ? $nav->assertSee('Riwayat aktivitas') : $nav->assertDontSee('Riwayat aktivitas');

        // Filament's own profile still saves; the custom extras are not reachable.
        Livewire::test(EditProfile::class)->fillForm(['name' => 'Admin Paket Uji'])->call('save')->assertHasNoFormErrors();
        $this->assertSame('Admin Paket Uji', $admin->fresh()->name);
        if (! $on) {
            Livewire::test(EditProfile::class)->assertActionHidden('logoutOtherDevices');
        }

        // Logging still works, so the history is there after an upgrade.
        AdminActivity::record('company_verified', $admin, 'Uji paket');
        $this->assertSame(1, AdminActivity::where('description', 'Uji paket')->count());
    }

    // ---- Admin dashboard ----

    #[DataProvider('packages')]
    public function test_admin_dashboard(string $package): void
    {
        $this->use($package);
        $on = $this->on($package, 'admin_dashboard');
        $this->actingAs($this->admin());

        $page = $this->get('/admin')->assertOk()->assertSee('Perlu tindakan')->assertSee('Pesan masuk')->assertSee('Notifikasi');
        foreach (['Analitik lainnya', 'Pendapatan lowongan'] as $text) {
            $on ? $page->assertSee($text, false) : $page->assertDontSee($text, false);
        }

        foreach ([Widgets\KabelotaStats::class, Widgets\RevenueSummary::class, Widgets\HealthNumbers::class, Widgets\RegistrationsChart::class, Widgets\ExpiringJobsTable::class, Widgets\TopCompaniesTable::class, Widgets\DataQualityStats::class] as $widget) {
            $this->assertSame($on, $widget::canView(), $widget);
        }
        $this->assertTrue(Widgets\ActionQueue::canView());
    }

    // ---- Preflight ----

    public function test_preflight_shows_the_package_and_fails_on_an_invalid_one(): void
    {
        $this->use('standard');
        $this->artisan('kabelota:preflight')->expectsOutputToContain('Paket: Standard')->doesntExpectOutputToContain('KABELOTA_PACKAGE');

        $this->use('premium');
        $this->artisan('kabelota:preflight')->expectsOutputToContain('KABELOTA_PACKAGE tidak dikenal: premium')->assertFailed();

        $this->app['env'] = 'production';
        $this->use('');
        $this->artisan('kabelota:preflight')->expectsOutputToContain('KABELOTA_PACKAGE kosong')->assertFailed();
    }

    public function test_preflight_fails_in_production_when_the_package_was_never_set(): void
    {
        // The config default gave "basic" or "pro", but nobody chose it: launch must not pass silently.
        config(['kabelota.package' => 'pro', 'kabelota.package_set' => false]);
        $this->app['env'] = 'production';
        $this->artisan('kabelota:preflight')->expectsOutputToContain('KABELOTA_PACKAGE belum diisi')->assertFailed();

        config(['kabelota.package_set' => true]);
        $this->artisan('kabelota:preflight')->expectsOutputToContain('Paket: Pro')->doesntExpectOutputToContain('KABELOTA_PACKAGE belum diisi');
    }

    public function test_unset_package_defaults_to_pro_only_for_local_and_testing(): void
    {
        $read = function (?string $appEnv, ?string $package): array {
            $saved = [getenv('APP_ENV'), getenv('KABELOTA_PACKAGE'), $_ENV, $_SERVER];
            foreach (['APP_ENV' => $appEnv, 'KABELOTA_PACKAGE' => $package] as $key => $value) {
                if ($value === null) {
                    putenv($key);
                    unset($_ENV[$key], $_SERVER[$key]);
                } else {
                    putenv("$key=$value");
                    $_ENV[$key] = $_SERVER[$key] = $value;
                }
            }
            try {
                $config = require config_path('kabelota.php');
            } finally {
                [$env, $pkg, $_ENV, $_SERVER] = $saved;
                putenv($env === false ? 'APP_ENV' : "APP_ENV=$env");
                putenv($pkg === false ? 'KABELOTA_PACKAGE' : "KABELOTA_PACKAGE=$pkg");
            }

            return [$config['package'], $config['package_set']];
        };

        $this->assertSame(['basic', false], $read('production', null));
        $this->assertSame(['basic', false], $read('staging', null));
        $this->assertSame(['pro', false], $read('local', null));
        $this->assertSame(['pro', false], $read('testing', null));
        $this->assertSame(['pro', true], $read('production', 'pro'));
        $this->assertSame(['standard', true], $read('production', 'standard'));
        $this->assertSame('pro', env('KABELOTA_PACKAGE'));
    }

    #[DataProvider('packages')]
    public function test_marketing_and_company_pages_do_not_promise_locked_features(string $package): void
    {
        $this->use($package);
        $on = $this->on($package, 'profile_completeness');

        $companies = $this->get('/untuk-perusahaan')->assertOk();
        $talents = $this->get('/untuk-talenta')->assertOk();
        $on ? $companies->assertSee('Masa berlaku SKK terlihat') : $companies->assertDontSee('Masa berlaku SKK terlihat');
        $on ? $talents->assertSee('Pengingat SKK') : $talents->assertDontSee('Pengingat SKK');
        $on ? $talents->assertSee('Kami mengirim email sebelum sertifikat SKK') : $talents->assertDontSee('Kami mengirim email sebelum sertifikat SKK');

        // Applicants page: the expired-SKK tag is a validity marker.
        $hrd = User::where('email', 'hrd@demo.kabelota.test')->firstOrFail();
        $job = $hrd->company->jobPostings()->firstOrFail();
        $talent = $this->talent();
        JobApplication::create(['job_posting_id' => $job->id, 'talent_id' => $talent->id, 'status' => 'baru']);
        $applicants = $this->actingAs($hrd)->get(route('company.applicants', $job))->assertOk()->assertSee('Talenta Uji Paket');
        $on ? $applicants->assertSee('SKK kedaluwarsa') : $applicants->assertDontSee('SKK kedaluwarsa');

        // The empty "Lowongan saya" hint quotes the cheapest current price.
        JobPrices::save(['packages' => ['magang' => 65000]], $this->admin());
        JobPrices::flush();
        $hrd->company->jobPostings()->delete();
        $this->get(route('company.jobs'))->assertOk()->assertSee($on ? 'Mulai Rp65.000' : 'Mulai Rp50.000')->assertDontSee($on ? 'Rp50.000' : 'Rp65.000');
    }

    #[DataProvider('packages')]
    public function test_action_queue_lists_the_skk_queue_only_with_skk_verification(string $package): void
    {
        $this->use($package);
        $this->actingAs($this->admin());

        $labels = Livewire::test(Widgets\ActionQueue::class)->instance()->queues()->pluck('label')->all();
        $this->assertSame($this->on($package, 'skk_verification'), in_array('SKK perlu dicek', $labels, true));
    }
}
