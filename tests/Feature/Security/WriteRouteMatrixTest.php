<?php

namespace Tests\Feature\Security;

use App\Models\CompanyMember;
use App\Models\JobApplication;
use App\Models\RecruitmentOffer;
use App\Models\SavedSearch;
use App\Models\Talent;
use App\Models\TalentShortlist;
use App\Models\User;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/**
 * Every write route (POST/PUT/PATCH/DELETE), with every package feature switched on, hit by people who do not own the record:
 * a guest, the HRD of another company and another talent. The content of every table must stay byte-for-byte the same.
 * A positive control replays the same requests as the real owner, so a pass cannot come from payloads that never validate.
 */
class WriteRouteMatrixTest extends SecurityTestCase
{
    /** Framework bookkeeping that changes on any request. */
    private const VOLATILE = ['sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs', 'migrations'];

    /** Routes where a non-owner acting is the normal flow (applying, offering, shortlisting someone else) or covered elsewhere. */
    private const PUBLIC_ACTIONS = ['lowongan/{job}/lamar', 'tender/{tender}/posisi/{position}/lamar', 'talenta/{talent}/tawaran', 'talenta/{talent}/shortlist', 'undangan-tim/{member}/{token}', 'cms/{key}', 'cms/{key}/pulihkan'];

    private array $params = [];

