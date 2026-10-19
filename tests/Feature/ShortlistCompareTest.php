<?php

namespace Tests\Feature;

use App\Models\TalentShortlist;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\AddonHelpers;
use Tests\TestCase;

/** Shortlist (shortlist add-on) and Bandingkan talenta (compare_talents add-on). */
class ShortlistCompareTest extends TestCase
{
    use AddonHelpers, RefreshDatabase;

    protected bool $seed = true;

    public function test_company_toggles_a_talent_and_sees_it_listed_without_contact(): void
    {
        $talent = $this->visibleTalent(['name' => 'Rina Shortlist', 'headline' => 'Ahli jalan', 'email' => 'rina@rahasia.test', 'phone' => '081299990000']);
        $this->actingAs($this->hrd());

        $this->get(route('talents.index', ['q' => 'Rina Shortlist']))->assertOk()->assertSee('aria-pressed="false"', false)->assertSee('Simpan Rina Shortlist ke Shortlist');
        $this->post(route('shortlist.store', $talent))->assertRedirect()->assertSessionHas('toast');
        $this->post(route('shortlist.store', $talent))->assertRedirect(); // idempotent
        $this->assertSame(1, TalentShortlist::count());
        $this->get(route('talents.show', $talent))->assertOk()->assertSee('Hapus Rina Shortlist dari Shortlist');

        $page = $this->get(route('company.shortlist'))->assertOk()->assertSee('Rina Shortlist')->assertSee('Ahli jalan')->assertSee('Ajukan Rekrut')
            ->assertDontSee('rina@rahasia.test')->assertDontSee('081299990000');
        $page->assertSee(route('talents.show', [$talent, 'rekrut' => 1]), false);

        $row = TalentShortlist::firstOrFail();
        $this->patch(route('company.shortlist.note', $row->id), ['note' => '  Cocok untuk tender jalan  '])->assertRedirect();
        $this->assertSame('Cocok untuk tender jalan', $row->fresh()->note);
        $this->patch(route('company.shortlist.note', $row->id), ['note' => str_repeat('x', 201)])->assertSessionHasErrors('note');

        $this->deleteJson(route('shortlist.destroy', $talent))->assertOk()->assertJson(['shortlisted' => false]);
        $this->assertSame(0, TalentShortlist::count());
    }

    public function test_filters_sort_and_bad_query_values(): void
    {
        $company = $this->hrd()->company;
        $a = $this->visibleTalent(['name' => 'Andi Awal', 'availability' => 'tersedia']);
        $b = $this->visibleTalent(['name' => 'Budi Kedua', 'availability' => 'tidak_tersedia']);
        $company->shortlists()->create(['talent_id' => $a->id]);
        $company->shortlists()->create(['talent_id' => $b->id]);
        $this->actingAs($this->hrd());

        $this->get(route('company.shortlist', ['status' => 'tersedia']))->assertOk()->assertSee('Andi Awal')->assertDontSee('Budi Kedua');
        $this->get(route('company.shortlist', ['q' => 'Budi']))->assertOk()->assertSee('Budi Kedua')->assertDontSee('Andi Awal');
        $this->get(route('company.shortlist', ['urut' => 'nama', 'arah' => 'asc']))->assertOk()->assertSeeInOrder(['Andi Awal', 'Budi Kedua']);
        $this->get(route('company.shortlist', ['urut' => 'nama', 'arah' => 'desc']))->assertOk()->assertSeeInOrder(['Budi Kedua', 'Andi Awal']);
        $this->get('/perusahaan/shortlist?urut[]=x&status[]=y&q[]=z&arah=lol')->assertOk();

        // Hidden talents drop out of the list and cannot be added.
        $b->update(['is_visible' => false]);
        $this->get(route('company.shortlist'))->assertOk()->assertDontSee('Budi Kedua');
        $this->post(route('shortlist.store', $b))->assertNotFound();
    }

