<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\JobPosting;
use App\Models\Talent;
use App\Models\Tender;
use App\Models\User;
use App\Support\JobPrices;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\WarTenderHelpers;
use Tests\TestCase;

/** War Tender W1, company side: Tender Saya, draft form, Kirim untuk verifikasi, revision, cancel, ownership. */
class WarTenderCompanyTest extends TestCase
{
    /** Each fake transfer slip gets its own size, so it is a different file (one slip pays once, K-15). */
    private static int $slips = 0;

    use RefreshDatabase;
    use WarTenderHelpers;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function files(bool $proof = true, bool $document = true): array
    {
        return array_filter([
            'payment_proof' => $proof ? UploadedFile::fake()->image('bukti.jpg', 10 + self::$slips++) : null,
            'document' => $document ? UploadedFile::fake()->create('kak.pdf', 300, 'application/pdf') : null,
        ]);
    }

    private function storeDraft(array $overrides = []): Tender
    {
        $this->actingAs($this->hrd())->post(route('company.tenders.store'), $this->tenderPayload($overrides))->assertSessionHasNoErrors();

        return Tender::latest('id')->firstOrFail();
    }

    // ---- Feature gate and access ----

    public static function packages(): array
    {
        return ['basic' => ['basic'], 'standard' => ['standard'], 'pro' => ['pro']];
    }

    #[DataProvider('packages')]
    public function test_available_in_every_package_while_the_key_allows_it(string $package): void
    {
        config(['kabelota.package' => $package]);

        $this->actingAs($this->hrd())->get(route('company.tenders.index'))->assertOk()->assertSee('<h1>Tender Proyek</h1>', false)->assertSee('Pasang Tender Proyek');
        $this->get(route('company.jobs'))->assertOk()->assertSee('Tender Proyek')->assertSee(route('company.tenders.index'));
        $this->get(route('company.tenders.create'))->assertOk();
    }

    #[DataProvider('packages')]
    public function test_clients_without_the_feature_get_404_and_no_menu(string $package): void
    {
        config(['kabelota.package' => $package, 'kabelota.features.war_tender' => 'pro']);
        $on = $package === 'pro';
        $tender = $this->makeTender();

        $this->actingAs($this->hrd())->get(route('company.jobs'))->assertOk();
        $on ? $this->get(route('company.jobs'))->assertSee('Tender Proyek') : $this->get(route('company.jobs'))->assertDontSee('Tender Proyek');
        foreach ([route('company.tenders.index'), route('company.tenders.create'), route('company.tenders.show', $tender), route('company.tenders.edit', $tender)] as $url) {
            $this->get($url)->assertStatus($on ? 200 : 404);
        }
        if (! $on) {
            $this->post(route('company.tenders.store'), $this->tenderPayload())->assertNotFound();
            $this->post(route('company.tenders.submit', $tender), $this->files())->assertNotFound();
            $this->post(route('company.tenders.cancel', $tender))->assertNotFound();
            // Guests too: a 404, not a login redirect.
            auth()->logout();
            $this->get(route('company.tenders.index'))->assertNotFound();
        }
    }

    #[DataProvider('packages')]
    public function test_companies_page_offers_tender_proyek_while_the_feature_is_on(string $package): void
    {
        config(['kabelota.package' => $package]);
        $note = 'Satu pembayaran untuk banyak posisi: tenaga ahli, sub professional, dan tenaga pendukung.';

        // Guests get the sign-up popup, like Pasang Lowongan.
        $this->get('/untuk-perusahaan')->assertOk()
            ->assertSee('Pasang Tender Proyek')->assertSee($note)->assertSee('memasang Tender Proyek')
            ->assertSee('Tender Proyek</b>', false)->assertDontSee(route('company.tenders.create'));

        // A company goes straight to the form; a talent gets the popup.
        $this->actingAs($this->hrd())->get('/untuk-perusahaan')->assertOk()->assertSee('href="'.route('company.tenders.create').'"', false);
        $talentUser = User::factory()->create(['role' => 'talenta']);
        $this->actingAs($talentUser)->get('/untuk-perusahaan')->assertOk()->assertSee('Pasang Tender Proyek')->assertDontSee(route('company.tenders.create'));
    }

