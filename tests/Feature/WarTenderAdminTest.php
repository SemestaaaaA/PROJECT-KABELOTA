<?php

namespace Tests\Feature;

use App\Filament\Resources\Tenders\Pages\ListTenders;
use App\Filament\Resources\Tenders\Pages\ViewTender;
use App\Filament\Resources\Tenders\TenderResource;
use App\Filament\Resources\Tenders\Widgets\TenderStats;
use App\Models\AdminActivity;
use App\Models\JobPosting;
use App\Models\Tender;
use App\Notifications\AdminAlertMail;
use App\Notifications\TenderApproved;
use App\Notifications\TenderRejected;
use App\Notifications\TenderRevisionRequested;
use App\Support\AdminAlerts;
use App\Support\TenderReview;
use Filament\Notifications\DatabaseNotification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\WarTenderHelpers;
use Tests\TestCase;

/** War Tender W2, admin side: Tender Proyek resource, verification queue, three outcomes, emails, admin bell. */
class WarTenderAdminTest extends TestCase
{
    use RefreshDatabase;
    use WarTenderHelpers;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    protected function tearDown(): void
    {
        Model::preventLazyLoading(false);
        parent::tearDown();
    }

    public static function packages(): array
    {
        return ['basic' => ['basic'], 'standard' => ['standard'], 'pro' => ['pro']];
    }

    /** A tender sent for verification, with its files on the private disk. */
    private function waiting(array $attributes = [], ?array $positions = null): Tender
    {
        static $n = 0;
        $n++;
        Storage::disk('local')->put("tender-proofs/b{$n}.jpg", 'x');
        Storage::disk('local')->put("tender-documents/kak{$n}.pdf", '%PDF-1.4 uji');

        return $this->makeTender(attributes: $attributes + [
            'title' => "Tender Antre {$n}", 'status' => 'menunggu', 'queue_number' => $n, 'submitted_at' => now(),
            'payment_proof_path' => "tender-proofs/b{$n}.jpg", 'document_path' => "tender-documents/kak{$n}.pdf",
            'paid_positions' => 20,
        ], positions: $positions);
    }

    private function cards(): array
    {
        $instance = Livewire::test(TenderStats::class)->instance();
        $method = new \ReflectionMethod($instance, 'getStats');

        return collect($method->invoke($instance))->mapWithKeys(fn ($stat) => [(string) $stat->getLabel() => $stat->getValue()])->all();
    }

    // ---- Gating ----

    /** package, minimum package of war_tender, expected on */
    public static function featureKeys(): array
    {
        return [
            'basic, on' => ['basic', 'basic', true], 'standard, on' => ['standard', 'basic', true], 'pro, on' => ['pro', 'basic', true],
            'basic, off' => ['basic', 'pro', false], 'standard, off' => ['standard', 'pro', false], 'pro, key pro' => ['pro', 'pro', true],
        ];
    }

    #[DataProvider('featureKeys')]
    public function test_resource_follows_the_feature_key_in_every_package(string $package, string $minimum, bool $on): void
    {
        config(['kabelota.package' => $package, 'kabelota.features.war_tender' => $minimum]);
        $tender = $this->waiting();
        $this->actingAs($this->admin());

        $this->get('/admin/tenders')->assertStatus($on ? 200 : 404);
        $this->get(TenderResource::getUrl('view', ['record' => $tender]))->assertStatus($on ? 200 : 404);
        $this->get(route('admin.file', ['bukti-tender', $tender->id]))->assertStatus($on ? 200 : 404);
        // The menu entry (the bell may also link to the tender itself).
        $menu = 'href="'.TenderResource::getUrl('index').'"';
        $nav = $this->get('/admin')->assertOk();
        $on ? $nav->assertSee($menu, false) : $nav->assertDontSee($menu, false);
        $this->assertSame($on, TenderResource::canAccess());
    }

