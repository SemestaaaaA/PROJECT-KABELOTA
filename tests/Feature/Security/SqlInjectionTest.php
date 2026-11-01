<?php

namespace Tests\Feature\Security;

use App\Filament\Resources\Companies\Pages\ListCompanies;
use App\Filament\Resources\ContactMessages\Pages\ListContactMessages;
use App\Filament\Resources\JobPostings\Pages\ListJobPostings;
use App\Filament\Resources\Talent\Pages\ListTalent;
use App\Filament\Resources\Tenders\Pages\ListTenders;
use App\Models\SavedSearch;
use App\Models\Talent;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;

/** Injection strings sent to every parameter that takes input. Pass = no 5xx, no SQL text, no row/table change, no extra data. */
class SqlInjectionTest extends SecurityTestCase
{
    private function publicParams(): array
    {
        return [
            '/talenta' => ['q', 'tipe', 'konsentrasi', 'jabatan', 'pendidikan', 'pengalaman', 'lokasi', 'view', 'terverifikasi', 'direkomendasikan', 'tayang', 'urut', 'page', 'per_page', 'jenjang', 'status', 'sort', 'order'],
            '/lowongan' => ['q', 'lokasi', 'paket', 'untuk', 'page', 'per_page', 'sort', 'order'],
            '/tender' => ['q', 'lokasi', 'kelompok', 'bidang', 'page', 'per_page', 'sort', 'order'],
            '/testimoni' => ['page', 'sort', 'q'],
        ];
    }

    public function test_public_lists_survive_injection_in_every_parameter_for_guests_and_members(): void
    {
        $this->someJob($this->company());
        $this->someTender();
        $member = User::factory()->create(['role' => 'talenta']);
        $this->snapshot();

        foreach (['guest', 'member'] as $who) {
            $who === 'member' ? $this->actingAs($member) : null;
            foreach ($this->publicParams() as $path => $params) {
                foreach ($params as $param) {
                    // Members get a shorter list: the code path is the same, only the guest limit differs.
                    foreach ($who === 'guest' ? self::SQLI : array_slice(self::SQLI, 0, 6) as $payload) {
                        // As a scalar, and as the array form (q[]=...).
                        $this->assertSafe($this->get($path.'?'.http_build_query([$param => $payload])), "$who GET $path $param=$payload");
                        $this->assertSafe($this->get($path.'?'.http_build_query([$param => [$payload]])), "$who GET $path {$param}[]=$payload");
                    }
                }
            }
        }

        $this->assertDatabaseUntouched();
    }