    public function test_limit_ownership_and_unverified(): void
    {
        $company = $this->hrd()->company;
        $talents = collect(range(1, TalentShortlist::MAX))->map(fn () => $this->visibleTalent());
        $company->shortlists()->createMany($talents->map(fn ($t) => ['talent_id' => $t->id])->all());
        $extra = $this->visibleTalent();
        $this->actingAs($this->hrd())->postJson(route('shortlist.store', $extra))->assertStatus(422);
        $this->assertSame(TalentShortlist::MAX, $company->shortlists()->count());

        // Another company cannot edit this note (404) and sees its own empty list.
        $other = $this->otherHrd();
        $row = $company->shortlists()->firstOrFail();
        $this->actingAs($other)->patch(route('company.shortlist.note', $row->id), ['note' => 'x'])->assertNotFound();
        $this->get(route('company.shortlist'))->assertOk()->assertSee('Shortlist masih kosong');

        // Unverified companies and talents get no shortlist.
        $other->company->update(['status' => 'menunggu']);
        $this->actingAs($other->fresh())->post(route('shortlist.store', $extra))->assertForbidden();
        $this->get(route('company.shortlist'))->assertRedirect(route('company.profile'));
        $talentUser = User::factory()->create(['role' => 'talenta']);
        $this->actingAs($talentUser)->post(route('shortlist.store', $extra))->assertRedirect(route('home'));
    }

    public function test_shortlist_off_is_404_and_hidden(): void
    {
        $talent = $this->visibleTalent(['name' => 'Tanpa Fitur']);
        $this->addons([]);
        $this->actingAs($this->hrd());

        $this->get(route('company.shortlist'))->assertNotFound();
        $this->post(route('shortlist.store', $talent))->assertNotFound();
        $this->get(route('talents.show', $talent))->assertOk()->assertDontSee('ke Shortlist');
        $this->get(route('talents.index'))->assertOk()->assertDontSee('ke Shortlist')->assertDontSee('Bandingkan</button>', false);
        $this->get('/perusahaan')->assertOk()->assertDontSee('>Shortlist<', false);
        auth()->logout();
        $this->post(route('shortlist.store', $talent))->assertNotFound(); // guests too
    }

    public function test_compare_shows_up_to_three_visible_talents(): void
    {
        $t = collect(range(1, 4))->map(fn ($i) => $this->visibleTalent(['name' => "Banding $i", 'concentration' => 'Struktur', 'skills' => ['AutoCAD', 'SAP2000'], 'email' => "b$i@rahasia.test"]));
        $hidden = $this->visibleTalent(['name' => 'Banding Tersembunyi', 'is_visible' => false]);
        $this->actingAs($this->hrd());

        $this->get(route('talents.index'))->assertOk()->assertSee('form="compare-form"', false);
        $page = $this->get(route('company.compare', ['ids' => [$t[1]->id, $t[0]->id, $hidden->id]]))->assertOk()
            ->assertSeeInOrder(['Banding 2', 'Banding 1'])->assertDontSee('Banding Tersembunyi')->assertSee('AutoCAD, SAP2000')
            ->assertSee('Pendidikan tertinggi')->assertSee('Jenjang SKK')->assertDontSee('rahasia.test');

        $this->get(route('company.compare', ['ids' => $t->pluck('id')->all()]))->assertOk()->assertSee('Banding 3')->assertDontSee('Banding 4')->assertSee('Hanya 3 talenta pertama');

        // Malformed input never 500s.
        foreach (['?ids=1', '?ids[]=abc&ids[]=-1', '?ids[0][]=1', '?ids[]=99999999999999999999', '', '?ids[]='.$t[0]->id] as $query) {
            $this->get('/perusahaan/bandingkan'.$query)->assertOk()->assertSee('Pilih 2 sampai 3 talenta');
        }
    }

    public function test_compare_gating_by_package_and_addon(): void
    {
        $ids = ['ids' => [$this->visibleTalent()->id, $this->visibleTalent()->id]];
        $this->actingAs($this->hrd());

        config(['kabelota.package' => 'standard']);
        $this->get(route('company.compare', $ids))->assertNotFound();
        $this->get(route('talents.index'))->assertOk()->assertDontSee('form="compare-form"', false);

        config(['kabelota.package' => 'pro', 'kabelota.addons' => ['shortlist']]);
        $this->get(route('company.compare', $ids))->assertNotFound();

        config(['kabelota.addons' => ['compare_talents']]);
        $this->get(route('company.compare', $ids))->assertOk();
        $this->actingAs(User::factory()->create(['role' => 'talenta']))->get(route('company.compare', $ids))->assertRedirect(route('home'));
    }
}