    public function test_hidden_actions_cannot_be_called_without_the_feature(): void
    {
        $tender = $this->waiting();
        $this->actingAs($this->admin());
        $page = Livewire::test(ListTenders::class);

        config(['kabelota.package' => 'basic', 'kabelota.features.war_tender' => 'pro']);
        try {
            $page->callTableAction('setujui', $tender);
        } catch (\Throwable) {
            // The page answers 404 on the next request; either way the action never runs.
        }
        $this->assertSame('menunggu', $tender->fresh()->status);
        $this->assertSame(0, AdminActivity::count());
    }

    public function test_only_admins_reach_the_resource_and_the_files(): void
    {
        $tender = $this->waiting();

        $this->get('/admin/tenders')->assertRedirect();
        $this->actingAs($this->hrd())->get('/admin/tenders')->assertForbidden();
        $this->get(TenderResource::getUrl('view', ['record' => $tender]))->assertForbidden();
        $this->get(route('admin.file', ['bukti-tender', $tender->id]))->assertForbidden();
        $this->get(route('admin.file', ['dokumen-tender', $tender->id]))->assertForbidden();

        $this->actingAs($this->admin());
        $this->get(route('admin.file', ['dokumen-tender', $tender->id]))->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')->assertHeader('Cache-Control', 'no-store, private');
        $this->get(route('admin.file', ['bukti-tender', $tender->id]))->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->get(route('admin.file', ['bukti-tender', 999999]))->assertNotFound();
        // A draft without files: nothing to show.
        $this->get(route('admin.file', ['bukti-tender', $this->makeTender()->id]))->assertNotFound();
    }

    // ---- List ----

    public function test_queue_comes_first_by_number_then_the_rest_newest_first_and_drafts_are_hidden(): void
    {
        $this->travel(-3)->days();
        $old = $this->waiting(['status' => 'aktif', 'queue_number' => 1, 'approved_at' => now()]);
        $this->travelBack();
        $third = $this->waiting(['queue_number' => 9]);
        $first = $this->waiting(['queue_number' => 2]);
        $revision = $this->waiting(['status' => 'perlu_revisi', 'queue_number' => null]);
        $second = $this->waiting(['queue_number' => 5]);
        $draft = $this->makeTender();

        Model::preventLazyLoading();
        $this->actingAs($this->admin());
        Livewire::test(ListTenders::class)
            ->assertCanSeeTableRecords([$first, $second, $third, $revision, $old], inOrder: true)
            ->assertCanNotSeeTableRecords([$draft])
            ->assertSee('#2')->assertSee('12 posisi')->assertSee('16 orang')->assertSee('Rp750.000')
            ->filterTable('status', 'perlu_revisi')->assertCanSeeTableRecords([$revision])->assertCanNotSeeTableRecords([$first, $old]);

        $this->assertSame('3', TenderResource::getNavigationBadge());
    }

    public function test_company_and_date_filters(): void
    {
        $mine = $this->waiting();
        $other = $this->makeTender($this->otherHrd()->company, ['status' => 'menunggu', 'queue_number' => 50, 'submitted_at' => now()->subDays(10)]);

        $this->actingAs($this->admin());
        Livewire::test(ListTenders::class)
            ->filterTable('company', $mine->company_id)->assertCanSeeTableRecords([$mine])->assertCanNotSeeTableRecords([$other]);
        Livewire::test(ListTenders::class)
            ->filterTable('submitted_at', ['from' => now()->subDays(2)->toDateString()])
            ->assertCanSeeTableRecords([$mine])->assertCanNotSeeTableRecords([$other]);
    }

    // ---- View ----