    public function test_raw_percent_encoded_query_strings_are_safe(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'talenta']));
        $this->snapshot();

        foreach (['/talenta?q=%27%20OR%201%3D1--', '/lowongan?q=%27%3B%20DROP%20TABLE%20users%3B--', '/tender?q=%25%27%20OR%20%27%25%27%3D%27', '/talenta?q[]=%27&q[]=%22', '/talenta?q[a]=1&jenjang[x][y]=2'] as $url) {
            $this->assertSafe($this->get($url), $url);
        }

        $this->assertDatabaseUntouched();
    }

    public function test_injected_search_never_returns_more_than_a_normal_search(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'talenta']));
        $all = $this->get('/talenta')->viewData('talents')->total();
        $this->assertGreaterThan(0, $all);

        foreach (["' OR 1=1--", "' OR '1'='1", "%' OR '%'='", "\\' OR 1=1--", '" OR ""="'] as $payload) {
            $found = $this->get('/talenta?'.http_build_query(['q' => $payload]))->viewData('talents')->total();
            $this->assertSame(0, $found, "Muatan {$payload} seharusnya tidak cocok dengan siapa pun.");
        }

        $this->get('/lowongan?'.http_build_query(['q' => "' OR 1=1--"]))->assertOk();
        $jobs = $this->get('/lowongan?'.http_build_query(['q' => "' OR 1=1--"]))->viewData('jobs')->total();
        $this->assertSame(0, $jobs);
        $tenders = $this->get('/tender?'.http_build_query(['q' => "' OR 1=1--"]))->viewData('tenders')->total();
        $this->assertSame(0, $tenders);
    }

    public function test_like_wildcards_in_the_tender_search_match_literally(): void
    {
        $this->someTender(null, ['title' => 'Tender Biasa Satu']);
        $this->actingAs(User::factory()->create(['role' => 'talenta']));

        $this->assertSame(0, $this->get('/tender?q=%25')->viewData('tenders')->total());
        $this->assertSame(0, $this->get('/tender?q=_')->viewData('tenders')->total());

        $this->someJob($this->company());
        $this->assertGreaterThan(0, $this->get('/lowongan?q=Uji')->viewData('jobs')->total());
        $this->assertSame(0, $this->get('/lowongan?q=%25')->viewData('jobs')->total());
        $this->assertSame(0, $this->get('/lowongan?q=_')->viewData('jobs')->total());
    }

    public function test_company_pages_with_filters_and_sorts_survive_injection(): void
    {
        $hrd = $this->hrd();
        $this->someJob($hrd->company);
        $this->actingAs($hrd);
        $this->snapshot();

        $pages = [
            '/perusahaan/tawaran' => ['q', 'status', 'urut', 'arah', 'dari', 'sampai', 'page'],
            '/perusahaan/lowongan' => ['q', 'tab', 'status', 'paket', 'urut', 'arah', 'page'],
            '/perusahaan/talenta-direkrut' => ['q', 'sumber', 'urut', 'arah'],
            '/perusahaan/pencarian-tersimpan' => ['q'],
            '/perusahaan/tender' => ['q', 'tab', 'status', 'urut'],
            '/perusahaan/shortlist' => ['q', 'urut'],
            '/perusahaan/bandingkan' => ['ids', 'talenta'],
        ];
        foreach ($pages as $path => $params) {
            foreach ($params as $param) {
                foreach (array_slice(self::SQLI, 0, 9) as $payload) {
                    $this->assertSafe($this->get($path.'?'.http_build_query([$param => $payload])), "GET $path $param=$payload");
                    $this->assertSafe($this->get($path.'?'.http_build_query([$param => [$payload]])), "GET $path {$param}[]");
                }
            }
        }

        $this->assertDatabaseUntouched();
    }

    public function test_ids_in_paths_reject_injection_before_reaching_the_database(): void
    {
        $this->actingAs($this->hrd());
        $this->snapshot();

        foreach (['/lowongan/1%20OR%201=1', "/lowongan/1'", '/tender/1;DROP', '/talenta/%27%20OR%201=1', '/mitra/1%20UNION%20SELECT', '/perusahaan/tender/1%20OR%201=1', '/skk-barcode/1%20OR%201=1', '/admin-file/legalitas/1%20OR%201=1'] as $url) {
            $response = $this->get($url);
            $this->assertContains($response->getStatusCode(), [302, 403, 404], "$url -> ".$response->getStatusCode());
            $this->assertSafe($response, $url);
        }

        $this->assertDatabaseUntouched();
    }

    public function test_admin_tables_survive_injected_search_and_sort(): void
    {
        $this->actingAs($this->admin());
        $this->snapshot();

        foreach ([ListTalent::class, ListCompanies::class, ListJobPostings::class, ListTenders::class, ListContactMessages::class] as $page) {
            foreach (self::SQLI as $payload) {
                Livewire::test($page)->searchTable($payload)->assertSuccessful();
            }
        }
        // A sort column that is not on the table must not reach the query as raw SQL.
        Livewire::test(ListTalent::class)->sortTable('name', 'desc')->assertSuccessful();

        $this->assertDatabaseUntouched();
    }

    public function test_login_register_reset_and_contact_forms_survive_injection(): void
    {
        $this->snapshot();

        foreach (self::SQLI as $payload) {
            $this->assertSafe($this->post('/masuk', ['email' => $payload, 'password' => $payload]), "login $payload");
            $this->assertSafe($this->post('/masuk', ['email' => "a{$payload}@x.test", 'password' => $payload]), "login email $payload");
            $this->assertSafe($this->post('/lupa-sandi', ['email' => $payload]), "lupa $payload");
            $this->assertSafe($this->post('/reset-sandi', ['token' => $payload, 'email' => 'x@y.test', 'password' => 'rahasia123', 'password_confirmation' => 'rahasia123']), "reset $payload");
            $this->assertSafe($this->post('/daftar', ['role' => $payload, 'name' => 'x', 'email' => $payload, 'password' => $payload]), "daftar role $payload");
        }
        $this->assertGuest();
        $this->assertDatabaseUntouched();

        // An injection string as the name is stored as plain text, not executed.
        Cache::flush();
        $name = "Robert'); DROP TABLE users;--";
        $this->post('/daftar', ['role' => 'talenta', 'name' => $name, 'email' => 'sqli@x.test', 'password' => 'rahasia123', 'consent' => '1'])->assertRedirect();
        $this->assertSame($name, User::where('email', 'sqli@x.test')->firstOrFail()->name);
        $this->post('/keluar');

        $member = User::factory()->create(['role' => 'talenta']);
        $this->actingAs($member);
        foreach (self::SQLI as $i => $payload) {
            $this->assertSafe($this->post('/kontak', ['topic' => $payload, 'message' => $payload.' pesan uji panjang', 'phone' => $payload]), "kontak $payload");
        }
        $this->assertTrue(Schema::hasTable('users'));
    }

    public function test_login_with_a_tautology_does_not_authenticate(): void
    {
        $user = User::factory()->create(['email' => 'korban@uji.test', 'role' => 'talenta']);

        foreach (["' OR 1=1--", "korban@uji.test' OR '1'='1", "korban@uji.test'--"] as $payload) {
            $this->post('/masuk', ['email' => $payload, 'password' => "' OR '1'='1"]);
            $this->assertGuest();
        }
        $this->assertSame(1, User::where('id', $user->id)->count());
    }

    public function test_saved_search_filters_are_whitelisted(): void
    {
        $this->actingAs($this->hrd());

        $this->post('/perusahaan/pencarian-tersimpan', ['name' => "x'; DROP TABLE users;--", 'query' => "q=' OR 1=1--&urut=1;DROP&evil=1"]);
        $this->assertTrue(Schema::hasTable('users'));
        foreach (SavedSearch::all() as $search) {
            $this->get(route('company.searches.run', $search))->assertStatus(302);
        }
        $this->assertGreaterThan(0, Talent::count());
    }
}