    public function test_without_the_feature_there_is_no_tender_markup_anywhere(): void
    {
        config(['kabelota.package' => 'basic', 'kabelota.features.war_tender' => 'pro']);

        $this->get('/untuk-perusahaan')->assertOk()->assertDontSee('Tender Proyek')->assertDontSee('Satu pembayaran untuk banyak posisi');
        $this->actingAs($this->hrd())->get('/untuk-perusahaan')->assertOk()->assertDontSee('Tender Proyek');
        $this->get(route('company.dashboard'))->assertOk()->assertDontSee('Tender Proyek')->assertDontSee('/perusahaan/tender');
    }

    public function test_account_menu_links_to_tender_proyek(): void
    {
        $this->actingAs($this->hrd())->get(route('company.dashboard'))->assertOk()
            ->assertSee('href="'.route('company.tenders.index').'"', false);
    }

    public function test_company_only_and_verified_only(): void
    {
        $this->get(route('company.tenders.index'))->assertRedirect(route('login'));

        $talentUser = User::factory()->create(['role' => 'talenta']);
        Talent::factory()->create(['user_id' => $talentUser->id]);
        $this->actingAs($talentUser)->get(route('company.tenders.index'))->assertRedirect(route('home'));
        $this->post(route('company.tenders.store'), $this->tenderPayload())->assertRedirect(route('home'));

        $pending = User::forceCreate(['name' => 'HRD Baru', 'email' => 'baru@uji.test', 'role' => 'perusahaan', 'password' => 'password', 'email_verified_at' => now()]);
        Company::create(['user_id' => $pending->id, 'name' => 'CV Belum', 'type' => 'kontraktor', 'city' => 'Palu', 'status' => 'menunggu']);
        $this->actingAs($pending)->get(route('company.tenders.index'))->assertRedirect(route('company.profile'));
        $this->post(route('company.tenders.store'), $this->tenderPayload())->assertRedirect(route('company.profile'));
        $this->assertSame(0, Tender::count());
    }

    public function test_submit_and_writes_are_throttled(): void
    {
        $middleware = fn (string $name) => Route::getRoutes()->getByName($name)->gatherMiddleware();

        $this->assertContains('throttle:6,1,tender-submit', $middleware('company.tenders.submit'));
        $this->assertContains('throttle:20,1,tender', $middleware('company.tenders.store'));
        $this->assertContains('throttle:20,1,tender', $middleware('company.tenders.update'));
    }

    // ---- Draft ----

    public function test_form_shows_the_three_kelompok_and_the_price(): void
    {
        $this->actingAs($this->hrd())->get(route('company.tenders.create'))->assertOk()
            ->assertSee('Kelompok Tenaga Ahli (Professional Staff)')
            ->assertSee('Kelompok Sub Professional Staff')
            ->assertSee('Kelompok Tenaga Pendukung')
            ->assertSee('Rp750.000')
            ->assertSee('Simpan draf');
    }

    public function test_draft_is_saved_with_its_positions_and_no_payment(): void
    {
        $tender = $this->storeDraft();

        $this->assertSame('draf', $tender->status);
        $this->assertSame($this->company()->id, $tender->company_id);
        $this->assertSame('Pembangunan Gedung Rawat Inap RSUD Undata Tahap II', $tender->project_name);
        $this->assertSame(750000, $tender->price);
        $this->assertSame(30, $tender->days);
        $this->assertNull($tender->payment_proof_path);
        $this->assertNull($tender->queue_number);
        $this->assertCount(12, $tender->positions);
        $this->assertSame(16, $tender->headcount());
        $this->assertSame(session('toast'), 'Draf tender disimpan. Periksa lagi, lalu kirim untuk verifikasi.');

        $this->get(route('company.tenders.show', $tender))->assertOk()
            ->assertSee('Konsultan MK Gedung Rawat Inap RSUD Undata')->assertSee('Tim Leader MK')->assertSee('Quality Engineer')
            ->assertSee('Madya')->assertSee('Non SKK')->assertSee('Kirim untuk verifikasi');
    }

    public function test_audience_comes_from_the_kelompok(): void
    {
        $tender = $this->storeDraft();

        $audience = $tender->positions->groupBy('group')->map(fn ($rows) => $rows->pluck('audience')->unique()->values()->all())->all();
        $this->assertSame(['ahli' => ['alumni'], 'sub_ahli' => ['alumni'], 'pendukung' => ['semua']], $audience);
    }