    public function test_view_shows_the_positions_by_kelompok_and_the_file_links(): void
    {
        $tender = $this->waiting(['revision_note' => 'Dokumen KAK sebelumnya buram.']);

        Model::preventLazyLoading();
        $this->actingAs($this->admin());
        $page = Livewire::test(ViewTender::class, ['record' => $tender->getRouteKey()])->assertOk();
        $html = $page->html();

        foreach (Tender::GROUPS as $label) {
            $page->assertSee($label);
        }
        // Kelompok order: Tenaga Ahli, then Sub Professional, then Pendukung, each with its own rows.
        $this->assertTrue(strpos($html, 'Tim Leader MK') < strpos($html, 'Kelompok Sub Professional Staff'));
        $this->assertTrue(strpos($html, 'Kelompok Sub Professional Staff') < strpos($html, 'Quality Engineer'));
        $this->assertTrue(strpos($html, 'Kelompok Tenaga Pendukung') < strpos($html, 'Operator Komputer'));
        $page->assertSee('Ahli Manajemen Konstruksi')->assertSee('Madya')->assertSee('min. 10 tahun')->assertSee('5 orang')
            ->assertSee('S1 Arsitektur')->assertSee('Non SKK')
            ->assertSee('12 posisi, 16 orang')->assertSee('Rp750.000')->assertSee('30 hari')
            ->assertSee('Dokumen KAK sebelumnya buram.')->assertSee($this->company()->name)->assertSee($this->hrd()->email)
            ->assertSee(route('admin.file', ['bukti-tender', $tender->id]), false)
            ->assertSee(route('admin.file', ['dokumen-tender', $tender->id]), false)
            ->assertActionVisible('setujui')->assertActionVisible('revisi')->assertActionVisible('tolak')->assertActionVisible('invoice');
    }

    public function test_invoice_downloads_from_the_admin(): void
    {
        $tender = $this->waiting();
        $this->actingAs($this->admin());
        Livewire::test(ListTenders::class)->callTableAction('invoice', $tender)->assertFileDownloaded();
    }

    // ---- Outcomes ----

    public function test_approve_puts_the_tender_and_its_positions_on_air_but_not_in_the_posting_lists(): void
    {
        Notification::fake();
        $tender = $this->waiting(['days' => 45]);
        $publicBefore = JobPosting::count();

        $this->actingAs($this->admin());
        Livewire::test(ListTenders::class)->callTableAction('setujui', $tender)->assertNotified('Tender tayang');

        $tender->refresh();
        $this->assertSame('aktif', $tender->status);
        $this->assertNotNull($tender->approved_at);
        $this->assertSame(today()->addDays(45)->toDateString(), $tender->closes_at->toDateString());
        foreach ($this->positionsOf($tender) as $position) {
            $this->assertSame(['aktif', today()->addDays(45)->toDateString()], [$position->status, $position->closes_at->toDateString()]);
            $this->assertNotNull($position->approved_at);
        }
        // Still hidden from every normal posting list until W3 shows tender pages.
        $this->assertSame($publicBefore, JobPosting::count());
        $this->get('/lowongan')->assertOk()->assertDontSee('Tim Leader MK');

        $activity = AdminActivity::where('action', 'tender_approved')->sole();
        $this->assertTrue($activity->subject->is($tender));
        $this->assertSame('Tender disetujui', $activity->actionLabel());

        Notification::assertSentTo($this->hrd(), TenderApproved::class, function (TenderApproved $mail) use ($tender) {
            $html = (string) $mail->toMail($this->hrd())->render();

            return $mail->headcount === 16 && str_contains($html, today()->addDays(45)->translatedFormat('j F Y'))
                && str_contains($html, '16 orang') && str_contains($html, route('company.tenders.show', $tender));
        });

        // Second click, or another admin: nothing changes, nothing logged.
        Livewire::test(ListTenders::class)->assertTableActionHidden('setujui', $tender);
        $this->assertFalse(TenderReview::approve($tender));
        $this->assertSame(1, AdminActivity::count());
        Notification::assertSentToTimes($this->hrd(), TenderApproved::class, 1);
    }

