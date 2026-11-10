<?php

namespace Tests\Feature\Security;

use App\Models\Company;
use App\Models\JobPosting;
use App\Models\Talent;
use App\Models\Tender;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Route;

/**
 * Opens every GET page as guest, talent, company and admin. A page may redirect, deny or 404,
 * but never crash, leak a stack trace, or show leftover template text.
 */
class RouteSmokeTest extends SecurityTestCase
{
    private const SKIP_PREFIX = ['livewire', 'storage', 'filament/', '_', 'up', 'email/verifikasi/', 'reset-sandi/', 'undangan-tim/'];

    /** Template text that must never reach a visitor (legal pages are tracked separately by kabelota:preflight). */
    private const LEFTOVERS = ['Lorem ipsum', 'Undefined variable', 'Undefined array key', 'TODO', 'FIXME', '{{', '@lang(', 'Whoops'];

    /** @var array<string, int> */
    private array $skipped = [];

    public function test_every_page_survives_every_role(): void
    {
        $company = $this->company();
        $job = $this->someJob($company);
        $tender = $this->someTender($company);
        $talentUser = $this->talentUser();
        $talent = $talentUser->talent;

        $roles = ['tamu' => null, 'talenta' => $talentUser, 'perusahaan' => $this->hrd(), 'admin' => $this->admin()];
        $failures = [];
        $visited = 0;

        foreach ($this->pages() as $route) {
            foreach ($roles as $label => $user) {
                $uri = $this->fill($route, $company, $job, $tender, $talent);
                if ($uri === null) {
                    continue;
                }
                $user ? $this->actingAs($user) : $this->app['auth']->forgetGuards();
                $response = $this->get('/'.ltrim($uri, '/'));
                $visited++;
                $status = $response->getStatusCode();
                $body = (string) $response->getContent();

                if ($status >= 500) {
                    $failures[] = "[$label] /$uri -> $status";

                    continue;
                }
                if ($status === 200 && ! str_contains($uri, 'kebijakan-privasi') && ! str_contains($uri, 'syarat-penggunaan') && ! str_contains($uri, 'pdf') && ! str_contains($uri, 'invoice') && ! str_contains($uri, 'laporan') && ! str_contains($uri, 'dokumen')) {
                    foreach (self::LEFTOVERS as $needle) {
                        if (str_contains($body, $needle)) {
                            $failures[] = "[$label] /$uri menampilkan \"$needle\"";
                        }
                    }
                }
            }
        }

        $this->assertGreaterThan(100, $visited, 'Terlalu sedikit halaman terbuka; pemetaan parameter rusak.');
        $this->assertSame([], $failures, "Halaman bermasalah:\n".implode("\n", $failures)."\n(dilewati: ".json_encode($this->skipped).')');
    }

    /** @return iterable<LaravelRoute> */
    private function pages(): iterable
    {
        foreach (Route::getRoutes() as $route) {
            if (! in_array('GET', $route->methods(), true)) {
                continue;
            }
            foreach (self::SKIP_PREFIX as $prefix) {
                if (str_starts_with($route->uri(), $prefix)) {
                    continue 2;
                }
            }
            yield $route;
        }
    }

    private function fill(LaravelRoute $route, Company $company, JobPosting $job, Tender $tender, Talent $talent): ?string
    {
        $uri = $route->uri();
        $map = [
            'job' => $job->getRouteKey(), 'tender' => $tender->getRouteKey(), 'talent' => $talent->getRouteKey(),
            'company' => $company->getRouteKey(), 'type' => 'cv',
        ];
        $recordModel = match (true) {
            str_starts_with($uri, 'admin/companies') => Company::class,
            str_starts_with($uri, 'admin/job-postings') => JobPosting::class,
            str_starts_with($uri, 'admin/talent') => Talent::class,
            str_starts_with($uri, 'admin/tenders') => Tender::class,
            default => null,
        };
        if ($recordModel && ($id = $recordModel::query()->value('id'))) {
            $map['record'] = $id;
        }
        $map['id'] = $job->id;

        foreach ($route->parameterNames() as $name) {
            if (! isset($map[$name])) {
                $this->skipped[$uri] = 1;

                return null;
            }
            $uri = preg_replace('/\{'.$name.'\??\}/', (string) $map[$name], $uri);
        }

        return $uri;
    }
}
