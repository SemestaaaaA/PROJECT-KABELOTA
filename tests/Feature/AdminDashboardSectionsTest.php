<?php

namespace Tests\Feature;

use App\Filament\Resources\Companies\CompanyResource;
use App\Filament\Resources\Talent\TalentResource;
use App\Filament\Widgets;
use App\Filament\Widgets\ActionQueue;
use App\Models\AdminActivity;
use App\Models\Company;
use App\Models\ContactMessage;
use App\Models\JobCreditPurchase;
use App\Models\JobPosting;
use App\Models\ProfileListingPurchase;
use App\Models\Talent;
use App\Models\User;
use App\Support\AdminAlerts;
use App\Support\AdminTeam;
use App\Support\Revenue;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class AdminDashboardSectionsTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function admin(): User
    {
        return User::where('role', 'admin')->orderBy('id')->firstOrFail();
    }

    private function clearRevenue(): void
    {
        DB::table('job_postings')->update(['approved_at' => null]);
        DB::table('job_credit_purchases')->delete();
        DB::table('profile_listing_purchases')->delete();
        DB::table('tenders')->update(['approved_at' => null]);
    }

    public function test_non_admin_cannot_open_the_dashboard(): void
    {
        $this->get('/admin')->assertRedirect();
        $this->actingAs(User::factory()->create(['role' => 'talenta']))->get('/admin')->assertForbidden();
    }

    public function test_action_queue_counts_and_orders_longest_waiting_first(): void
    {
        $this->actingAs($this->admin());
        Company::query()->update(['status' => 'terverifikasi']);
        ContactMessage::query()->delete();
        Company::orderBy('id')->limit(2)->get()->each(fn ($c, $i) => $c->forceFill(['status' => 'menunggu', 'created_at' => now()->subDays(3 + $i)])->save());
        ContactMessage::create(['name' => 'Rina', 'email' => 'rina@contoh.id', 'topic' => 'Umum', 'message' => 'Halo'])->forceFill(['created_at' => now()->subDays(6)])->save();

        $waiting = Livewire::test(ActionQueue::class)->assertOk()->viewData('waiting');

        $verify = $waiting->firstWhere('label', 'Verifikasi perusahaan');
        $this->assertSame(2, $verify['count']);
        $this->assertTrue($verify['oldest']->isSameDay(now()->subDays(4)));
        $this->assertSame('Pesan kontak 7 hari', $waiting->first()['label'], 'the message waiting 6 days comes before the 4-day company queue');
        $this->assertSame($waiting->pluck('label')->all(), $waiting->sortBy(fn ($q) => $q['oldest']->getTimestamp())->pluck('label')->all());
    }

    public function test_action_queue_includes_bundles_listing_tender_and_testimonials(): void
    {
        $this->actingAs($this->admin());
        $company = Company::firstOrFail();
        JobCreditPurchase::create(['company_id' => $company->id, 'quantity' => 5, 'price' => 400000, 'discount_percent' => 10, 'status' => 'menunggu', 'proof_path' => 'x']);
        ProfileListingPurchase::create(['talent_id' => Talent::firstOrFail()->id, 'quantity' => 5, 'price' => 50000, 'status' => 'menunggu', 'proof_path' => 'x']);
        $company->tenders()->create(['title' => 'Tender', 'project_name' => 'Proyek', 'location' => 'Palu', 'description' => 'Deskripsi tender uji.', 'status' => 'menunggu', 'queue_number' => 1, 'paid_positions' => 20]);

        $labels = Livewire::test(ActionQueue::class)->viewData('waiting')->pluck('label');

        foreach (['Bukti transfer bundel kredit', 'Bukti transfer tayang profil', 'Tender menunggu verifikasi'] as $label) {
            $this->assertContains($label, $labels->all());
        }
    }

    public function test_action_queue_zero_state_is_calm(): void
    {
        $this->actingAs($this->admin());
        Company::query()->update(['status' => 'terverifikasi']);
        JobPosting::where('status', 'menunggu_verifikasi')->update(['status' => 'aktif']);
        DB::table('job_credit_purchases')->delete();
        DB::table('profile_listing_purchases')->delete();
        DB::table('tenders')->where('status', 'menunggu')->update(['status' => 'aktif']);
        DB::table('testimonials')->where('status', 'menunggu')->update(['status' => 'disetujui']);
        DB::table('contact_messages')->delete();
        Talent::query()->update(['skk_review_note' => 'dicek']);

        Livewire::test(ActionQueue::class)->assertSee('Tidak ada antrean');
    }

    public function test_health_numbers_compare_only_with_a_real_previous_period(): void
    {
        $this->actingAs($this->admin());
        Talent::query()->update(['created_at' => now()->subDays(60)]);
        $ids = Talent::orderBy('id')->limit(3)->pluck('id');
        Talent::whereIn('id', $ids)->update(['created_at' => now()->subDays(2)]);

        $metrics = collect(Livewire::test(Widgets\HealthNumbers::class)->assertOk()->instance()->metrics())->keyBy('label');
        $this->assertSame(3, $metrics['Talenta baru 7 hari']['value']);
        $this->assertStringContainsString('Belum ada pembanding', $metrics['Talenta baru 7 hari']['note']);

        Talent::whereKey($ids->first())->update(['created_at' => now()->subDays(10)]);
        $metrics = collect(Livewire::test(Widgets\HealthNumbers::class)->instance()->metrics())->keyBy('label');
        $this->assertSame(2, $metrics['Talenta baru 7 hari']['value']);
        $this->assertSame('Naik 100% dari 1 di 7 hari sebelumnya', $metrics['Talenta baru 7 hari']['note']);
        $this->assertSame(JobPosting::open()->count(), $metrics['Lowongan aktif']['value']);
    }

    public function test_revenue_comes_from_real_approved_rows(): void
    {
        $this->actingAs($this->admin());
        $this->clearRevenue();
        $jobs = JobPosting::orderBy('id')->limit(2)->get();
        $jobs[0]->forceFill(['price' => 100000, 'approved_at' => now()->startOfMonth()->addHour()])->save();
        $jobs[1]->forceFill(['price' => 250000, 'approved_at' => now()->startOfMonth()->subDay()])->save();
        $company = Company::firstOrFail();
        JobCreditPurchase::create(['company_id' => $company->id, 'quantity' => 5, 'price' => 400000, 'discount_percent' => 10, 'status' => 'disetujui', 'proof_path' => 'x'])
            ->forceFill(['approved_at' => now()->startOfMonth()->addHour()])->save();
        JobCreditPurchase::create(['company_id' => $company->id, 'quantity' => 5, 'price' => 999000, 'discount_percent' => 10, 'status' => 'menunggu', 'proof_path' => 'x'])
            ->forceFill(['approved_at' => now()->startOfMonth()->addHour()])->save();

        $data = Revenue::monthly(8);
        $this->assertCount(8, $data['months']);
        $this->assertSame(500000, $data['months']->last()['total'], 'pending purchases are not revenue');
        $this->assertSame(['lowongan' => 100000, 'kredit' => 400000], collect($data['months']->last()['sources'])->only(['lowongan', 'kredit'])->all());
        $this->assertSame(250000, $data['months'][6]['total']);

        $summary = Livewire::test(Widgets\RevenueSummary::class)->assertOk()
            ->assertSee('Rp500.000')->assertSee('Naik')->assertSee('Rp250.000')->instance()->summary();
        $this->assertSame(250000, $summary['diff']);
        $this->assertSame(100, $summary['percent']);
        $this->assertTrue(collect($summary['months'])->last()['is_current']);
    }

    public function test_revenue_empty_state_is_honest(): void
    {
        $this->actingAs($this->admin());
        $this->clearRevenue();

        Livewire::test(Widgets\RevenueSummary::class)->assertSee('Belum ada pendapatan tercatat')->assertDontSee('dibanding bulan');
    }

    public function test_each_admin_gets_their_own_card_with_their_own_actions(): void
    {
        $kabelota = User::factory()->create(['role' => 'admin', 'email' => 'kabelota.treasure@gmail.com', 'name' => 'Akun A']);
        $rinoya = User::factory()->create(['role' => 'admin', 'email' => 'rinoya.hmtiuntad@gmail.com', 'name' => 'Akun B']);
        $company = Company::firstOrFail();
        AdminActivity::record('company_verified', $company, 'PT Satu', $kabelota->id);
        AdminActivity::record('company_rejected', $company, 'PT Dua', $kabelota->id);
        AdminActivity::record('job_approved', $company, 'Lowongan Tiga', $rinoya->id);
        AdminActivity::create(['user_id' => $rinoya->id, 'action' => 'job_approved', 'subject_type' => 'company', 'subject_id' => $company->id, 'description' => 'Lama'])
            ->forceFill(['created_at' => now()->subDays(20)])->save();

        $cards = AdminTeam::cards($rinoya)->keyBy('email');
        $this->assertSame('Kabelota', $cards['kabelota.treasure@gmail.com']['label']);
        $this->assertSame('Rinoya', $cards['rinoya.hmtiuntad@gmail.com']['label']);
        $this->assertSame(2, $cards['kabelota.treasure@gmail.com']['today']);
        $this->assertSame(1, $cards['rinoya.hmtiuntad@gmail.com']['today']);
        $this->assertSame(1, $cards['rinoya.hmtiuntad@gmail.com']['week'], 'the 20-day-old action is outside 7 days');
        $this->assertTrue($cards['rinoya.hmtiuntad@gmail.com']['is_you']);
        $this->assertSame(['PT Dua', 'PT Satu'], $cards['kabelota.treasure@gmail.com']['recent']->pluck('description')->all(), 'newest first');
        $this->assertNotContains('PT Satu', $cards['rinoya.hmtiuntad@gmail.com']['recent']->pluck('description')->all());
        $this->assertStringContainsString('user_id', urldecode($cards['rinoya.hmtiuntad@gmail.com']['url']));

        $this->actingAs($rinoya);
        Livewire::test(Widgets\AdminActivityCards::class)->assertSee('Kabelota')->assertSee('Rinoya')->assertSee('kabelota.treasure@gmail.com');
        Livewire::test(Widgets\AdminActivityCards::class)->assertDontSee('belum terdaftar')->assertDontSee('make-admin');
    }

    public function test_hmts_label_names_the_card_and_no_placeholder_card_ever_shows(): void
    {
        config(['kabelota.admin_labels' => ['hmts.admin@contoh.id' => 'HMTS']]);
        User::factory()->create(['role' => 'admin', 'email' => 'hmts.admin@contoh.id']);
        $this->actingAs($this->admin());

        Livewire::test(Widgets\AdminActivityCards::class)->assertSee('HMTS')->assertDontSee('belum terdaftar');
    }

    public function test_actions_taken_through_the_admin_session_are_attributed_to_that_admin(): void
    {
        $other = User::factory()->create(['role' => 'admin']);
        $acting = $this->admin();
        $company = Company::firstOrFail();
        $this->actingAs($acting);

        AdminActivity::record('company_verified', $company, $company->name);

        $this->assertSame($acting->id, AdminActivity::latest('id')->first()->user_id);
        $this->assertSame(0, AdminActivity::where('user_id', $other->id)->count());
    }

    public function test_dashboard_widgets_render_without_lazy_loading_with_several_admins(): void
    {
        User::factory()->count(2)->create(['role' => 'admin']);
        Model::preventLazyLoading();
        $this->actingAs($this->admin());

        foreach ([ActionQueue::class, Widgets\HealthNumbers::class, Widgets\RevenueSummary::class, Widgets\AdminActivityCards::class] as $widget) {
            Livewire::test($widget)->assertOk();
        }
        $this->get('/admin')->assertOk();
        Model::preventLazyLoading(false);
    }

    public function test_notification_and_message_dialogs_carry_the_data(): void
    {
        $admin = $this->admin();
        ContactMessage::query()->delete();
        ContactMessage::create(['name' => 'Rina Uji', 'email' => 'rina@contoh.id', 'topic' => 'Umum', 'message' => 'Halo'])->forceFill(['read_at' => null])->save();
        AdminAlerts::send('payment_proof', 'Bukti bayar masuk', 'CV Uji.', '/admin/job-postings');

        $html = $this->actingAs($admin)->get('/admin')->assertOk()->getContent();

        $this->assertStringContainsString('Tandai semua dibaca', $html);
        $this->assertStringContainsString('Buka semua pesan', $html);
        $this->assertStringContainsString('aria-label="Tutup Notifikasi"', $html);
        $this->assertMatchesRegularExpression('/aria-label="Pesan masuk, 1 belum dibaca"/', $html);
    }

    public function test_messages_button_also_sits_in_the_topbar_off_the_dashboard(): void
    {
        $this->actingAs($this->admin());

        $this->get('/admin/contact-messages')->assertOk()->assertSee('kb-topbar-quick', false)->assertSee('inbox-dialog-title', false);
        $this->assertStringNotContainsString('kb-topbar-quick', $this->get('/admin')->getContent());
    }

    public function test_sidebar_is_collapsible_and_grouped_by_job(): void
    {
        $panel = Filament::getPanel('admin');
        $this->assertTrue($panel->isSidebarCollapsibleOnDesktop());

        $this->actingAs($this->admin());
        $this->get('/admin')->assertOk();
        $groups = collect($panel->getNavigation())->map(fn ($g) => $g->getLabel())->filter()->values()->all();
        $this->assertSame(['Pengguna', 'Rekrutmen', 'Pembayaran', 'Konten dan pesan', 'Pengaturan'], $groups);
    }

    public function test_sidebar_shows_queue_badges_for_waiting_items(): void
    {
        $this->actingAs($this->admin());
        Company::query()->update(['status' => 'terverifikasi']);
        Company::orderBy('id')->limit(2)->update(['status' => 'menunggu']);

        $this->assertSame('2', CompanyResource::getNavigationBadge());
        $this->assertSame(Talent::skkQueue()->count() ?: null, ($n = TalentResource::getNavigationBadge()) === null ? null : (int) $n);
    }

    public function test_panel_links_back_to_the_public_site_and_logo_to_the_dashboard(): void
    {
        $this->actingAs($this->admin());
        $html = $this->get('/admin')->assertOk()->getContent();

        $this->assertStringContainsString('href="'.url('/').'" class="kb-site-link"', $html);
        $this->assertStringContainsString('Lihat situs', $html);
        $this->assertStringContainsString('Kembali ke Kabelota', $html);
        $this->assertMatchesRegularExpression('#<a[^>]+href="'.preg_quote(url('/admin'), '#').'"[^>]*>\s*(<!--.*?-->\s*)?<img#s', $html, 'the panel logo links to the admin dashboard');
    }

    public function test_stat_sparklines_are_capped_to_a_strip_below_the_text(): void
    {
        $css = file_get_contents(resource_path('css/filament/admin/theme.css'));

        $this->assertMatchesRegularExpression('/\.fi-wi-stats-overview-stat-chart \{[^}]*height: 2\.5rem;[^}]*overflow: hidden;[^}]*pointer-events: none/', $css);
        $this->assertMatchesRegularExpression('/\.fi-wi-stats-overview-stat-chart > canvas \{[^}]*max-height: 2\.5rem/', $css);
        $this->assertMatchesRegularExpression('/\.fi-wi-stats-overview-stat-content \{[^}]*z-index: 1/', $css);
    }
}
