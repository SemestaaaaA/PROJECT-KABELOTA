<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\ContactMessage;
use App\Models\JobPosting;
use App\Models\Talent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\WarTenderHelpers;
use Tests\TestCase;

/** Guests see the public pages; talent, job and tender details stay behind an account (hidden data is never rendered). */
class GuestGateTest extends TestCase
{
    use RefreshDatabase;
    use WarTenderHelpers;

    protected bool $seed = true;

    private function talentUser(): User
    {
        return User::factory()->create(['role' => 'talenta']);
    }

    public function test_guest_can_open_the_public_pages(): void
    {
        foreach (['/', '/tentang', '/untuk-talenta', '/untuk-perusahaan', '/kontak', '/talenta', '/lowongan', '/tender'] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_guest_detail_pages_open_the_login_popup_and_remember_the_url(): void
    {
        $talent = Talent::where('is_visible', true)->firstOrFail();
        $job = JobPosting::open()->firstOrFail();
        $tender = $this->makeTender(null, ['status' => 'aktif', 'approved_at' => now(), 'closes_at' => today()->addDays(10)]);

        foreach ([
            [route('talents.show', $talent), route('talents.index')],
            [route('jobs.show', $job), route('jobs.index')],
            [route('tenders.show', $tender), route('tenders.index')],
        ] as [$detail, $index]) {
            $this->get($detail)->assertRedirect($index)->assertSessionHas('open_auth', 'masuk')->assertSessionHas('url.intended', $detail);
            $this->flushSession();
        }

        $this->actingAs($this->talentUser())->get(route('talents.show', $talent))->assertOk();
        $this->get(route('jobs.show', $job))->assertOk();
        $this->get(route('tenders.show', $tender))->assertOk();
    }

    public function test_guest_talent_list_shows_twelve_limited_cards_without_links(): void
    {
        $talents = Talent::where('is_visible', true)->get();
        $this->assertGreaterThan(12, $talents->count());
        $talents->each->update(['photo_path' => 'talents/foto-rahasia.jpg', 'endorsement_note' => 'Catatan rekomendasi rahasia']);

        foreach (['/talenta', '/talenta?page=2', '/talenta?view=list'] as $url) {
            $html = $this->get($url)->assertOk()->assertSee('Masuk untuk melihat selengkapnya')->getContent();
            $this->assertSame(12, substr_count($html, 'data-guest-talent'));
            $this->assertStringNotContainsString('foto-rahasia.jpg', $html);
            $this->assertStringNotContainsString('Catatan rekomendasi rahasia', $html);
            foreach ($talents as $talent) {
                $this->assertStringNotContainsString(e($talent->name), $html);
                $this->assertStringNotContainsString(route('talents.show', $talent), $html);
            }
        }

        $first = $talents->first();
        $this->assertMatchesRegularExpression('/^\S+( \S\.)?$/u', $first->guestName());

        $html = $this->actingAs($this->talentUser())->get('/talenta')->assertOk()->assertDontSee('data-guest-talent', false)->getContent();
        $this->assertStringContainsString('foto-rahasia.jpg', $html);
    }

    public function test_guest_name_is_first_name_and_last_initial(): void
    {
        $talent = new Talent(['name' => 'Rina Utami Lamba, S.T.']);
        $this->assertSame('Rina L.', $talent->guestName());
        $this->assertSame('Arman', (new Talent(['name' => 'Arman']))->guestName());
    }

    private function hiddenJob(): JobPosting
    {
        $company = Company::create(['name' => 'PT Rahasia Uji Konstruksi', 'type' => 'kontraktor', 'city' => 'Palu', 'status' => 'terverifikasi', 'verified_at' => now()]);

        return JobPosting::create([
            'company_id' => $company->id, 'title' => 'Magang Pengukuran Jembatan Rahasia Paling Akhir', 'package' => 'magang',
            'concentration' => 'Struktur', 'duration_months' => 3, 'location' => 'Tolitoli',
            'description' => 'Deskripsi lowongan uji untuk gerbang tamu.', 'closes_at' => today()->addDays(200),
        ]);
    }

    public function test_guest_job_list_shows_top_three_and_locks_the_rest(): void
    {
        $job = $this->hiddenJob();
        $open = JobPosting::open()->count();

        $html = $this->get('/lowongan')->assertOk()->assertSee('Masuk untuk melihat selengkapnya')->getContent();
        $this->assertSame(3, substr_count($html, 'data-job-full'));
        $this->assertSame(min(12, $open) - 3, substr_count($html, 'data-guest-locked'));
        $this->assertStringNotContainsString('PT Rahasia Uji Konstruksi', $html);
        $this->assertStringNotContainsString('Magang Pengukuran Jembatan Rahasia Paling Akhir', $html);
        $this->assertStringNotContainsString(route('jobs.show', $job), $html);
        $this->assertDoesNotMatchRegularExpression('/<[^>]*data-guest-locked[^>]*href=/', $html);
        $this->assertStringNotContainsString('application/ld+json', $html);

        $this->actingAs($this->talentUser())->get('/lowongan')->assertOk()
            ->assertSee('PT Rahasia Uji Konstruksi')->assertDontSee('data-guest-locked', false);
    }

    public function test_guest_company_page_follows_the_top_three_rule(): void
    {
        $job = $this->hiddenJob();
        foreach (range(1, 3) as $i) {
            JobPosting::create($job->only(['company_id', 'package', 'concentration', 'duration_months', 'location', 'description']) + ['title' => "Lowongan Atas {$i}", 'closes_at' => today()->addDays($i)]);
        }

        $html = $this->get(route('companies.show', $job->company))->assertOk()->getContent();
        $this->assertSame(3, substr_count($html, 'data-job-full'));
        $this->assertSame(1, substr_count($html, 'data-guest-locked'));
        $this->assertStringNotContainsString('Magang Pengukuran Jembatan Rahasia Paling Akhir', $html);
    }

    public function test_guest_tender_list_shows_top_three_and_locks_the_rest(): void
    {
        $other = $this->otherHrd()->company;
        $this->makeTender($other, ['title' => 'Tender Tertua Rahasia Bendungan Besar Sekali', 'status' => 'aktif', 'approved_at' => now()->subDays(9), 'closes_at' => today()->addDays(20)]);
        foreach (range(1, 3) as $i) {
            $this->makeTender(null, ['title' => "Tender Baru {$i}", 'status' => 'aktif', 'approved_at' => now()->subDays(3 - $i), 'closes_at' => today()->addDays(20)]);
        }

        $html = $this->get('/tender')->assertOk()->assertSee('Masuk untuk melihat selengkapnya')->getContent();
        $this->assertSame(3, substr_count($html, 'data-job-full'));
        $this->assertSame(1, substr_count($html, 'data-guest-locked'));
        $this->assertStringNotContainsString('PT Tender Lain', $html);
        $this->assertStringNotContainsString('Tender Tertua Rahasia Bendungan Besar Sekali', $html);

        $this->actingAs($this->talentUser())->get('/tender')->assertOk()->assertSee('PT Tender Lain')->assertDontSee('data-guest-locked', false);
    }

    public function test_job_structured_data_is_only_for_signed_in_users(): void
    {
        $job = JobPosting::open()->firstOrFail();
        $this->get(route('jobs.show', $job))->assertRedirect();
        $this->actingAs($this->talentUser())->get(route('jobs.show', $job))->assertOk()->assertSee('"JobPosting"', false);
    }

    public function test_whatsapp_is_masked_for_guests_and_full_for_members(): void
    {
        config(['kabelota.contact.whatsapp' => '0895-4024-50029', 'kabelota.contact.whatsapp_url' => 'https://wa.me/62895402450029']);

        foreach (['/kontak', '/'] as $url) {
            $html = $this->get($url)->assertOk()->assertSee('0895-4024-****')->getContent();
            $this->assertStringNotContainsString('50029', $html);
            $this->assertStringNotContainsString('wa.me', $html);
            $this->assertStringNotContainsString('tel:', $html);
        }

        $hrd = $this->hrd();
        foreach ([$this->talentUser(), $hrd, $this->admin()] as $user) {
            $this->actingAs($user)->get('/kontak')->assertOk()->assertSee('0895-4024-50029')->assertSee('https://wa.me/62895402450029', false);
        }
    }

    public function test_contact_form_needs_an_account(): void
    {
        $this->get('/kontak')->assertOk()->assertSee('Masuk untuk mengirim pesan')->assertSee('<fieldset disabled', false);

        $this->post('/kontak', ['name' => 'Rina', 'email' => 'rina@contoh.id', 'topic' => 'Pertanyaan umum', 'message' => 'Halo, mau tanya soal pilot.'])
            ->assertRedirect(route('login'));
        $this->assertSame(0, ContactMessage::count());
    }

    public function test_signed_in_contact_form_is_prefilled_and_stores_the_phone(): void
    {
        $user = $this->talentUser();
        $this->actingAs($user)->get('/kontak')->assertOk()
            ->assertSee('value="'.e($user->email).'"', false)->assertSee('readonly', false)->assertDontSee('<fieldset disabled', false);

        $this->post('/kontak', ['topic' => 'Pertanyaan umum', 'phone' => '0812 3456 7890', 'message' => 'Halo, mau tanya soal pilot.', 'name' => 'Nama Palsu', 'email' => 'palsu@contoh.id'])
            ->assertRedirect('/kontak');
        $message = ContactMessage::sole();
        $this->assertSame([$user->name, $user->email, '0812 3456 7890'], [$message->name, $message->email, $message->phone]);
    }

    public function test_sitemap_lists_only_public_pages(): void
    {
        $job = JobPosting::open()->firstOrFail();
        $xml = $this->get('/sitemap.xml')->assertOk()->getContent();

        foreach (['home', 'talents.index', 'jobs.index', 'for-talents', 'companies', 'about', 'contact'] as $name) {
            $this->assertStringContainsString('<loc>'.route($name).'</loc>', $xml);
        }
        $this->assertStringNotContainsString(route('jobs.show', $job), $xml);
        $this->assertStringNotContainsString('/talenta/', $xml);
    }
}
