<?php

namespace Tests\Feature;

use App\Filament\Pages\PaymentInfoSettings;
use App\Filament\Widgets\ActionQueue;
use App\Models\AdminActivity;
use App\Models\AppSetting;
use App\Models\JobPosting;
use App\Models\User;
use App\Support\ImageStore;
use App\Support\Invoice;
use App\Support\PaymentInfo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/** Rekening pembayaran: one source for payer pages and invoices, editable by admin, env values as fallback. */
class PaymentInfoTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function admin(): User
    {
        return User::where('role', 'admin')->firstOrFail();
    }

    private function page()
    {
        return Livewire::actingAs($this->admin())->test(PaymentInfoSettings::class);
    }

    private function qrisPng(int $kb = 10): UploadedFile
    {
        return UploadedFile::fake()->image('qris.png', 300, 300)->size($kb);
    }

    public function test_falls_back_to_config_until_the_admin_saves(): void
    {
        $this->assertFalse(PaymentInfo::isSaved());
        $this->assertSame(config('kabelota.bank.number'), PaymentInfo::accounts()[0]['number']);
        $this->assertNull(PaymentInfo::qrisUrl());
    }

    public function test_saved_override_wins_and_blank_fields_become_null(): void
    {
        $changed = PaymentInfo::save(['bank_name' => 'BCA', 'bank_number' => '123 456-789', 'bank_holder' => 'PT Uji', 'note' => 'Tulis kode invoice'], $this->admin());

        $this->assertContains('Nomor rekening', $changed);
        $this->assertSame('BCA', PaymentInfo::accounts()[0]['name']);
        $this->assertCount(1, PaymentInfo::accounts());
        $this->assertSame('Tulis kode invoice', PaymentInfo::note());
        $this->assertSame([], PaymentInfo::save(['bank_name' => 'BCA', 'bank_number' => '123 456-789', 'bank_holder' => 'PT Uji', 'note' => 'Tulis kode invoice'], $this->admin()));
    }

    public function test_account_number_accepts_digits_spaces_hyphens_only(): void
    {
        $this->page()->set('bank_name', 'BCA')->set('bank_number', '12ab-34')->call('persist')->assertHasErrors('bank_number');
        $this->assertFalse(PaymentInfo::isSaved());
        $this->page()->set('bank_name', '')->set('bank_number', '1234')->call('persist')->assertHasErrors('bank_name');
    }

    public function test_activity_log_names_changes_and_masks_the_number(): void
    {
        PaymentInfo::save(['bank_name' => 'BCA', 'bank_number' => '1234567890', 'bank_holder' => 'PT Uji'], $this->admin());

        $log = AdminActivity::where('action', 'payment_info_changed')->firstOrFail();
        $this->assertStringContainsString('Nomor rekening', $log->description);
        $this->assertStringContainsString('890', $log->description);
        $this->assertStringNotContainsString('1234567890', $log->description);
        $this->assertArrayHasKey('payment_info_changed', AdminActivity::ACTIONS);
    }

    public function test_qris_upload_is_validated_and_reencoded_to_the_public_disk(): void
    {
        Storage::fake('public');
        $this->page()->set('qrisUpload', UploadedFile::fake()->create('qris.pdf', 10, 'application/pdf'))->assertHasErrors('qrisUpload');
        $this->page()->set('qrisUpload', $this->qrisPng(3000))->assertHasErrors('qrisUpload');

        $this->page()->set('bank_name', 'BCA')->set('bank_number', '1234')->set('qrisUpload', $this->qrisPng())->call('persist')->assertHasNoErrors();

        $path = PaymentInfo::all()['qris'];
        $this->assertStringStartsWith('payment/', $path);
        $this->assertStringEndsWith('.webp', $path);
        Storage::disk('public')->assertExists($path);
        $this->assertNotNull(PaymentInfo::qrisUrl());
        $this->assertStringStartsWith('data:image/png;base64,', PaymentInfo::qrisDataUri());
    }

    public function test_replacing_qris_keeps_the_previous_file_and_removes_older_ones_after_commit(): void
    {
        Storage::fake('public');
        $admin = $this->admin();
        $first = ImageStore::fit($this->qrisPng(), 'payment');
        PaymentInfo::save(['bank_name' => 'BCA', 'bank_number' => '1'], $admin, $first);
        $second = ImageStore::fit($this->qrisPng(), 'payment');
        PaymentInfo::save(['bank_name' => 'BCA', 'bank_number' => '1'], $admin, $second);
        Storage::disk('public')->assertExists([$first, $second]);

        $third = ImageStore::fit($this->qrisPng(), 'payment');
        PaymentInfo::save(['bank_name' => 'BCA', 'bank_number' => '1'], $admin, $third);
        Storage::disk('public')->assertMissing($first);
        Storage::disk('public')->assertExists([$second, $third]);
    }

    public function test_restore_previous_version_swaps_and_can_be_undone(): void
    {
        $admin = $this->admin();
        $this->page()->assertDontSee('Pulihkan versi sebelumnya');
        PaymentInfo::save(['bank_name' => 'BCA', 'bank_number' => '111'], $admin);
        PaymentInfo::save(['bank_name' => 'BNI', 'bank_number' => '222'], $admin);

        $this->page()->callAction('restore');
        $this->assertSame('BCA', PaymentInfo::accounts()[0]['name']);
        $this->assertSame('BNI', PaymentInfo::previous()['bank_name']);
    }

    public function test_saving_through_the_page_logs_and_shows_unsaved_state(): void
    {
        $this->page()->assertSee('Semua sudah tersimpan')
            ->set('bank_number', '999-888')->assertSee('Belum disimpan')
            ->callAction('save')->assertHasNoErrors();
        $this->assertSame('999-888', PaymentInfo::accounts()[0]['number']);
        $this->assertSame(1, AdminActivity::where('action', 'payment_info_changed')->count());
    }

    public function test_only_admins_reach_the_page(): void
    {
        $this->get('/admin/rekening-pembayaran')->assertRedirect();
        foreach (['talenta', 'perusahaan'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))->get('/admin/rekening-pembayaran')->assertForbidden();
        }
        $this->actingAs($this->admin())->get('/admin/rekening-pembayaran')->assertOk()->assertSee('Rekening pembayaran')->assertSee('Tampilan untuk pembayar');
    }

    public function test_payer_pages_show_new_details_and_qris(): void
    {
        Storage::fake('public');
        $path = ImageStore::fit($this->qrisPng(), 'payment');
        PaymentInfo::save(['bank_name' => 'Bank Uji', 'bank_number' => '777-000', 'bank_holder' => 'PT Uji', 'bank2_name' => 'BNI', 'bank2_number' => '555', 'note' => 'Tulis kode invoice'], $this->admin(), $path);

        $hrd = User::where('email', 'hrd@demo.kabelota.test')->firstOrFail();
        $this->actingAs($hrd)->get('/lowongan/pasang')->assertOk()
            ->assertSee('Bank Uji')->assertSee('777-000')->assertSee('BNI')->assertSee('Tulis kode invoice')
            ->assertSee('alt="Kode QRIS Kabelota. Ketuk untuk memperbesar."', false)
            ->assertSee('Salin nomor');
    }

    public function test_payer_empty_state_has_contact_and_no_image(): void
    {
        $this->admin();
        PaymentInfo::save(['bank_name' => '', 'bank_number' => ''], $this->admin());
        $hrd = User::where('email', 'hrd@demo.kabelota.test')->firstOrFail();

        $this->actingAs($hrd)->get('/lowongan/pasang')->assertOk()
            ->assertSee('Rekening belum diatur, hubungi admin')->assertSee(config('kabelota.contact.whatsapp_url'))->assertDontSee('<img src="" alt="Kode QRIS', false);
    }

    public function test_missing_qris_file_never_renders_a_broken_image(): void
    {
        Storage::fake('public');
        AppSetting::create(['key' => PaymentInfo::SETTING, 'value' => ['bank_name' => 'BCA', 'bank_number' => '1', 'qris' => 'payment/hilang.webp']]);

        $this->assertNull(PaymentInfo::qrisUrl());
        $this->assertNull(PaymentInfo::qrisDataUri());
    }

    public function test_invoice_contains_new_details_and_qris(): void
    {
        Storage::fake('public');
        $path = ImageStore::fit($this->qrisPng(), 'payment');
        PaymentInfo::save(['bank_name' => 'Bank Uji', 'bank_number' => '777-000', 'bank_holder' => 'PT Uji', 'note' => 'Tulis kode invoice di berita transfer'], $this->admin(), $path);

        $job = JobPosting::whereNotNull('company_id')->firstOrFail();
        $job->forceFill(['status' => 'menunggu_pembayaran'])->saveQuietly();
        $html = Invoice::forJob($job)->html();

        $this->assertStringContainsString('Bank Uji', $html);
        $this->assertStringContainsString('777-000', $html);
        $this->assertStringContainsString('PT Uji', $html);
        $this->assertStringContainsString('data:image/png;base64,', $html);
        $this->assertStringContainsString('Tulis kode invoice di berita transfer', $html);
    }

    public function test_built_in_defaults_are_the_real_hmts_account(): void
    {
        $this->assertSame(['name' => 'Bank Sulteng', 'number' => '0010201265690', 'holder' => 'HMTS FT UNTAD'], PaymentInfo::accounts()[0]);
        $this->assertFalse(PaymentInfo::needsSetup());
        Livewire::actingAs($this->admin())->test(ActionQueue::class)->assertDontSee('Atur rekening pembayaran');
    }

    public function test_dashboard_lists_setup_when_nothing_real_is_configured(): void
    {
        config(['kabelota.bank' => ['name' => '', 'number' => '', 'holder' => '']]);
        PaymentInfo::flush();
        $this->assertTrue(PaymentInfo::needsSetup());
        Livewire::actingAs($this->admin())->test(ActionQueue::class)->assertSee('Atur rekening pembayaran')->assertSee('rekening-pembayaran');

        PaymentInfo::save(['bank_name' => 'BCA', 'bank_number' => '123', 'bank_holder' => 'PT Uji'], $this->admin());
        $this->assertFalse(PaymentInfo::needsSetup());
        Livewire::actingAs($this->admin())->test(ActionQueue::class)->assertDontSee('Atur rekening pembayaran');
    }

    public function test_old_placeholder_values_still_count_as_setup_needed(): void
    {
        config(['kabelota.bank' => ['name' => 'Bank Mandiri', 'number' => '000-00-0000000-0', 'holder' => 'Kabelota (placeholder)']]);
        PaymentInfo::flush();
        $this->assertTrue(PaymentInfo::needsSetup());
    }
}