    public function test_extra_days_are_priced_on_the_server(): void
    {
        $tender = $this->storeDraft(['days' => 45]);

        $this->assertSame(45, $tender->days);
        $this->assertSame(750000 + 15 * JobPrices::extraDay(), $tender->price);
        $this->assertSame([45], $tender->positions->pluck('days')->unique()->values()->all());
    }

    public function test_validation_of_the_tender_fields(): void
    {
        $this->actingAs($this->hrd())->post(route('company.tenders.store'), $this->tenderPayload([
            'title' => '', 'project_name' => str_repeat('a', 201), 'location' => 'Jakarta', 'description' => 'pendek', 'days' => 5,
        ]))->assertSessionHasErrors(['title', 'project_name', 'location', 'description', 'days']);

        $this->assertSame(0, Tender::count());
    }

    public function test_validation_of_positions(): void
    {
        $user = $this->hrd();
        $bad = fn (array $positions) => $this->actingAs($user)->post(route('company.tenders.store'), $this->tenderPayload(['positions' => $positions]));
        $row = ['group' => 'ahli', 'title' => 'Ahli Jalan', 'quota' => 1];

        $bad([])->assertSessionHasErrors('positions');
        $bad([array_merge($row, ['title' => ''])])->assertSessionHasErrors('positions.0.title');
        $bad([['group' => 'ahli', 'title' => str_repeat('x', 141), 'quota' => 1]])->assertSessionHasErrors('positions.0.title_other');
        $bad([$row, ['group' => 'direksi', 'title' => 'Bos', 'quota' => 1]])->assertSessionHasErrors('positions.1.group');
        $bad([['group' => 'ahli', 'title' => 'Ahli', 'quota' => 0]])->assertSessionHasErrors('positions.0.quota');
        $bad([['group' => 'ahli', 'title' => 'Ahli', 'quota' => 61]])->assertSessionHasErrors('positions.0.quota');
        $bad([$row + ['skk_level' => 6, 'skk_field' => 'Ahli Teknik Jalan']])->assertSessionHasErrors('positions.0.skk_level');
        $bad([$row + ['skk_level' => 7]])->assertSessionHasErrors('positions.0.skk_field');
        $bad([$row + ['experience_years' => 41]])->assertSessionHasErrors('positions.0.experience_years_other');
        $bad([$row + ['education' => str_repeat('x', 121)]])->assertSessionHasErrors('positions.0.education_other');

        // 61 rows, or 61 people in fewer rows.
        $bad(array_fill(0, 61, $row))->assertSessionHasErrors('positions');
        $bad([array_merge($row, ['quota' => 40]), array_merge($row, ['quota' => 21])])->assertSessionHasErrors('positions');
        $bad([array_merge($row, ['quota' => 40]), array_merge($row, ['quota' => 20])])->assertSessionHasNoErrors();

        $this->assertSame(1, Tender::count());
    }

    public function test_tampered_input_fails_validation_never_a_500(): void
    {
        $user = $this->hrd();
        $send = fn (array $overrides) => $this->actingAs($user)->post(route('company.tenders.store'), $this->tenderPayload($overrides));

        $send(['positions' => 'semua'])->assertSessionHasErrors('positions');
        $send(['positions' => ['bukan-array']])->assertSessionHasErrors('positions.0');
        $send(['positions' => [['group' => 'ahli', 'title' => ['a'], 'quota' => 1]]])->assertSessionHasErrors('positions.0.title');
        $send(['positions' => [['group' => ['ahli'], 'title' => 'A', 'quota' => 1]]])->assertSessionHasErrors('positions.0.group');
        $send(['positions' => [['group' => 'ahli', 'title' => 'A', 'quota' => [1]]]])->assertSessionHasErrors('positions.0.quota');
        $send(['positions' => [['group' => 'ahli', 'title' => 'A', 'quota' => 1, 'skk_level' => [7]]]])->assertSessionHasErrors('positions.0.skk_level');
        // Fields the server decides cannot be posted.
        $send(['positions' => [['group' => 'ahli', 'title' => 'A', 'quota' => 1, 'audience' => 'mahasiswa']]])->assertSessionHasErrors('positions.0');
        $send(['positions' => [['group' => 'ahli', 'title' => 'A', 'quota' => 1, 'status' => 'aktif']]])->assertSessionHasErrors('positions.0');
        $send(['title' => ['x']])->assertSessionHasErrors('title');
        $send(['days' => ['60']])->assertSessionHasErrors('days');

        $this->assertSame(0, Tender::count());

        // A posted price or status is ignored.
        $this->storeDraft(['price' => 1, 'status' => 'aktif', 'company_id' => 999]);
        $tender = Tender::sole();
        $this->assertSame(['draf', 750000, $this->company()->id], [$tender->status, $tender->price, $tender->company_id]);
    }

