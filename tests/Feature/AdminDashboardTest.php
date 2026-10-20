<?php

namespace Tests\Feature;

use App\Filament\Resources\ContactMessages\ContactMessageResource;
use App\Filament\Resources\ContactMessages\Pages\ListContactMessages;
use App\Filament\Widgets;
use App\Filament\Widgets\AdminNotificationsWidget;
use App\Filament\Widgets\InboxWidget;
use App\Models\ContactMessage;
use App\Models\User;
use App\Support\AdminAlerts;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Vite;
use Livewire\Livewire;
use Tests\TestCase;

class AdminDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_every_dashboard_widget_renders_without_n_plus_one(): void
    {
        Model::preventLazyLoading();
        $this->actingAs(User::where('role', 'admin')->firstOrFail());

        $widgets = [
            Widgets\ActionQueue::class, Widgets\KabelotaStats::class, Widgets\RegistrationsChart::class, Widgets\RevenueSummary::class, Widgets\HealthNumbers::class, Widgets\AdminActivityCards::class,
            Widgets\ConcentrationChart::class, Widgets\JenjangChart::class, Widgets\RecruitmentFunnelChart::class, Widgets\LocationChart::class,
            Widgets\ExpiringJobsTable::class, Widgets\TopCompaniesTable::class, Widgets\DataQualityStats::class,
            AdminNotificationsWidget::class, InboxWidget::class,
        ];

        foreach ($widgets as $widget) {
            Livewire::test($widget)->assertOk();
        }

        Livewire::test(Widgets\ActionQueue::class)->assertSee('Verifikasi perusahaan')->assertDontSee('Scan SKK perlu dicek');
        Livewire::test(Widgets\KabelotaStats::class)->assertSee('Pendapatan lowongan')->assertSee('Rp');
        Livewire::test(Widgets\TopCompaniesTable::class)->assertSee('CV Lembah Palu Konsultan');

        Model::preventLazyLoading(false);
    }

    public function test_visitors_panel_only_when_umami_share_url_is_set(): void
    {
        $this->assertFalse(Widgets\VisitorsWidget::canView());

        config(['kabelota.analytics' => ['host' => 'https://cloud.umami.is', 'website_id' => 'x', 'share_url' => 'https://cloud.umami.is/share/abc/kabelota']]);
        $this->assertTrue(Widgets\VisitorsWidget::canView());
        $this->actingAs(User::where('role', 'admin')->firstOrFail());
        Livewire::test(Widgets\VisitorsWidget::class)->assertSee('https://cloud.umami.is/share/abc/kabelota', false);

        $csp = $this->get('/')->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("frame-src 'self' https://cloud.umami.is", $csp);
    }

    public function test_admin_uses_the_kabelota_theme(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();
        $html = $this->actingAs($admin)->get('/admin')->assertOk()->getContent();

        // Built assets are hashed (build/assets/theme-xxxx.css), so resolve the theme entry through the manifest.
        $this->assertStringContainsString(Vite::asset('resources/css/filament/admin/theme.css'), $html);
        $this->assertStringContainsString("--font-family: 'Barlow'", $html);
        $this->assertStringContainsString('font-family: "Barlow"', $html); // @font-face from the self-hosted @fonts
        $this->assertStringNotContainsString('fonts.bunny.net', $html);
        $this->assertStringNotContainsString('fonts.googleapis.com', $html);
    }

    public function test_dashboard_is_organised_in_sections_with_notifications_behind_buttons(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();
        AdminAlerts::send('payment_proof', 'Bukti bayar lowongan masuk', 'CV Uji: Drafter (Reguler).', '/admin/job-postings');
        ContactMessage::create(['name' => 'Rina Uji', 'email' => 'rina@contoh.id', 'topic' => 'Pertanyaan umum', 'message' => 'Halo, mau tanya soal pilot.']);

        $html = $this->actingAs($admin)->get('/admin')->assertOk()->getContent();

        $order = ['Perlu tindakan', 'Penting dilihat', 'Pendapatan', 'Aktivitas admin', 'Analitik lainnya'];
        $last = -1;
        foreach ($order as $heading) {
            $this->assertSame(1, preg_match('/>\s*'.preg_quote($heading, '/').'\s*</', $html, $m, PREG_OFFSET_CAPTURE), "Heading $heading missing");
            $pos = $m[0][1];
            $this->assertGreaterThan($last, $pos, "$heading is out of order");
            $last = $pos;
        }

        // Bell and envelope are header buttons with dialogs, not always-open panels.
        $this->assertStringContainsString('aria-haspopup="dialog"', $html);
        $this->assertStringContainsString('role="dialog"', $html);
        $this->assertStringContainsString('aria-labelledby="notif-dialog-title"', $html);
        $this->assertStringContainsString('aria-labelledby="inbox-dialog-title"', $html);
        $this->assertStringNotContainsString('>Notifikasi</h3>', $html);

        // "Analitik lainnya" starts folded.
        $section = substr($html, 0, strpos($html, 'Analitik lainnya'));
        $section = substr($section, strrpos($section, '<section'));
        $this->assertMatchesRegularExpression('/isCollapsed:\s*true/', $section);

        $this->actingAs($admin);
        Livewire::test(AdminNotificationsWidget::class)->assertSee('Bukti bayar lowongan masuk')->assertSee('1 belum dibaca');
        Livewire::test(InboxWidget::class)->assertSee('Rina Uji')->assertSee('1 belum dibaca')->assertSee('Buka semua pesan');
    }

    public function test_opening_a_dashboard_notification_marks_only_your_own_read(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();
        $other = User::factory()->create(['role' => 'admin']);
        AdminAlerts::send('payment_proof', 'Bukti bayar lowongan masuk', 'CV Uji: Drafter (Reguler).', '/admin/job-postings');
        $mine = $admin->notifications()->firstOrFail();
        $theirs = $other->notifications()->firstOrFail();

        $this->actingAs($admin);
        Livewire::test(AdminNotificationsWidget::class)
            ->call('open', $theirs->id)
            ->assertNoRedirect()
            ->call('open', $mine->id)
            ->assertRedirect('/admin/job-postings');

        $this->assertNotNull($mine->fresh()->read_at);
        $this->assertNull($theirs->fresh()->read_at);
    }

    public function test_inbox_rows_deep_link_to_the_message(): void
    {
        $message = ContactMessage::create(['name' => 'Rina Uji', 'email' => 'rina@contoh.id', 'topic' => 'Pertanyaan umum', 'message' => 'Halo, mau tanya soal pilot.']);
        $this->actingAs(User::where('role', 'admin')->firstOrFail());

        $url = ContactMessageResource::getUrl('index', ['tableAction' => 'view', 'tableActionRecord' => $message->id]);
        Livewire::test(InboxWidget::class)->assertSee(e($url), false);

        // Filament mounts the ?tableAction= modal from the page's wire:init; replay that call here.
        $this->get($url)->assertOk()->assertSee('wire:init="mountAction(', false);
        $page = Livewire::withQueryParams(['tableAction' => 'view', 'tableActionRecord' => $message->id])
            ->test(ListContactMessages::class);
        $page->call('mountAction', 'view', [], $page->instance()->getDefaultTableActionUrlContext())
            ->assertSee('rina@contoh.id');
        $this->assertNotNull($message->fresh()->read_at);
    }

    public function test_notifications_and_inbox_widgets_show_latest_items(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();
        AdminAlerts::send('payment_proof', 'Bukti bayar lowongan masuk', 'CV Uji: Drafter (Reguler).', '/admin/job-postings');
        ContactMessage::create(['name' => 'Rina Uji', 'email' => 'rina@contoh.id', 'topic' => 'Pertanyaan umum', 'message' => 'Halo, mau tanya soal pilot.']);

        $this->actingAs($admin);
        Livewire::test(AdminNotificationsWidget::class)
            ->assertSee('Bukti bayar lowongan masuk')
            ->call('markAllRead');
        $this->assertSame(0, $admin->fresh()->unreadNotifications()->count());

        Livewire::test(InboxWidget::class)->assertSee('Rina Uji');
    }
}