    public function test_revision_needs_a_note_and_the_company_resubmits_without_paying(): void
    {
        Notification::fake();
        $tender = $this->waiting();
        $this->actingAs($this->admin());

        Livewire::test(ListTenders::class)->callTableAction('revisi', $tender, data: ['note' => 'kurang'])
            ->assertHasTableActionErrors(['note' => 'min']);
        Livewire::test(ListTenders::class)->callTableAction('revisi', $tender, data: ['note' => ''])
            ->assertHasTableActionErrors(['note' => 'required']);
        $this->assertSame('menunggu', $tender->fresh()->status);

        Livewire::test(ListTenders::class)->callTableAction('revisi', $tender, data: ['note' => 'Dokumen KAK tidak terbaca, unggah ulang.'])
            ->assertHasNoTableActionErrors()->assertNotified('Permintaan revisi dikirim');

        $tender->refresh();
        $this->assertSame(['perlu_revisi', 'Dokumen KAK tidak terbaca, unggah ulang.'], [$tender->status, $tender->revision_note]);
        $this->assertSame('tender_draf', $this->positionsOf($tender)->first()->status);
        $this->assertStringContainsString('Dokumen KAK tidak terbaca', AdminActivity::where('action', 'tender_revision')->sole()->description);
        Notification::assertSentTo($this->hrd(), TenderRevisionRequested::class, function (TenderRevisionRequested $mail) use ($tender) {
            $html = (string) $mail->toMail($this->hrd())->render();

            return str_contains($html, 'Dokumen KAK tidak terbaca') && str_contains($html, route('company.tenders.edit', $tender));
        });

        // W1: the company sends it again on the same payment, and it is back in the queue.
        $this->actingAs($this->hrd())->post(route('company.tenders.submit', $tender), [
            'document' => UploadedFile::fake()->create('kak-baru.pdf', 100, 'application/pdf'),
        ])->assertSessionHasNoErrors();
        $this->assertSame('menunggu', $tender->fresh()->status);
        $this->assertSame(750000, $tender->fresh()->price);
    }

    public function test_reject_needs_a_reason(): void
    {
        Notification::fake();
        $tender = $this->waiting();
        $this->actingAs($this->admin());

        Livewire::test(ListTenders::class)->callTableAction('tolak', $tender, data: ['reason' => ''])
            ->assertHasTableActionErrors(['reason' => 'required']);
        Livewire::test(ViewTender::class, ['record' => $tender->getRouteKey()])
            ->callAction('tolak', data: ['reason' => 'Dana belum masuk ke rekening.'])
            ->assertHasNoActionErrors()->assertNotified('Tender ditolak');

        $tender->refresh();
        $this->assertSame(['ditolak', 'Dana belum masuk ke rekening.'], [$tender->status, $tender->reject_reason]);
        $this->assertSame('tender_draf', $this->positionsOf($tender)->first()->status);
        $this->assertSame('Tender ditolak', AdminActivity::where('action', 'tender_rejected')->sole()->actionLabel());
        Notification::assertSentTo($this->hrd(), TenderRejected::class, fn (TenderRejected $mail) => str_contains((string) $mail->toMail($this->hrd())->render(), 'Dana belum masuk ke rekening.'));
    }

    public function test_every_outcome_is_a_no_op_on_a_tender_that_is_not_waiting(): void
    {
        Notification::fake();
        $this->actingAs($this->admin());

        foreach (['perlu_revisi', 'aktif', 'ditolak', 'dibatalkan', 'draf'] as $status) {
            $tender = $this->waiting(['status' => $status]);
            $this->assertFalse(TenderReview::approve($tender));
            $this->assertFalse(TenderReview::requestRevision($tender, 'Catatan revisi yang cukup panjang.'));
            $this->assertFalse(TenderReview::reject($tender, 'Alasan penolakan yang cukup panjang.'));
            $this->assertSame($status, $tender->fresh()->status);
        }
        $this->assertSame(0, AdminActivity::count());
        Notification::assertNothingSent();

        // Another admin decided while this page was open: approving afterwards changes nothing.
        $tender = $this->waiting();
        $page = Livewire::test(ViewTender::class, ['record' => $tender->getRouteKey()])->assertActionVisible('setujui');
        TenderReview::reject($tender, 'Ditolak lebih dulu oleh admin lain.');
        $page->callAction('setujui');
        $this->assertSame('ditolak', $tender->fresh()->status);
        $this->assertSame(1, AdminActivity::count());
        // The stale instance an action may still hold gets the no-op too.
        $stale = Tender::find($tender->id)->forceFill(['status' => 'menunggu']);
        $this->assertFalse(TenderReview::approve($stale));
        $this->assertSame('ditolak', $stale->status);
    }