    public function test_draft_can_be_edited(): void
    {
        $tender = $this->storeDraft();

        $this->get(route('company.tenders.edit', $tender))->assertOk()->assertSee('Tim Leader MK')->assertSee('Simpan perubahan');
        $rows = self::examplePositions();
        $rows[5]['quota'] = 10; // Quality Engineer x10: 21 people
        $this->put(route('company.tenders.update', $tender), $this->tenderPayload(['title' => 'Tender Revisi Judul', 'positions' => $rows]))
            ->assertRedirect(route('company.tenders.show', $tender))->assertSessionHasNoErrors();

        $tender->refresh();
        $this->assertSame('Tender Revisi Judul', $tender->title);
        $this->assertSame(21, $tender->headcount());
        $this->assertSame(1500000, $tender->price);
        $this->assertSame(12, $this->positionsOf($tender)->count());
    }

    // ---- Kirim untuk verifikasi ----

    public function test_submit_requires_both_files(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $tender = $this->storeDraft();

        $this->post(route('company.tenders.submit', $tender), [])->assertSessionHasErrors(['payment_proof', 'document']);
        $this->post(route('company.tenders.submit', $tender), $this->files(document: false))->assertSessionHasErrors('document');
        $this->post(route('company.tenders.submit', $tender), $this->files(proof: false))->assertSessionHasErrors('payment_proof');
        $this->post(route('company.tenders.submit', $tender), ['payment_proof' => UploadedFile::fake()->image('b.jpg'), 'document' => UploadedFile::fake()->image('kak.jpg')])->assertSessionHasErrors('document');
        $this->post(route('company.tenders.submit', $tender), ['payment_proof' => UploadedFile::fake()->image('b.jpg'), 'document' => UploadedFile::fake()->create('kak.pdf', 6000, 'application/pdf')])->assertSessionHasErrors('document');
        $this->post(route('company.tenders.submit', $tender), ['payment_proof' => UploadedFile::fake()->create('b.pdf', 3000, 'application/pdf'), 'document' => UploadedFile::fake()->create('kak.pdf', 100, 'application/pdf')])->assertSessionHasErrors('payment_proof');
        $this->post(route('company.tenders.submit', $tender), ['payment_proof' => 'teks', 'document' => ['x']])->assertSessionHasErrors(['payment_proof', 'document']);

        $this->assertSame('draf', $tender->fresh()->status);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_submit_queues_the_tender_and_locks_it(): void
    {
        $first = $this->storeDraft();
        $this->post(route('company.tenders.submit', $first), $this->files())->assertRedirect(route('company.tenders.show', $first));
        $this->assertSame('Tender dikirim untuk verifikasi. Nomor antrean Anda 1.', session('toast'));

        $first->refresh();
        $this->assertSame('menunggu', $first->status);
        $this->assertSame(1, $first->queue_number);
        $this->assertNotNull($first->submitted_at);
        $this->assertSame([750000, 30, 20], [$first->price, $first->days, $first->paid_positions]);
        Storage::disk('local')->assertExists($first->payment_proof_path);
        Storage::disk('local')->assertExists($first->document_path);
        $this->assertStringStartsWith('tender-proofs/', $first->payment_proof_path);
        $this->assertStringStartsWith('tender-documents/', $first->document_path);
        // Positions stay inert until the admin approves (W2).
        $this->assertSame([JobPosting::TENDER_DRAFT], $this->positionsOf($first)->pluck('status')->unique()->values()->all());

        $second = $this->storeDraft(['title' => 'Tender Kedua']);
        $this->post(route('company.tenders.submit', $second), $this->files());
        $this->assertSame(2, $second->fresh()->queue_number);

        // Locked: no edit, no update, no second submit.
        $this->get(route('company.tenders.edit', $first))->assertRedirect(route('company.tenders.show', $first));
        $this->put(route('company.tenders.update', $first), $this->tenderPayload(['title' => 'Diubah Diam-diam']))->assertRedirect(route('company.tenders.show', $first));
        $this->post(route('company.tenders.submit', $first), $this->files())->assertRedirect(route('company.tenders.show', $first));
        $first->refresh();
        $this->assertSame(['Konsultan MK Gedung Rawat Inap RSUD Undata', 1], [$first->title, $first->queue_number]);
        $this->get(route('company.tenders.show', $first))->assertOk()->assertSee('Nomor antrean')->assertDontSee('Ubah tender');
    }

    public function test_price_is_fixed_when_sent_not_when_drafted(): void
    {
        $tender = $this->storeDraft();
        JobPrices::save(['tender_price' => 800000], $this->admin());
        JobPrices::flush();

        $this->actingAs($this->hrd())->get(route('company.tenders.show', $tender))->assertSee('Rp800.000');
        $this->post(route('company.tenders.submit', $tender), $this->files());
        $this->assertSame(800000, $tender->fresh()->price);

        // Later price changes leave the paid tender alone.
        JobPrices::save(['tender_price' => 900000], $this->admin());
        JobPrices::flush();
        $this->assertSame(800000, $tender->fresh()->price);
    }

    public function test_submit_prices_the_positions_as_they_are_under_the_lock(): void
    {
        $tender = $this->storeDraft();
        $this->assertSame(16, (int) $this->positionsOf($tender)->sum('quota'));

        // A concurrent PUT lands after the request started: 10 more people just before the lock is taken.
        $changed = false;
        Event::listen(TransactionBeginning::class, function () use (&$changed, $tender) {
            if (! $changed) {
                $changed = true;
                JobPosting::withoutGlobalScope(JobPosting::STANDALONE)->where('tender_id', $tender->id)->where('title', 'Quality Engineer')->update(['quota' => 15]);
            }
        });
        $this->post(route('company.tenders.submit', $tender), $this->files())->assertRedirect(route('company.tenders.show', $tender));

        $quote = JobPrices::tenderQuote(26, 30);
        $tender->refresh();
        $this->assertTrue($changed);
        $this->assertSame([$quote['total'], $quote['covered']], [$tender->price, $tender->paid_positions]);
        $this->assertSame(40, $tender->paid_positions);
    }

    public function test_submit_without_positions_left_under_the_lock_is_refused_and_files_removed(): void
    {
        $tender = $this->storeDraft();
        Event::listen(TransactionBeginning::class, fn () => JobPosting::withoutGlobalScope(JobPosting::STANDALONE)->where('tender_id', $tender->id)->delete());

        $this->post(route('company.tenders.submit', $tender), $this->files())->assertSessionHasErrors('positions');

        $this->assertSame('draf', $tender->fresh()->status);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_queue_numbers_follow_the_waiting_set(): void
    {
        $a = $this->storeDraft(['title' => 'Antre A']);
        $b = $this->storeDraft(['title' => 'Antre B']);
        $this->post(route('company.tenders.submit', $a), $this->files());
        $this->post(route('company.tenders.submit', $b), $this->files());
        $this->assertSame([1, 2], [$a->fresh()->queue_number, $b->fresh()->queue_number]);

        DB::transaction(fn () => $this->assertSame(3, Tender::nextQueueNumber()));
    }

    public function test_revision_is_resubmitted_without_a_new_payment(): void
    {
        $tender = $this->storeDraft();
        $this->post(route('company.tenders.submit', $tender), $this->files());
        $tender->refresh();
        [$proof, $document, $price] = [$tender->payment_proof_path, $tender->document_path, $tender->price];
        // Another tender joins the queue meanwhile.
        $other = $this->storeDraft(['title' => 'Tender Lain']);
        $this->post(route('company.tenders.submit', $other), $this->files());

        // Admin (W2) asks for a revision.
        $tender->update(['status' => 'perlu_revisi', 'revision_note' => 'Lengkapi syarat pendidikan Operator Komputer.']);
        JobPrices::save(['tender_price' => 999000], $this->admin());
        JobPrices::flush();

        $this->actingAs($this->hrd())->get(route('company.tenders.show', $tender))->assertOk()
            ->assertSee('Lengkapi syarat pendidikan Operator Komputer.')->assertSee('tanpa biaya baru')->assertDontSee('Bukti transfer');
        $rows = self::examplePositions();
        $rows[11]['education'] = 'SMK Teknik Komputer';
        $this->put(route('company.tenders.update', $tender), $this->tenderPayload(['positions' => $rows, 'days' => 80]))->assertSessionHasNoErrors();

        // More people than the payment covers is refused during a revision.
        $tooMany = $rows;
        $tooMany[5]['quota'] = 10;
        $this->put(route('company.tenders.update', $tender), $this->tenderPayload(['positions' => $tooMany]))->assertSessionHasErrors('positions');

        // No payment proof needed; the document is optional and may be replaced.
        $this->post(route('company.tenders.submit', $tender), [])->assertSessionHasNoErrors();
        $tender->refresh();
        $this->assertSame('menunggu', $tender->status);
        $this->assertSame([$proof, $document, $price, 30], [$tender->payment_proof_path, $tender->document_path, $tender->price, $tender->days]);
        $this->assertSame(3, $tender->queue_number);
        $this->assertSame('SMK Teknik Komputer', $tender->positions->last()->education);
        $this->assertSame('Revisi tender dikirim tanpa biaya baru. Nomor antrean Anda 3.', session('toast'));

        $tender->update(['status' => 'perlu_revisi']);
        $this->post(route('company.tenders.submit', $tender), ['payment_proof' => UploadedFile::fake()->image('baru.jpg'), 'document' => UploadedFile::fake()->create('kak-baru.pdf', 100, 'application/pdf')])->assertSessionHasNoErrors();
        $tender->refresh();
        $this->assertSame($proof, $tender->payment_proof_path);
        $this->assertNotSame($document, $tender->document_path);
        Storage::disk('local')->assertMissing($document);
        Storage::disk('local')->assertExists($tender->document_path);
    }

    // ---- Cancel ----

    public function test_cancel_only_before_approval(): void
    {
        $draft = $this->storeDraft();
        $this->post(route('company.tenders.cancel', $draft))->assertRedirect(route('company.tenders.show', $draft));
        $this->assertSame('dibatalkan', $draft->fresh()->status);
        $this->assertSame('Tender dibatalkan.', session('toast'));

        $waiting = $this->storeDraft(['title' => 'Menunggu']);
        $this->post(route('company.tenders.submit', $waiting), $this->files());
        $this->post(route('company.tenders.cancel', $waiting));
        $waiting->refresh();
        $this->assertSame(['dibatalkan', null], [$waiting->status, $waiting->queue_number]);
        $this->assertStringContainsString('pengembalian dana', session('toast'));

        $revision = $this->makeTender(attributes: ['status' => 'perlu_revisi']);
        $this->post(route('company.tenders.cancel', $revision));
        $this->assertSame('dibatalkan', $revision->fresh()->status);

        foreach (['aktif', 'ditolak', 'ditutup', 'dibatalkan'] as $status) {
            $tender = $this->makeTender(attributes: ['status' => $status]);
            $this->post(route('company.tenders.cancel', $tender))->assertRedirect(route('company.tenders.show', $tender));
            $this->assertSame($status, $tender->fresh()->status);
        }
    }

    // ---- Ownership ----

    public function test_other_companies_get_404_everywhere(): void
    {
        Storage::disk('local')->put('tender-documents/kak.pdf', '%PDF-1.4 uji');
        $tender = $this->makeTender(attributes: ['document_path' => 'tender-documents/kak.pdf']);
        $other = $this->otherHrd();

        $this->actingAs($other);
        $this->get(route('company.tenders.show', $tender))->assertNotFound();
        $this->get(route('company.tenders.edit', $tender))->assertNotFound();
        $this->get(route('company.tenders.document', $tender))->assertNotFound();
        $this->put(route('company.tenders.update', $tender), $this->tenderPayload(['title' => 'Dibajak']))->assertNotFound();
        $this->post(route('company.tenders.submit', $tender), $this->files())->assertNotFound();
        $this->post(route('company.tenders.cancel', $tender))->assertNotFound();
        $this->get(route('company.tenders.index'))->assertOk()->assertDontSee('Tender Uji');

        $tender->refresh();
        $this->assertSame(['Tender Uji', 'draf'], [$tender->title, $tender->status]);

        // The owner reads the document; nobody gets a missing one.
        $this->actingAs($this->hrd())->get(route('company.tenders.document', $tender))->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->get(route('company.tenders.document', $this->makeTender()))->assertNotFound();
        $this->get('/perusahaan/tender/abc')->assertNotFound();
    }

    public function test_admin_can_open_tender_files_and_companies_cannot(): void
    {
        Storage::disk('local')->put('tender-proofs/b.jpg', 'x');
        Storage::disk('local')->put('tender-documents/kak.pdf', '%PDF-1.4 uji');
        $tender = $this->makeTender(attributes: ['status' => 'menunggu', 'payment_proof_path' => 'tender-proofs/b.jpg', 'document_path' => 'tender-documents/kak.pdf']);

        $this->actingAs($this->admin())->get(route('admin.file', ['dokumen-tender', $tender->id]))->assertOk();
        $this->get(route('admin.file', ['bukti-tender', $tender->id]))->assertOk();
        $this->actingAs($this->hrd())->get(route('admin.file', ['dokumen-tender', $tender->id]))->assertForbidden();

        config(['kabelota.features.war_tender' => 'pro', 'kabelota.package' => 'basic']);
        $this->actingAs($this->admin())->get(route('admin.file', ['dokumen-tender', $tender->id]))->assertNotFound();
    }

    // ---- Tender Saya list ----

    public function test_list_tabs_filters_and_search(): void
    {
        $this->actingAs($this->hrd())->get(route('company.tenders.index'))->assertOk()->assertSee('Belum ada Tender Proyek');

        $this->makeTender(attributes: ['title' => 'Draf Gedung Sekolah']);
        $this->makeTender(attributes: ['title' => 'Menunggu Jembatan', 'status' => 'menunggu', 'queue_number' => 1]);
        $this->makeTender(attributes: ['title' => 'Revisi Irigasi', 'status' => 'perlu_revisi']);
        $this->makeTender(attributes: ['title' => 'Batal Tanggul', 'status' => 'dibatalkan']);
        $this->makeTender($this->otherHrd()->company, ['title' => 'Milik Orang Lain', 'status' => 'menunggu']);

        $this->get(route('company.tenders.index'))->assertOk()
            ->assertSee('Menunggu Jembatan')->assertSee('Revisi Irigasi')->assertDontSee('Draf Gedung Sekolah')->assertDontSee('Milik Orang Lain')
            ->assertSee('16 orang · 12 posisi');
        $this->get(route('company.tenders.index', ['tab' => 'draf']))->assertOk()->assertSee('Draf Gedung Sekolah')->assertDontSee('Menunggu Jembatan');
        $this->get(route('company.tenders.index', ['tab' => 'riwayat']))->assertOk()->assertSee('Batal Tanggul');
        $this->get(route('company.tenders.index', ['tab' => 'aktif', 'status' => 'perlu_revisi']))->assertOk()->assertSee('Revisi Irigasi')->assertDontSee('Menunggu Jembatan');
        $this->get(route('company.tenders.index', ['tab' => 'aktif', 'q' => 'jembatan']))->assertOk()->assertSee('Menunggu Jembatan')->assertDontSee('Revisi Irigasi');
        $this->get(route('company.tenders.index', ['q' => 'Proyek Uji', 'tab' => 'draf']))->assertOk()->assertSee('Draf Gedung Sekolah');
        // Crafted values fall back to the defaults.
        $this->get(route('company.tenders.index', ['tab' => ['x'], 'status' => 'ditolak', 'q' => ['y']]))->assertOk()->assertSee('Menunggu Jembatan');
    }

    public function test_only_drafts_open_the_draft_tab_first(): void
    {
        $this->makeTender(attributes: ['title' => 'Satu-satunya Draf']);

        $this->actingAs($this->hrd())->get(route('company.tenders.index'))->assertOk()->assertSee('Satu-satunya Draf');
    }
}
