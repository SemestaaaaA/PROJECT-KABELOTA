<?php

namespace Tests\Feature;

use App\Enums\Availability;
use App\Models\Company;
use App\Models\RecruitmentOffer;
use App\Models\Talent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Tawaran Terkirim: sortable columns, status/search/date filters through validated query params. */
class CompanyOffersListTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function hrd(): User
    {
        return User::where('email', 'hrd@demo.kabelota.test')->firstOrFail();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->hrd()->company->offers()->delete();
    }

    private function offer(string $talentName, string $position, string $status, string $sentAt, ?Company $company = null): RecruitmentOffer
    {
        $company ??= $this->hrd()->company;
        $talent = Talent::factory()->create(['name' => $talentName, 'availability' => Availability::Tersedia, 'phone' => '0812'.random_int(10000000, 99999999)]);
        $offer = RecruitmentOffer::create([
            'talent_id' => $talent->id, 'company_id' => $company->id, 'company_name' => $company->name,
            'contact_name' => 'Rina', 'contact_email' => 'rina@contoh.id', 'position' => $position,
            'message' => 'Pesan tawaran uji coba yang cukup panjang.', 'status' => $status,
        ]);
        DB::table('recruitment_offers')->where('id', $offer->id)->update(['created_at' => $sentAt]);

        return $offer;
    }

    private function seedOffers(): void
    {
        $this->offer('Budi Uji', 'Drafter Jalan', 'menunggu', '2026-10-01 09:00:00');
        $this->offer('Andi Uji', 'Site Engineer Gedung', 'diterima', '2026-10-05 09:00:00');
        $this->offer('Citra Uji', 'Quantity Surveyor', 'ditolak', '2026-09-20 09:00:00');
    }

    /** Talent names in page order. */
    private function names(string $html): array
    {
        preg_match_all('/<b>(\w+) Uji<\/b>/', $html, $m);

        return $m[1];
    }

    public function test_default_order_is_newest_sent_first(): void
    {
        $this->seedOffers();

        $html = $this->actingAs($this->hrd())->get(route('company.offers'))->assertOk()->getContent();
        $this->assertSame(['Andi', 'Budi', 'Citra'], $this->names($html));
        $this->assertStringContainsString('aria-sort="descending"', $html);
    }

    public function test_columns_sort_both_ways_and_mark_the_active_column(): void
    {
        $this->seedOffers();
        $this->actingAs($this->hrd());

        $this->assertSame(['Andi', 'Budi', 'Citra'], $this->names($this->get(route('company.offers', ['urut' => 'talenta', 'arah' => 'asc']))->getContent()));
        $this->assertSame(['Citra', 'Budi', 'Andi'], $this->names($this->get(route('company.offers', ['urut' => 'talenta', 'arah' => 'desc']))->getContent()));
        $this->assertSame(['Budi', 'Citra', 'Andi'], $this->names($this->get(route('company.offers', ['urut' => 'posisi', 'arah' => 'asc']))->getContent()));
        $this->assertSame(['Citra', 'Budi', 'Andi'], $this->names($this->get(route('company.offers', ['urut' => 'dikirim', 'arah' => 'asc']))->getContent()));
        // Status follows the process order (menunggu, tertarik, ... ditolak), not the alphabet.
        $this->assertSame(['Budi', 'Andi', 'Citra'], $this->names($this->get(route('company.offers', ['urut' => 'status', 'arah' => 'asc']))->getContent()));

        $page = $this->get(route('company.offers', ['urut' => 'talenta', 'arah' => 'asc']))->assertOk();
        $html = $page->getContent();
        $this->assertSame(1, substr_count($html, 'aria-sort="ascending"'));
        $this->assertStringNotContainsString('aria-sort="descending"', $html);
        // The active column links to the other direction; the others start at their own default.
        $page->assertSee(e(route('company.offers', ['urut' => 'talenta', 'arah' => 'desc'])), false)
            ->assertSee(e(route('company.offers', ['urut' => 'dikirim', 'arah' => 'desc'])), false)
            ->assertSee('ph-caret-up', false)->assertSee('ph-caret-up-down', false);
    }

    public function test_status_search_and_date_filters(): void
    {
        $this->seedOffers();
        $this->actingAs($this->hrd());

        $this->assertSame(['Andi'], $this->names($this->get(route('company.offers', ['status' => 'diterima']))->getContent()));
        $this->assertSame(['Citra'], $this->names($this->get(route('company.offers', ['q' => 'surveyor']))->getContent()));
        $this->assertSame(['Budi'], $this->names($this->get(route('company.offers', ['q' => '  budi ']))->getContent()));
        $this->assertSame(['Andi', 'Budi'], $this->names($this->get(route('company.offers', ['dari' => '2026-10-01', 'sampai' => '2026-10-31']))->getContent()));
        // A reversed range is swapped instead of returning nothing.
        $this->assertSame(['Andi', 'Budi'], $this->names($this->get(route('company.offers', ['dari' => '2026-10-31', 'sampai' => '2026-10-01']))->getContent()));

        $this->get(route('company.offers', ['q' => 'tidak-ada-yang-cocok']))->assertOk()
            ->assertSee('Tidak ada tawaran yang cocok')->assertSee('Hapus filter');
    }

    public function test_search_wildcards_match_literally(): void
    {
        $this->seedOffers();
        $this->offer('Dewi Uji', 'Pengawas 100% lapangan', 'menunggu', '2026-10-02 09:00:00');
        $this->actingAs($this->hrd());
        $names = fn (string $q) => $this->names($this->get(route('company.offers', ['q' => $q]))->assertOk()->getContent());

        $this->assertSame(['Dewi'], $names('%'));
        $this->assertSame(['Dewi'], $names('100%'));
        $this->assertSame([], $names('_'));
        $this->assertSame([], $names('\\'));
        $this->assertSame([], $names('!'));
    }

    public function test_unknown_or_array_params_fall_back_to_defaults(): void
    {
        $this->seedOffers();
        $this->actingAs($this->hrd());

        $bad = [
            ['urut' => 'talents.name; drop table users', 'arah' => 'sideways'],
            ['urut' => ['talenta'], 'arah' => ['asc'], 'status' => ['menunggu'], 'q' => ['x'], 'dari' => ['2026-01-01'], 'sampai' => 'kemarin'],
            ['status' => 'hilang', 'dari' => '2026-02-31', 'page' => 'abc'],
        ];
        foreach ($bad as $params) {
            $html = $this->get(route('company.offers', $params))->assertOk()->getContent();
            $this->assertSame(['Andi', 'Budi', 'Citra'], $this->names($html), json_encode($params));
        }
    }

    public function test_only_own_offers_and_contact_rules_stay(): void
    {
        $this->seedOffers();
        $other = Company::where('id', '!=', $this->hrd()->company->id)->firstOrFail();
        $this->offer('Dodi Uji', 'Drafter Lain', 'diterima', '2026-10-06 09:00:00', $other);
        $pending = RecruitmentOffer::where('position', 'Drafter Jalan')->with('talent')->firstOrFail();
        $interested = RecruitmentOffer::where('position', 'Site Engineer Gedung')->with('talent')->firstOrFail();

        $this->actingAs($this->hrd())->get(route('company.offers', ['q' => 'Uji']))->assertOk()
            ->assertDontSee('Dodi Uji')
            ->assertDontSee($pending->talent->phone)
            // "Tertarik" alone keeps the contact hidden; it opens once the talent takes the job offer.
            ->assertDontSee($interested->talent->phone);

        $interested->update(['status' => 'diambil']);
        $this->get(route('company.offers', ['q' => 'Uji']))->assertSee($interested->talent->phone);
    }

    public function test_pagination_keeps_the_query(): void
    {
        config(['kabelota.per_page' => 2]);
        $this->seedOffers();

        $this->actingAs($this->hrd())->get(route('company.offers', ['urut' => 'talenta', 'arah' => 'asc', 'q' => 'Uji']))->assertOk()
            ->assertSee('urut=talenta', false)->assertSee('page=2', false);
        $html = $this->get(route('company.offers', ['urut' => 'talenta', 'arah' => 'asc', 'q' => 'Uji', 'page' => 2]))->assertOk()->getContent();
        $this->assertSame(['Citra'], $this->names($html));
    }

    #[DataProvider('filterParams')]
    public function test_filter_form_keeps_its_values(array $params, string $expected): void
    {
        $this->seedOffers();

        $this->actingAs($this->hrd())->get(route('company.offers', $params))->assertOk()->assertSee($expected, false);
    }

    public static function filterParams(): array
    {
        return [
            'search' => [['q' => 'surveyor'], 'value="surveyor"'],
            'status' => [['status' => 'ditolak'], 'value="ditolak" selected'],
            'date' => [['dari' => '2026-10-01'], 'value="2026-10-01"'],
            'sort kept' => [['urut' => 'posisi', 'arah' => 'asc'], 'name="urut" value="posisi"'],
        ];
    }
}