    protected function setUp(): void
    {
        parent::setUp();
        // Every paid feature on, so feature gates cannot hide a missing ownership check.
        config(['kabelota.package' => 'pro', 'kabelota.features.paid_listing' => 'pro']);
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    public function test_guests_cannot_change_anything_through_any_write_route(): void
    {
        $this->fixtures();
        $before = $this->fingerprint();
        $hits = 0;

        foreach ($this->writeRoutes() as [$method, $uri]) {
            $this->app['auth']->forgetGuards();
            $response = $this->call($method, '/'.$uri, $this->payload($uri));
            $this->assertLessThan(500, $response->getStatusCode(), "5xx untuk tamu pada $method /$uri");
            $hits++;
        }

        $this->assertGreaterThan(40, $hits);
        $this->assertSame($before, $this->fingerprint(), 'Tamu berhasil mengubah data lewat rute tulis.');
    }

    public function test_non_owners_cannot_change_records_they_do_not_own(): void
    {
        $this->fixtures();
        $attackers = ['perusahaan lain' => $this->rivalCompany(), 'talenta lain' => $this->talentUser()];
        $routes = $this->ownedRecordRoutes();
        $this->assertGreaterThan(12, count($routes), 'Pemetaan rute milik-pemilik terlalu sedikit.');
        $changed = 0;
        $idle = [];

        foreach ($routes as [$method, $template]) {
            // Fresh records in the state where the owner's request would succeed, so a missing ownership check would show.
            foreach ($attackers as $label => $attacker) {
                $this->fixtures(...$this->stateFor($template));
                $uri = $this->fill($template);
                $before = $this->fingerprint();
                $this->app['auth']->forgetGuards();
                $response = $this->actingAs($attacker)->call($method, '/'.$uri, $this->payload($template));
                $this->assertLessThan(500, $response->getStatusCode(), "5xx untuk $label pada $method /$uri");
                $this->assertSame($before, $this->fingerprint(), "$label berhasil mengubah data lewat $method /$uri (status {$response->getStatusCode()}).");
            }

            // Positive control: the owner sending the very same request does change data, so the payloads are realistic.
            $owners = $this->fixtures(...$this->stateFor($template));
            $uri = $this->fill($template);
            $owner = str_starts_with($template, 'perusahaan/') ? $owners['company'] : $owners['talent'];
            $before = $this->fingerprint();
            $this->app['auth']->forgetGuards();
            $response = $this->actingAs($owner)->call($method, '/'.$uri, $this->payload($template));
            $before !== $this->fingerprint() ? $changed++ : $idle[] = "$method /$uri -> {$response->getStatusCode()} ".json_encode([session()->get('errors'), session()->get('status')]);
        }

        // Only "kirim" stays idle: submitting a tender for review needs real uploads (document + payment proof).
        $this->assertGreaterThanOrEqual(count($routes) - 1, $changed, "Kontrol positif: pemilik hanya mengubah data di $changed dari ".count($routes)." rute.\n".implode("\n", $idle));
    }

    /** Application and tender status in which the owner's action on this route is allowed. @return array{string, string} */
    private function stateFor(string $template): array
    {
        return match (true) {
            str_ends_with($template, '/status') => ['baru', 'aktif'],
            str_ends_with($template, '/tawarkan-kerja') => ['ditinjau', 'aktif'],
            str_ends_with($template, '/pengalaman') => ['diambil', 'aktif'],
            str_ends_with($template, '{tender}'), str_ends_with($template, '/kirim') => ['tawaran_kerja', 'draf'],
            str_ends_with($template, '/batalkan') => ['tawaran_kerja', 'menunggu'],
            default => ['tawaran_kerja', 'aktif'],
        };
    }

    private function fill(string $template): string
    {
        return preg_replace_callback('/\{(\w+)\??\}/', fn ($m) => (string) $this->params[$m[1]], $template);
    }

    /** Records owned by the demo company and one victim talent. @return array{company: User, talent: User} */
    private function fixtures(string $applicationStatus = 'tawaran_kerja', string $tenderStatus = 'aktif'): array
    {
        $hrd = $this->hrd();
        $company = $hrd->company;
        $victim = $this->talentUser(['availability' => 'tersedia']);
        $job = $this->someJob($company);
        $tender = $this->someTender($company, ['status' => $tenderStatus]);
        $position = $this->positionsOf($tender)->first();
        $application = JobApplication::create(['job_posting_id' => $job->id, 'talent_id' => $victim->talent->id, 'status' => $applicationStatus]
            + ($applicationStatus === 'tawaran_kerja' ? ['job_offer_position' => 'Pengawas', 'job_offer_start_date' => today()->addWeek(), 'job_offer_expires_at' => now()->addDays(7)] : []));
        $offer = RecruitmentOffer::create([
            'company_id' => $company->id, 'talent_id' => $victim->talent->id, 'company_name' => $company->name, 'contact_name' => 'HRD',
            'contact_email' => 'hrd@contoh.test', 'position' => 'Pengawas', 'message' => 'Pesan tawaran uji keamanan yang cukup panjang.', 'status' => 'menunggu',
        ]);
        $search = SavedSearch::create(['company_id' => $company->id, 'name' => 'Pencarian pemilik', 'filters' => ['q' => 'sipil']]);
        $shortlist = TalentShortlist::create(['company_id' => $company->id, 'talent_id' => Talent::factory()->create()->id]);
        $member = CompanyMember::create(['company_id' => $company->id, 'email' => 'anggota'.uniqid().'@contoh.test', 'role' => 'anggota', 'invited_at' => now()]);

        $this->params = [
            'job' => $job->getRouteKey(), 'tender' => $tender->getRouteKey(), 'position' => $position?->id ?? 0,
            'application' => $application->id, 'offer' => $offer->id, 'search' => $search->id, 'shortlist' => $shortlist->id,
            'member' => $member->id, 'talent' => $victim->talent->getRouteKey(), 'type' => 'lamaran', 'id' => $application->id,
            'key' => 'home.hero.title', 'token' => str_repeat('a', 40),
        ];

        return ['company' => $hrd, 'talent' => $victim];
    }

    /** A payload that passes validation for the owner on most routes. */
    private function payload(string $uri): array
    {
        $base = [
            'status' => 'ditinjau', 'response' => 'diterima', 'note' => 'Diubah oleh penyerang', 'name' => 'Diubah penyerang',
            'job_offer_position' => 'Posisi penyerang', 'job_offer_note' => 'Catatan dari penyerang yang cukup panjang.',
            'filters' => ['q' => 'x'], 'active' => '0', 'position' => 'Jabatan', 'company' => 'PT Penyerang',
            'decision' => 'diterima', 'job_offer_start_date' => today()->addWeek()->toDateString(),
        ];

        return $uri === 'perusahaan/tender/{tender}' ? $this->tenderPayload() + $base : $base;
    }

    /** @return list<array{string, string}> method and filled URI */
    private function writeRoutes(): array
    {
        $out = [];
        foreach (Route::getRoutes() as $route) {
            /** @var LaravelRoute $route */
            $method = collect($route->methods())->first(fn ($m) => in_array($m, ['POST', 'PUT', 'PATCH', 'DELETE'], true));
            if (! $method || str_starts_with($route->uri(), 'livewire') || str_starts_with($route->uri(), 'admin') || str_starts_with($route->uri(), 'filament')) {
                continue;
            }
            $uri = $route->uri();
            foreach ($route->parameterNames() as $name) {
                $uri = preg_replace('/\{'.$name.'\??\}/', (string) ($this->params[$name] ?? 1), $uri);
            }
            $out[] = [$method, $uri, $route->uri()];
        }

        return array_map(fn ($r) => [$r[0], $r[1]], $out);
    }

    /** Routes that act on a record someone else owns. @return list<array{string, string}> method and URI template */
    private function ownedRecordRoutes(): array
    {
        $out = [];
        foreach (Route::getRoutes() as $route) {
            $template = $route->uri();
            $method = collect($route->methods())->first(fn ($m) => in_array($m, ['POST', 'PUT', 'PATCH', 'DELETE'], true));
            if (! $method || ! $route->parameterNames() || in_array($template, self::PUBLIC_ACTIONS, true)) {
                continue;
            }
            if (! preg_match('#^(perusahaan|tawaran|tawaran-kerja|talenta/perusahaan)/#', $template)) {
                continue;
            }
            $out[] = [$method, $template];
        }

        return $out;
    }

    private function fingerprint(): string
    {
        $parts = [];
        foreach (Schema::getTableListing() as $table) {
            $name = str_contains($table, '.') ? substr($table, strrpos($table, '.') + 1) : $table;
            if (in_array($name, self::VOLATILE, true)) {
                continue;
            }
            $parts[$name] = md5(json_encode(DB::table($name)->get()));
        }

        return md5(json_encode($parts));
    }
}
