<?php

namespace Tests\Feature;

use App\Models\SavedSearch;
use App\Notifications\SavedSearchDigest;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Concerns\AddonHelpers;
use Tests\TestCase;

/** Pencarian tersimpan (saved_searches add-on) and the daily kabelota:saved-search-alerts digest. */
class SavedSearchTest extends TestCase
{
    use AddonHelpers, RefreshDatabase;

    protected bool $seed = true;

    private function save(string $query = 'lokasi=Palu&tipe=alumni', string $name = 'Alumni Palu'): SavedSearch
    {
        $this->actingAs($this->hrd())->post(route('company.searches.store'), ['name' => $name, 'query' => $query])->assertRedirect()->assertSessionHas('toast');

        return SavedSearch::latest('id')->firstOrFail();
    }

    public function test_save_whitelists_filters_and_lists_the_search(): void
    {
        $this->actingAs($this->hrd())->get(route('talents.index', ['lokasi' => 'Palu']))->assertOk()->assertSee('Simpan pencarian');

        $search = $this->save('lokasi=Palu&tipe=alumni&jenjang[]=7&jenjang[]=x&view=list&page=3&hack=1&status[]=tersedia&pengalaman=99&q[]=a');
        $this->assertSame(['tipe' => 'alumni', 'lokasi' => 'Palu', 'status' => ['tersedia']], $search->filters);
        $this->assertNotNull($search->last_notified_talent_id);

        $this->get(route('company.searches.index'))->assertOk()->assertSee('Alumni Palu')->assertSee('Alumni, Palu, Tersedia');
        $this->get(route('company.searches.run', $search->id))->assertRedirect(route('talents.index', ['tipe' => 'alumni', 'lokasi' => 'Palu', 'status' => ['tersedia']]));

        $this->post(route('company.searches.store'), ['name' => str_repeat('x', 61)])->assertSessionHasErrors('name', null, 'search');
    }

    public function test_rename_pause_delete_limit_and_ownership(): void
    {
        $search = $this->save();
        $this->patch(route('company.searches.update', $search->id), ['name' => ' Nama Baru '])->assertRedirect();
        $this->assertSame('Nama Baru', $search->fresh()->name);
        $this->patch(route('company.searches.update', $search->id), ['active' => '0'])->assertRedirect();
        $this->assertFalse($search->fresh()->active);

        $other = $this->otherHrd();
        foreach ([['get', route('company.searches.run', $search->id)], ['patch', route('company.searches.update', $search->id)], ['delete', route('company.searches.destroy', $search->id)]] as [$method, $url]) {
            $this->actingAs($other)->{$method}($url, ['name' => 'x'])->assertNotFound();
        }

        $this->actingAs($this->hrd())->delete(route('company.searches.destroy', $search->id))->assertRedirect();
        $this->assertModelMissing($search);

        for ($i = 0; $i < SavedSearch::MAX; $i++) {
            $this->save('', "Cari $i");
        }
        $this->post(route('company.searches.store'), ['name' => 'Kelebihan'])->assertSessionHas('toast');
        $this->assertSame(SavedSearch::MAX, SavedSearch::count());
    }

    public function test_digest_lists_new_matches_once_per_day_and_is_idempotent(): void
    {
        Notification::fake();
        $search = $this->save('lokasi=Palu');
        $this->visibleTalent(['name' => 'Baru Palu', 'headline' => 'Ahli struktur', 'city' => 'Palu', 'email' => 'x@rahasia.test', 'phone' => '0811']);
        $this->visibleTalent(['name' => 'Baru Poso', 'city' => 'Poso', 'preferred_locations' => ['Poso']]);
        $this->visibleTalent(['name' => 'Tersembunyi Palu', 'city' => 'Palu', 'is_visible' => false]);

        $this->artisan('kabelota:saved-search-alerts')->expectsOutputToContain('1 email')->assertSuccessful();
        Notification::assertSentToTimes($this->hrd(), SavedSearchDigest::class, 1);
        Notification::assertSentTo($this->hrd(), SavedSearchDigest::class, function (SavedSearchDigest $n) {
            $mail = $n->toMail($this->hrd())->render();

            return $n->total === 1 && str_contains($mail, 'Baru Palu') && str_contains($mail, 'Ahli struktur')
                && ! str_contains($mail, 'Poso') && ! str_contains($mail, 'Tersembunyi') && ! str_contains($mail, 'rahasia.test');
        });

        // Same day: nothing more, even with a new match. Next day: only the newer talent.
        $this->visibleTalent(['name' => 'Lebih Baru Palu', 'city' => 'Palu']);
        $this->artisan('kabelota:saved-search-alerts')->expectsOutputToContain('0 email');
        $this->travel(1)->days();
        $this->artisan('kabelota:saved-search-alerts')->expectsOutputToContain('1 email');
        $this->travel(1)->days();
        $this->artisan('kabelota:saved-search-alerts')->expectsOutputToContain('0 email');
        Notification::assertSentToTimes($this->hrd(), SavedSearchDigest::class, 2);
        $this->assertNotNull($search->fresh()->last_notified_at);
    }

    public function test_digest_caps_at_ten_and_skips_paused_or_disabled(): void
    {
        Notification::fake();
        $search = $this->save('');
        foreach (range(1, 12) as $i) {
            $this->visibleTalent(['name' => "Massal $i"]);
        }

        $search->update(['active' => false]);
        $this->artisan('kabelota:saved-search-alerts')->expectsOutputToContain('0 email');

        $search->update(['active' => true]);
        $this->addons([]);
        $this->artisan('kabelota:saved-search-alerts')->expectsOutputToContain('tidak aktif');
        Notification::assertNothingSent();

        $this->addons(['*']);
        $this->artisan('kabelota:saved-search-alerts')->expectsOutputToContain('1 email');
        Notification::assertSentTo($this->hrd(), SavedSearchDigest::class, fn (SavedSearchDigest $n) => $n->total === 12 && count($n->talents) === SavedSearch::DIGEST_LIMIT);
    }

    public function test_scheduled_daily_and_gated(): void
    {
        $events = collect(app(Schedule::class)->events())->filter(fn ($e) => str_contains($e->command, 'kabelota:saved-search-alerts'));
        $this->assertCount(1, $events);
        $this->assertSame('0 7 * * *', $events->first()->expression);

        config(['kabelota.package' => 'standard']);
        $this->actingAs($this->hrd())->get(route('company.searches.index'))->assertNotFound();
        $this->get(route('talents.index'))->assertOk()->assertDontSee('Simpan pencarian');
        $this->post(route('company.searches.store'), ['name' => 'x'])->assertNotFound();
    }
}
