<?php

namespace Tests\Feature;

use App\Filament\Resources\Talent\Pages\ListTalent;
use App\Models\Certification;
use App\Models\Talent;
use App\Models\User;
use App\Notifications\SkkBarcodeNeeded;
use App\Support\SkkReview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

/** SKK is proven by its barcode/QR image only: legacy rows without one stay visible but wait for the image. */
class SkkBarcodeOnlyTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function talent(string $name, bool $barcode, bool $verified = false): Talent
    {
        $talent = Talent::factory()->create([
            'user_id' => User::factory()->create(['role' => 'talenta'])->id, 'name' => $name, 'is_visible' => true,
            'skk_verified_at' => $verified ? now() : null,
        ]);
        Certification::create([
            'talent_id' => $talent->id, 'jabatan_kerja' => 'Ahli Teknik Jembatan', 'jenjang' => 7,
            'barcode_path' => $barcode ? 'skk-barcodes/'.$name.'.bin' : null, 'barcode_mime' => $barcode ? 'image/png' : null,
            'issued_at' => today()->subYear(), 'expires_at' => today()->addYears(3),
        ]);

        return $talent;
    }

    public function test_migration_nulls_the_numbers_then_drops_the_column_and_keeps_the_rows(): void
    {
        $migration = require database_path('migrations/2026_10_21_000001_drop_skk_registration_number.php');
        $migration->down();
        $this->assertTrue(Schema::hasColumn('certifications', 'registration_number'));

        $with = $this->talent('Dengan Barcode', true, true);
        $without = $this->talent('Tanpa Barcode', false, true);
        DB::table('certifications')->update(['registration_number' => 'ENCRYPTED-VALUE']);

        $migration->up();

        $this->assertFalse(Schema::hasColumn('certifications', 'registration_number'));
        $this->assertSame(2, Certification::whereIn('talent_id', [$with->id, $without->id])->count(), 'certifications are never deleted');
        $this->assertNotNull($with->fresh()->skk_verified_at, 'an SKK with a barcode keeps its verification');
        $this->assertNull($without->fresh()->skk_verified_at, 'no barcode, so nothing to compare: not verified');

        // down() only brings back an empty nullable column: the values are gone for good.
        $migration->down();
        $this->assertSame(0, Certification::count() - DB::table('certifications')->whereNull('registration_number')->count());
    }

    public function test_admin_queue_lists_only_skk_with_a_barcode_and_the_rest_asks_for_it(): void
    {
        $this->actingAs(User::where('role', 'admin')->firstOrFail());
        $ready = $this->talent('Siap Dicek', true);
        $lacking = $this->talent('Tanpa Barcode Antre', false);
        Certification::whereIn('talent_id', [$ready->id, $lacking->id])->update(['created_at' => now()->subYears(2)]);

        $this->assertTrue(Talent::skkQueue()->whereKey($ready->id)->exists());
        $this->assertFalse(Talent::skkQueue()->whereKey($lacking->id)->exists());
        Livewire::test(ListTalent::class)->assertSet('activeTab', 'skk')->assertCanSeeTableRecords([$ready])->assertCanNotSeeTableRecords([$lacking]);

        $list = Livewire::test(ListTalent::class)->set('activeTab', 'semua')->searchTable('Tanpa Barcode Antre');
        $list->assertCanSeeTableRecords([$lacking])->assertSee('Barcode belum diunggah')
            ->assertTableActionHidden('verifikasi_skk', $lacking)->assertTableActionHidden('tolak_skk', $lacking);
        $this->assertFalse(SkkReview::verify($lacking));
        $this->assertNull($lacking->fresh()->skk_verified_at);
        $this->assertTrue(SkkReview::verify($ready));
    }

    public function test_legacy_skk_without_barcode_stays_visible_as_unverified_and_the_talent_is_prompted(): void
    {
        $talent = $this->talent('Warisan Lama', false);
        $this->actingAs(User::factory()->create(['role' => 'talenta']))->get(route('talents.show', $talent))->assertOk()
            ->assertSee('Ahli Teknik Jembatan')->assertSee('Belum diverifikasi');

        $this->actingAs($talent->user)->get(route('talent.dashboard'))->assertOk()->assertSee('Unggah barcode SKK Anda');
        $this->get(route('profile.edit'))->assertOk()->assertSee('SKK Anda belum punya barcode');

        $withBarcode = $this->talent('Sudah Unggah', true);
        $this->actingAs($withBarcode->user)->get(route('talent.dashboard'))->assertOk()->assertDontSee('Unggah barcode SKK Anda')->assertSee('SKK menunggu verifikasi admin');
    }

    public function test_remind_command_asks_for_the_missing_barcode_once_per_two_weeks(): void
    {
        Notification::fake();
        $lacking = $this->talent('Diingatkan', false);
        $this->talent('Lengkap', true);

        $this->artisan('kabelota:remind-skk')->assertSuccessful();
        Notification::assertSentToTimes($lacking->user, SkkBarcodeNeeded::class, 1);
        Notification::assertCount(1);

        $this->artisan('kabelota:remind-skk')->assertSuccessful();
        Notification::assertCount(1);

        Certification::where('talent_id', $lacking->id)->update(['barcode_reminded_at' => now()->subDays(15)]);
        $this->artisan('kabelota:remind-skk')->assertSuccessful();
        Notification::assertSentToTimes($lacking->user, SkkBarcodeNeeded::class, 2);
    }
}
