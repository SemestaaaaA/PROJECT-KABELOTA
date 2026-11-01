<?php

namespace Tests\Feature;

use App\Enums\Availability;
use App\Filament\Pages\JobPriceSettings;
use App\Filament\Resources\ProfileListingPurchases\Pages\ListProfileListingPurchases;
use App\Filament\Resources\ProfileListingPurchases\ProfileListingPurchaseResource;
use App\Filament\Resources\ProfileListingPurchases\Widgets\ProfileListingStats;
use App\Models\AdminActivity;
use App\Models\ProfileListing;
use App\Models\ProfileListingPurchase;
use App\Models\Talent;
use App\Models\User;
use App\Notifications\ListingEnded;
use App\Notifications\ListingEndingSoon;
use App\Notifications\ListingPurchaseReviewed;
use App\Support\Invoice;
use App\Support\PaidListing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/** Bagian 3: Tayang profil berbayar (paid_listing). 1 paket = 5 kredit, 1 kredit = tayang 14 hari. */
class PaidListingTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Notification::fake();
        PaidListing::flush();
    }

    private function admin(): User
    {
        return User::where('role', 'admin')->firstOrFail();
    }

    private function hrd(): User
    {
        return User::where('email', 'hrd@demo.kabelota.test')->firstOrFail();
    }

    /** @return array{User, Talent} */
    private function talent(array $attrs = []): array
    {
        $user = User::factory()->create(['role' => 'talenta']);
        $talent = Talent::factory()->create($attrs + [
            'user_id' => $user->id, 'is_visible' => true, 'type' => 'alumni', 'availability' => Availability::Tersedia,
        ]);

        return [$user, $talent];
    }

    private function enable(bool $on = true, ?int $price = null): void
    {
        PaidListing::save(array_filter(['enabled' => $on, 'price' => $price], fn ($v) => $v !== null), $this->admin());
    }

    private function buy(User $user): TestResponse
    {
        return $this->actingAs($user)->post('/talenta/tayang/beli', ['payment_proof' => UploadedFile::fake()->image('bukti.jpg')]);
    }

    private function addSkk(Talent $talent, bool $verified): void
    {
        $talent->certifications()->create([
            'jabatan_kerja' => 'Ahli Teknik Jalan', 'jenjang' => 7, 'issued_at' => now()->subYear(), 'expires_at' => now()->addYears(2),
        ]);
        $talent->update(['skk_verified_at' => $verified ? now() : null]);
    }

    private function listNow(Talent $talent): ProfileListing
    {
        return $talent->listings()->create(['starts_at' => now(), 'ends_at' => now()->addDays(14)]);
    }

    public function test_switch_is_off_by_default_and_nothing_changes(): void
    {
        [$user] = $this->talent();
        $this->assertFalse(PaidListing::enabled());
        $this->assertSame(50000, PaidListing::price());

        $this->actingAs($user)->get('/talenta/tayang')->assertNotFound();
        $this->buy($user)->assertNotFound();
        $this->post('/talenta/tayang/aktifkan')->assertNotFound();
        $this->get('/talenta/dasbor')->assertOk()->assertDontSee(route('talent.listing'));
        $this->get('/talenta')->assertOk()->assertDontSee('Hanya yang tayang');
        $this->assertSame(0, ProfileListingPurchase::count());
        $this->assertFalse(ProfileListingPurchaseResource::canAccess());
    }

    public function test_on_shows_the_page_to_a_talent_with_a_profile_only(): void
    {
        $this->enable();
        [$user] = $this->talent();

        $this->actingAs($user)->get('/talenta/dasbor')->assertSee(route('talent.listing'));
        $this->get('/talenta/tayang')->assertOk()
            ->assertSee('Rp50.000')->assertSee('5 kredit')->assertSee('14 hari')
            ->assertSee(config('kabelota.bank.number'))->assertSee('Kredit tayang');

        // No profile yet: build it first. Companies and guests never reach the page.
        $empty = User::factory()->create(['role' => 'talenta']);
        $this->actingAs($empty)->get('/talenta/tayang')->assertRedirect(route('profile.edit'));
        $this->actingAs($this->hrd())->get('/talenta/tayang')->assertRedirect();
        auth()->logout();
        $this->get('/talenta/tayang')->assertRedirect();
    }

    public function test_purchase_is_approved_and_adds_credits(): void
    {
        $this->enable();
        [$user, $talent] = $this->talent();

        $this->buy($user)->assertRedirect(route('talent.listing'))->assertSessionHasNoErrors();
        $purchase = ProfileListingPurchase::sole();
        $this->assertSame(['menunggu', 5, 50000], [$purchase->status, $purchase->quantity, $purchase->price]);
        Storage::disk('local')->assertExists($purchase->proof_path);
        $this->get('/talenta/tayang')->assertSee('Menunggu verifikasi');

        // The stored price wins over a later price change.
        $this->enable(price: 70000);
        $this->assertSame(50000, $purchase->fresh()->price);

        $this->actingAs($this->admin());
        $this->assertSame('1', ProfileListingPurchaseResource::getNavigationBadge());
        Livewire::test(ListProfileListingPurchases::class)->assertCanSeeTableRecords([$purchase])->callTableAction('setujui', $purchase);

        $this->assertSame('disetujui', $purchase->fresh()->status);
        $this->assertSame(5, $talent->fresh()->listing_credits);
        $this->assertTrue(AdminActivity::where('action', 'listing_approved')->sole()->subject->is($purchase));
        Notification::assertSentTo($user, ListingPurchaseReviewed::class);

        // Wrong state: a second approval or a rejection changes nothing.
        try {
            PaidListing::approve($purchase->fresh(), $this->admin());
            $this->fail('Approved twice');
        } catch (ValidationException) {
        }
        Livewire::test(ListProfileListingPurchases::class)->assertTableActionHidden('setujui', $purchase)->assertTableActionHidden('tolak', $purchase);
        $this->assertSame(5, $talent->fresh()->listing_credits);

        preg_match('/Pendapatan tayang bulan ini\s*Rp([\d.]+)/', preg_replace('/\s+/', ' ', strip_tags(Livewire::test(ProfileListingStats::class)->html())), $m);
        $this->assertSame('50.000', $m[1] ?? null);
    }

    public function test_purchase_is_validated_and_can_be_rejected(): void
    {
        $this->enable();
        [$user, $talent] = $this->talent();

        $this->actingAs($user)->post('/talenta/tayang/beli', [])->assertSessionHasErrors('payment_proof');
        $this->post('/talenta/tayang/beli', ['payment_proof' => UploadedFile::fake()->create('x.exe', 10)])->assertSessionHasErrors('payment_proof');
        $this->buy($user);
        $purchase = ProfileListingPurchase::sole();

        $this->actingAs($this->admin());
        Livewire::test(ListProfileListingPurchases::class)->callTableAction('tolak', $purchase, data: ['reason' => 'Dana belum masuk.']);

        $purchase->refresh();
        $this->assertSame(['ditolak', 'Dana belum masuk.'], [$purchase->status, $purchase->reject_reason]);
        $this->assertSame(0, $talent->fresh()->listing_credits);
        $this->assertStringContainsString('Dana belum masuk.', AdminActivity::where('action', 'listing_rejected')->sole()->description);
        Notification::assertSentTo($user, ListingPurchaseReviewed::class, fn ($n) => $n->purchase->status === 'ditolak');
        $this->actingAs($user)->get('/talenta/tayang')->assertSee('Dana belum masuk.');
    }

    public function test_activation_spends_one_credit_and_allows_one_listing_at_a_time(): void
    {
        $this->enable();
        [$user, $talent] = $this->talent();
        $talent->forceFill(['listing_credits' => 1])->save();

        $this->actingAs($user)->post('/talenta/tayang/aktifkan')->assertRedirect(route('talent.listing'))->assertSessionHasNoErrors();
        $listing = ProfileListing::sole();
        $this->assertSame(0, $talent->fresh()->listing_credits);
        $this->assertEqualsWithDelta(now()->addDays(14)->timestamp, $listing->ends_at->timestamp, 2);
        $this->get('/talenta/tayang')->assertSee('Sedang tayang')->assertSee('14 hari lagi')->assertSee($listing->ends_at->translatedFormat('j F Y'));

        // A second listing while one runs is refused, even with credits left.
        $talent->forceFill(['listing_credits' => 3])->save();
        $this->post('/talenta/tayang/aktifkan')->assertSessionHasErrors('listing');
        $this->assertSame(1, ProfileListing::count());
        $this->assertSame(3, $talent->fresh()->listing_credits);

        // Never below zero.
        $this->travel(15)->days();
        $talent->forceFill(['listing_credits' => 0])->save();
        $this->post('/talenta/tayang/aktifkan')->assertSessionHasErrors('listing');
        $this->assertSame(0, $talent->fresh()->listing_credits);
        $this->assertSame(1, ProfileListing::count());
    }

    public function test_an_unverified_skk_blocks_activation(): void
    {
        $this->enable();
        [$user, $talent] = $this->talent();
        $talent->forceFill(['listing_credits' => 2])->save();
        $this->addSkk($talent, verified: false);

        $this->actingAs($user)->get('/talenta/tayang')->assertSee('SKK Anda belum diverifikasi admin')
            ->assertSee(route('profile.edit', ['langkah' => 3]), false);
        $this->post('/talenta/tayang/aktifkan')->assertSessionHasErrors('listing');
        $this->assertSame(0, ProfileListing::count());
        $this->assertSame(2, $talent->fresh()->listing_credits);

        $talent->update(['skk_verified_at' => now()]);
        $this->post('/talenta/tayang/aktifkan')->assertSessionHasNoErrors();
        $this->assertSame(1, ProfileListing::count());
    }

    public function test_scheduler_reminds_on_day_12_and_notifies_the_end_once(): void
    {
        [$user, $talent] = $this->talent();
        $listing = $this->listNow($talent);

        $this->travel(10)->days();
        $this->artisan('kabelota:profile-listings')->assertSuccessful();
        Notification::assertNothingSent();

        $this->travel(1)->days(); // day 12 starts
        $this->artisan('kabelota:profile-listings');
        $this->artisan('kabelota:profile-listings');
        Notification::assertSentToTimes($user, ListingEndingSoon::class, 1);
        $this->assertTrue($talent->fresh()->isListed());

        $this->travel(4)->days();
        $this->assertFalse($talent->fresh()->isListed());
        $this->artisan('kabelota:profile-listings');
        $this->artisan('kabelota:profile-listings');
        Notification::assertSentToTimes($user, ListingEnded::class, 1);
        $this->assertNotNull($listing->fresh()->expired_notified_at);
    }

    public function test_listed_profiles_rank_first_carry_the_badge_and_have_a_filter(): void
    {
        $this->enable();
        [, $listed] = $this->talent(['name' => 'Tayang Teratas, S.T.', 'availability' => Availability::TidakTersedia, 'experience_since' => now()->year]);
        $this->listNow($listed);
        [, $plain] = $this->talent(['name' => 'Biasa Saja, S.T.']);
        $viewer = $this->hrd();

        $page = $this->actingAs($viewer)->get('/talenta')->assertOk()->assertSee('Hanya yang tayang');
        $this->assertTrue($page->viewData('talents')->first()->is($listed));
        $this->assertSame(1, substr_count($page->getContent(), 'data-listed'));

        // Still inside the filters, and "Hanya yang tayang" keeps listed profiles only.
        $this->assertFalse($this->get('/talenta?tipe=mahasiswa')->viewData('talents')->contains($listed));
        $only = $this->get('/talenta?tayang=1')->viewData('talents');
        $this->assertSame([$listed->id], $only->pluck('id')->all());

        $this->get(route('talents.show', $listed))->assertSee('data-listed', false)->assertSee('Tayang');
        $this->get(route('talents.show', $plain))->assertDontSee('data-listed', false);

        // Switching sales off keeps the running listing until it ends.
        $this->enable(false);
        $this->assertTrue($this->get('/talenta')->viewData('talents')->first()->is($listed));
        $this->actingAs($listed->user)->get('/talenta/tayang')->assertOk();
    }

    public function test_guests_see_listed_profiles_first_without_extra_data(): void
    {
        $this->enable();
        [, $listed] = $this->talent(['name' => 'Rahasia Tayang, S.T.', 'availability' => Availability::TidakTersedia]);
        $this->listNow($listed);

        $page = $this->get('/talenta')->assertOk();
        $this->assertTrue($page->viewData('talents')->first()->is($listed));
        $this->assertLessThanOrEqual(12, $page->viewData('talents')->count());
        $page->assertDontSee('Rahasia Tayang')->assertDontSee('data-listed', false);
    }

    public function test_admin_sets_the_switch_and_price_on_the_price_page(): void
    {
        $this->actingAs($this->admin());

        Livewire::test(JobPriceSettings::class)
            ->assertSee('Tayang profil talenta')
            ->set('listingEnabled', true)
            ->call('stepListing', 10000)->assertSet('listingPrice', 60000)
            ->call('stepListing', 1234)->assertSet('listingPrice', 60000)
            ->callAction('saveListing');

        $this->assertTrue(PaidListing::enabled());
        $this->assertSame(60000, PaidListing::price());
        $log = AdminActivity::where('action', 'price_changed')->sole()->description;
        $this->assertStringContainsString('Tayang profil talenta: Mati → Nyala', $log);
        $this->assertStringContainsString('Harga paket tayang: Rp50.000 → Rp60.000', $log);

        Livewire::test(JobPriceSettings::class)->set('listingPrice', PaidListing::max() + 1)->callAction('saveListing')->assertHasErrors(['listingPrice']);
        Livewire::test(JobPriceSettings::class)->set('listingPrice', -1)->callAction('saveListing')->assertHasErrors(['listingPrice']);
        $this->assertSame(60000, PaidListing::price());
    }

    public function test_invoice_is_for_the_owner_and_uses_the_stored_price(): void
    {
        $this->enable();
        [$user] = $this->talent();
        $this->buy($user);
        $purchase = ProfileListingPurchase::sole();
        $this->enable(price: 90000);

        $invoice = Invoice::forListingPurchase($purchase);
        $this->assertSame(sprintf('INV-L-%d-%04d', now()->year, $purchase->id), $invoice->number);
        $this->assertSame(50000, $invoice->total);
        $this->assertStringContainsString('Rp50.000', $invoice->html());

        $this->actingAs($user)->get(route('talent.listing.invoice', $purchase))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        [$other] = $this->talent();
        $this->actingAs($other)->get(route('talent.listing.invoice', $purchase))->assertNotFound();
        $this->actingAs($this->hrd())->get(route('talent.listing.invoice', $purchase))->assertNotFound();
    }

    public function test_admin_file_type_serves_the_transfer_proof_to_admins_only(): void
    {
        $this->enable();
        [$user] = $this->talent();
        $this->buy($user);
        $purchase = ProfileListingPurchase::sole();

        $this->actingAs($user)->get(route('admin.file', ['bukti-tayang', $purchase->id]))->assertForbidden();
        $this->actingAs($this->admin())->get(route('admin.file', ['bukti-tayang', $purchase->id]))->assertOk();

        // Outside the package the file type, the resource and the badge are gone.
        config(['kabelota.features.paid_listing' => 'pro', 'kabelota.package' => 'basic']);
        $this->get(route('admin.file', ['bukti-tayang', $purchase->id]))->assertNotFound();
        $this->assertFalse(ProfileListingPurchaseResource::canAccess());
        $this->assertFalse(PaidListing::enabled());
        $this->actingAs($user)->get('/talenta/tayang')->assertNotFound();
    }

    public function test_switch_off_midway_closes_new_sales_only(): void
    {
        $this->enable();
        [$user, $talent] = $this->talent();
        $talent->forceFill(['listing_credits' => 2])->save();
        $this->enable(false);

        // Read-only page for an entitled talent, no buy form, closed notice.
        $this->actingAs($user)->get('/talenta/tayang')->assertOk()
            ->assertSee('Penjualan paket tayang sedang ditutup sementara')
            ->assertDontSee(route('talent.listing.buy'));
        $this->buy($user)->assertNotFound();
        $this->post('/talenta/tayang/aktifkan')->assertRedirect(route('talent.listing'))->assertSessionHasNoErrors();
        $this->assertSame(1, $talent->fresh()->listing_credits);
        $this->assertSame(1, ProfileListing::count());
        $this->assertTrue(PaidListing::available($talent->fresh()));
    }

    public function test_switch_off_hides_the_page_from_talents_without_credit_purchase_or_history(): void
    {
        $this->enable(false);
        [$user, $talent] = $this->talent();

        $this->actingAs($user)->get('/talenta/tayang')->assertNotFound();
        $this->post('/talenta/tayang/aktifkan')->assertNotFound();
        $this->assertFalse(PaidListing::available($talent));

        // A waiting purchase or listing history is enough to open it read-only.
        $talent->listingPurchases()->create(['quantity' => 5, 'price' => 50000, 'status' => 'menunggu']);
        $this->get('/talenta/tayang')->assertOk();
        [$user2, $talent2] = $this->talent();
        $this->listNow($talent2);
        $this->actingAs($user2)->get('/talenta/tayang')->assertOk();
    }

    public function test_admin_can_still_approve_a_waiting_purchase_with_the_switch_off(): void
    {
        $this->enable();
        [$user, $talent] = $this->talent();
        $this->buy($user);
        $purchase = ProfileListingPurchase::sole();
        $this->enable(false);

        $this->actingAs($this->admin());
        $this->assertTrue(ProfileListingPurchaseResource::canAccess());
        Livewire::test(ListProfileListingPurchases::class)->callTableAction('setujui', $purchase);
        $this->assertSame(5, $talent->fresh()->listing_credits);
    }

    public function test_a_second_waiting_purchase_is_refused(): void
    {
        $this->enable();
        [$user] = $this->talent();
        $this->buy($user)->assertSessionHasNoErrors();

        $this->buy($user)->assertSessionHasErrors('listing_buy');
        $this->assertSame(1, ProfileListingPurchase::count());
        $this->assertCount(1, Storage::disk('local')->allFiles('payment-proofs'));
    }

    public function test_the_same_transfer_proof_cannot_be_used_twice(): void
    {
        $this->enable();
        [$user] = $this->talent();
        [$other] = $this->talent();
        $file = fn () => UploadedFile::fake()->createWithContent('bukti.png', 'isi-bukti-sama');

        $this->actingAs($user)->post('/talenta/tayang/beli', ['payment_proof' => $file()])->assertSessionHasNoErrors();
        $this->assertSame(64, strlen(ProfileListingPurchase::sole()->proof_hash));

        $this->actingAs($other)->post('/talenta/tayang/beli', ['payment_proof' => $file()])->assertSessionHasErrors('payment_proof');
        $this->assertSame(1, ProfileListingPurchase::count());
        $this->assertCount(1, Storage::disk('local')->allFiles('payment-proofs'));
    }

    public function test_credit_stock_is_capped(): void
    {
        $this->enable();
        config(['kabelota.paid_listing.max_stock' => 10]);
        [$user, $talent] = $this->talent();

        $talent->forceFill(['listing_credits' => 6])->save();
        $this->buy($user)->assertSessionHasErrors('listing_buy');
        $this->assertSame(0, ProfileListingPurchase::count());

        $talent->forceFill(['listing_credits' => 5])->save();
        $this->flushSession();
        $user->unsetRelation('talent');
        $this->buy($user)->assertSessionHasNoErrors();
        $this->assertSame(1, ProfileListingPurchase::count());
    }

    public function test_listing_credits_cannot_be_mass_assigned(): void
    {
        [, $talent] = $this->talent();

        $talent->fill(['listing_credits' => 99])->save();
        $this->assertSame(0, $talent->fresh()->listing_credits);
        $talent->update(['listing_credits' => 99]);
        $this->assertSame(0, $talent->fresh()->listing_credits);
        $this->assertTrue($talent->isGuarded('listing_credits'));
    }

    public function test_non_admins_cannot_open_the_proof(): void
    {
        $this->enable();
        [$user] = $this->talent();
        $this->buy($user);
        $purchase = ProfileListingPurchase::sole();
        [$other] = $this->talent();

        foreach ([$user, $other, $this->hrd()] as $who) {
            $this->actingAs($who)->get(route('admin.file', ['bukti-tayang', $purchase->id]))->assertForbidden();
        }
        auth()->logout();
        $this->get(route('admin.file', ['bukti-tayang', $purchase->id]))->assertRedirect();
    }
}