    // ---- Stats ----

    public function test_stats_count_exact_values(): void
    {
        $this->actingAs($this->admin());
        $this->assertSame(['Menunggu verifikasi' => 0, 'Perlu revisi' => 0, 'Aktif' => 0, 'Pendapatan tender bulan ini' => 'Rp0'], $this->cards());

        $this->waiting();
        $this->waiting();
        $this->waiting(['status' => 'perlu_revisi']);
        $this->waiting(['status' => 'aktif', 'approved_at' => now(), 'price' => 1500000]);
        $this->waiting(['status' => 'ditutup', 'approved_at' => now(), 'price' => 750000]);
        // Last month, rejected, or never approved: not this month's revenue.
        $this->waiting(['status' => 'aktif', 'approved_at' => now()->subMonthNoOverflow()->startOfMonth(), 'price' => 900000]);
        $this->waiting(['status' => 'ditolak', 'price' => 750000]);
        $this->makeTender();

        $this->assertSame(['Menunggu verifikasi' => 2, 'Perlu revisi' => 1, 'Aktif' => 2, 'Pendapatan tender bulan ini' => 'Rp2.250.000'], $this->cards());
        Livewire::test(ListTenders::class)->assertSee('Pendapatan tender bulan ini');
    }

    // ---- Admin bell on submit ----

    public function test_admins_are_alerted_when_a_tender_enters_the_queue(): void
    {
        Notification::fake();
        $admin = $this->admin();
        $admin->forceFill(['notification_prefs' => ['tender_submitted' => 'bell_email']])->save();
        $this->assertArrayHasKey('tender_submitted', AdminAlerts::events());

        $tender = $this->makeTender();
        $this->actingAs($this->hrd())->post(route('company.tenders.submit', $tender), [
            'payment_proof' => UploadedFile::fake()->image('bukti.jpg'),
            'document' => UploadedFile::fake()->create('kak.pdf', 100, 'application/pdf'),
        ])->assertSessionHasNoErrors();

        $url = TenderResource::getUrl('view', ['record' => $tender]);
        Notification::assertSentToTimes($admin, DatabaseNotification::class, 1);
        Notification::assertSentTo($admin, DatabaseNotification::class, fn (DatabaseNotification $n) => $n->data['title'] === 'Tender Proyek menunggu verifikasi'
            && str_contains($n->data['body'], 'Tender Uji') && $n->data['actions'][0]['url'] === $url);
        Notification::assertSentTo($admin, AdminAlertMail::class, fn (AdminAlertMail $mail) => $mail->url === $url);

        // Any later save of a waiting tender does not alert again.
        $tender->fresh()->update(['title' => 'Judul baru']);
        Notification::assertSentToTimes($admin, DatabaseNotification::class, 1);

        // A resubmitted revision alerts as a revision.
        TenderReview::requestRevision($tender->fresh(), 'Dokumen KAK tidak terbaca, unggah ulang.');
        $this->post(route('company.tenders.submit', $tender), [])->assertSessionHasNoErrors();
        Notification::assertSentTo($admin, DatabaseNotification::class, fn (DatabaseNotification $n) => $n->data['title'] === 'Revisi Tender Proyek dikirim');

        // Outside the feature: no event offered, nothing sent.
        config(['kabelota.package' => 'basic', 'kabelota.features.war_tender' => 'pro']);
        $this->assertArrayNotHasKey('tender_submitted', AdminAlerts::events());
        $this->makeTender()->update(['status' => 'menunggu', 'queue_number' => 9]);
        Notification::assertSentToTimes($admin, DatabaseNotification::class, 2);
    }
}
