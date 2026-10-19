<?php

namespace Tests\Feature;

use App\Filament\Resources\Testimonials\Pages\CreateTestimonial;
use App\Filament\Resources\Testimonials\Pages\ListTestimonials;
use App\Models\AdminActivity;
use App\Models\Testimonial;
use App\Models\User;
use App\Notifications\TestimonialReviewed;
use App\Support\Package;
use App\Support\SiteText;
use App\Support\Testimonials;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/** Halaman Testimoni: carousel publik, pengajuan sendiri, antrean persetujuan admin, perintah contoh. */
class TestimonialTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Notification::fake();
    }

    protected function tearDown(): void
    {
        Model::preventLazyLoading(false);
        parent::tearDown();
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    private function make(array $attrs = []): Testimonial
    {
        return Testimonial::create($attrs + ['name' => 'Rina', 'role' => 'Alumni 2022', 'kind' => 'alumni', 'rating' => '4.5', 'quote' => 'Prosesnya cepat dan jelas.', 'sort_order' => 1]);
    }

    private function payload(array $over = []): array
    {
        return $over + ['name' => 'Fadel', 'role' => 'Alumni Teknik Sipil 2022', 'rating' => '4.5', 'quote' => 'Profil saya ditemukan perusahaan dalam dua minggu.'];
    }

    // ---- Public page ----

    public function test_guest_sees_only_visible_approved_cards_in_order_with_formatted_rating(): void
    {
        $this->make(['name' => 'Kedua', 'sort_order' => 2, 'rating' => '4.5']);
        $this->make(['name' => 'Pertama', 'sort_order' => 1, 'rating' => '5.0']);
        $this->make(['name' => 'Tersembunyi', 'is_visible' => false]);
        $this->make(['name' => 'Menunggu', 'status' => 'menunggu']);
        $this->make(['name' => 'Ditolak', 'status' => 'ditolak']);

        $this->get('/testimoni')->assertOk()
            ->assertSeeInOrder(['Pertama', 'Kedua'])
            ->assertSee('4,5/5')->assertSee('5/5')
            ->assertDontSee('Tersembunyi')->assertDontSee('Menunggu')->assertDontSee('Ditolak')
            ->assertSee('Masuk untuk menulis testimoni')
            ->assertSee('Testimoni sebelumnya');
    }

    public function test_empty_state_and_quote_is_escaped(): void
    {
        $this->get('/testimoni')->assertOk()->assertSee('Belum ada testimoni');
        $this->make(['quote' => '<script>alert(1)</script> halo']);
        $this->get('/testimoni')->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_nav_links_and_cms_keys(): void
    {
        $this->get('/')->assertSee(route('testimonials'), false);
        $this->assertContains('testimonials.title', SiteText::KEYS);
        $this->assertContains('testimonials.sub', SiteText::KEYS);
        $this->assertSame('basic', config('kabelota.features.testimonials'));
        $this->assertTrue(Package::has('testimonials'));
    }

    public function test_page_has_no_lazy_loading_for_guest_and_member(): void
    {
        Model::preventLazyLoading();
        $this->make();
        $user = User::factory()->create(['role' => 'talenta']);
        $this->get('/testimoni')->assertOk();
        $this->actingAs($user)->get('/testimoni')->assertOk()->assertSee('Tulis testimoni');
    }

    // ---- Submission ----

    public function test_guest_and_admin_cannot_write(): void
    {
        $this->get('/testimoni/tulis')->assertRedirect(route('login'));
        $this->post('/testimoni/tulis', $this->payload())->assertRedirect(route('login'));
        $this->actingAs($this->admin())->get('/testimoni/tulis')->assertForbidden();
    }

    public function test_talent_submits_and_it_waits_for_approval(): void
    {
        $user = User::factory()->create(['role' => 'talenta']);
        $this->actingAs($user)->get('/testimoni/tulis')->assertOk();
        $this->post('/testimoni/tulis', $this->payload())->assertRedirect(route('testimonials'));

        $row = Testimonial::firstOrFail();
        $this->assertSame('menunggu', $row->status);
        $this->assertSame($user->id, $row->submitted_by_user_id);
        $this->assertSame('alumni', $row->kind);
        $this->get('/testimoni')->assertDontSee('Fadel')->assertSee('Menunggu persetujuan');
    }

    public function test_company_submission_kind_and_one_per_account_editable_while_pending(): void
    {
        $hrd = User::factory()->create(['role' => 'perusahaan']);
        $this->actingAs($hrd)->post('/testimoni/tulis', $this->payload(['name' => 'PT Maju']))->assertSessionHasNoErrors();
        $this->post('/testimoni/tulis', $this->payload(['name' => 'PT Maju Jaya', 'rating' => '5.0']))->assertSessionHasNoErrors();

        $this->assertSame(1, Testimonial::count());
        $row = Testimonial::firstOrFail();
        $this->assertSame('PT Maju Jaya', $row->name);
        $this->assertSame('perusahaan', $row->kind);
        $this->assertSame('menunggu', $row->status);
    }

    public function test_validation_sanitizes_and_rejects(): void
    {
        $user = User::factory()->create(['role' => 'talenta']);
        $this->actingAs($user);
        $this->post('/testimoni/tulis', $this->payload(['quote' => str_repeat('a', 281)]))->assertSessionHasErrors('quote');
        $this->post('/testimoni/tulis', $this->payload(['quote' => 'pendek']))->assertSessionHasErrors('quote');
        $this->post('/testimoni/tulis', $this->payload(['rating' => '5.5']))->assertSessionHasErrors('rating');
        $this->post('/testimoni/tulis', $this->payload(['rating' => '0.5']))->assertSessionHasErrors('rating');
        $this->assertSame(0, Testimonial::count());

        $this->post('/testimoni/tulis', $this->payload(['name' => '<b>Fadel</b>', 'quote' => 'Mantap <script>x()</script> sekali, lihat https://spam.example/x sekarang juga']));
        $row = Testimonial::firstOrFail();
        $this->assertSame('Fadel', $row->name);
        $this->assertStringNotContainsString('<', $row->quote);
        $this->assertStringNotContainsString('spam.example', $row->quote);
    }

    public function test_honeypot_saves_nothing_and_submission_is_throttled(): void
    {
        $user = User::factory()->create(['role' => 'talenta']);
        $this->actingAs($user)->post('/testimoni/tulis', $this->payload(['kb_trap' => 'bot']))->assertRedirect(route('testimonials'));
        $this->assertSame(0, Testimonial::count());

        foreach (range(1, 6) as $_) {
            $this->post('/testimoni/tulis', $this->payload());
        }
        $this->post('/testimoni/tulis', $this->payload())->assertStatus(429);
    }

    public function test_approved_is_locked_rejected_can_be_resubmitted_and_photo_is_reencoded(): void
    {
        $user = User::factory()->create(['role' => 'talenta']);
        $this->actingAs($user);
        $this->post('/testimoni/tulis', $this->payload(['photo' => UploadedFile::fake()->image('a.jpg', 300, 200)]));
        $row = Testimonial::firstOrFail();
        if (function_exists('imagewebp')) {
            $this->assertStringEndsWith('.webp', $row->photo_path);
            Storage::disk('public')->assertExists($row->photo_path);
        }

        $admin = $this->admin();
        Testimonials::reject($row, $admin, 'Terlalu singkat');
        $this->post('/testimoni/tulis', $this->payload(['quote' => 'Versi baru yang lebih lengkap dan jelas.']))->assertSessionHasNoErrors();
        $this->assertSame('menunggu', $row->fresh()->status);
        $this->assertNull($row->fresh()->reject_reason);

        Testimonials::approve($row->fresh(), $admin);
        $this->post('/testimoni/tulis', $this->payload(['quote' => 'Mencoba mengubah yang sudah tayang.']))->assertSessionHasErrors('quote');
        $this->assertSame('Versi baru yang lebih lengkap dan jelas.', $row->fresh()->quote);
        $this->get('/testimoni')->assertSee('Versi baru yang lebih lengkap');
    }

    // ---- Admin ----

    public function test_admin_resource_permissions(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'perusahaan']))->get('/admin/testimoni')->assertForbidden();
        $this->actingAs($this->admin())->get('/admin/testimoni')->assertOk();
        $this->get('/admin/testimoni/create')->assertOk();
    }

    public function test_admin_form_validation_and_create_is_approved(): void
    {
        $this->actingAs($this->admin());
        $form = ['name' => 'Budi', 'role' => 'HRD, PT X', 'kind' => 'perusahaan', 'rating' => '4.5', 'quote' => 'Bagus.', 'sort_order' => 3, 'is_visible' => true];

        Livewire::test(CreateTestimonial::class)->fillForm(array_replace($form, ['quote' => str_repeat('a', 281)]))->call('create')->assertHasFormErrors(['quote']);
        Livewire::test(CreateTestimonial::class)->fillForm(array_replace($form, ['rating' => '6.0']))->call('create')->assertHasFormErrors(['rating']);
        Livewire::test(CreateTestimonial::class)->fillForm($form)->call('create')->assertHasNoFormErrors();

        $this->assertSame('disetujui', Testimonial::firstOrFail()->status);
        $this->get('/testimoni')->assertSee('Budi')->assertSee('4,5/5');
    }

    public function test_admin_approves_and_rejects_with_reason_log_and_email(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);
        $author = User::factory()->create(['role' => 'talenta']);
        $a = $this->make(['name' => 'Satu', 'status' => 'menunggu', 'submitted_by_user_id' => $author->id]);
        $b = $this->make(['name' => 'Dua', 'status' => 'menunggu', 'submitted_by_user_id' => User::factory()->create(['role' => 'talenta'])->id]);

        Livewire::test(ListTestimonials::class)->callTableAction('tolak', $b, ['reason' => ''])->assertHasTableActionErrors(['reason' => 'required']);
        $this->assertSame('menunggu', $b->fresh()->status);
        Livewire::test(ListTestimonials::class)->callTableAction('setujui', $a);
        Livewire::test(ListTestimonials::class)->callTableAction('tolak', $b, ['reason' => 'Terlalu promosi']);

        $this->assertSame('disetujui', $a->fresh()->status);
        $this->assertSame('ditolak', $b->fresh()->status);
        $this->assertSame('Terlalu promosi', $b->fresh()->reject_reason);
        Notification::assertSentTo($author, TestimonialReviewed::class);
        $this->assertSame(['testimonial_approved', 'testimonial_rejected'], AdminActivity::orderBy('id')->pluck('action')->all());
        $this->assertArrayHasKey('testimonial_approved', AdminActivity::ACTIONS);
        $this->assertStringContainsString('Terlalu promosi', AdminActivity::where('action', 'testimonial_rejected')->value('description'));

        // A decided one cannot be decided twice.
        $this->expectException(ValidationException::class);
        Testimonials::approve($b->fresh(), $admin);
    }

    public function test_reorder_changes_public_order(): void
    {
        $this->actingAs($this->admin());
        $a = $this->make(['name' => 'Aaa', 'sort_order' => 1]);
        $b = $this->make(['name' => 'Bbb', 'sort_order' => 2]);

        Livewire::test(ListTestimonials::class)->call('reorderTable', [$b->getKey(), $a->getKey()]);
        $this->assertSame(['Bbb', 'Aaa'], Testimonial::published()->pluck('name')->all());
    }

    // ---- Samples ----

    public function test_seed_command_is_idempotent_and_labelled(): void
    {
        $this->artisan('kabelota:seed-testimoni')->assertSuccessful();
        $this->artisan('kabelota:seed-testimoni')->assertSuccessful();
        $this->assertSame(6, Testimonial::count());
        $this->assertSame(6, Testimonial::where('is_sample', true)->where('name', 'like', 'Contoh: %')->count());
        $this->get('/testimoni')->assertOk()->assertSee('Contoh');
    }

    public function test_helpers(): void
    {
        $this->assertSame('4,5/5', Testimonial::format('4.5'));
        $this->assertSame('5/5', Testimonial::format(5.0));
        $this->assertSame(9, count(Testimonial::ratingOptions()));
        $this->assertSame('a b c', Testimonials::clean("<i>a</i>  b\n c"));
    }
}
