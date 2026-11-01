<?php

namespace Tests\Feature;

use App\Filament\Resources\PartnerLogos\Pages\CreatePartnerLogo;
use App\Filament\Resources\PartnerLogos\Pages\ListPartnerLogos;
use App\Filament\Resources\PartnerLogos\PartnerLogoResource;
use App\Models\PartnerLogo;
use App\Models\User;
use App\Support\SiteText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/** Strip "Dipercaya para ahli" on the landing page and the admin resource that manages it. */
class PartnerLogoTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function admin(): User
    {
        return User::where('role', 'admin')->firstOrFail();
    }

    private function png(): UploadedFile
    {
        $img = imagecreatetruecolor(900, 300);
        imagefill($img, 0, 0, imagecolorallocate($img, 200, 30, 30));
        ob_start();
        imagepng($img);

        return UploadedFile::fake()->createWithContent('logo.png', ob_get_clean());
    }

    /** The strip's own markup; the footer reuses some of the same logos. */
    private function strip(): string
    {
        $html = $this->get('/')->assertOk()->getContent();
        preg_match('#<section class="wrap trust".*?</section>#s', $html, $m);

        return $m[0] ?? '';
    }

    public function test_home_shows_title_and_the_three_starting_logos_once(): void
    {
        $strip = $this->strip();

        $this->assertStringContainsString('Dipercaya para ahli', $strip);
        foreach (['PT IKBATEK Kosong Empat', 'Universitas Tadulako', 'HMTS Universitas Tadulako'] as $name) {
            $this->assertSame(1, substr_count($strip, 'alt="'.$name.'"'), $name);
        }
        $this->assertStringContainsString('ipbatek-putih.png', $strip);
        $this->assertStringNotContainsString('trust-marquee', $strip);
        $this->assertContains('home.trust.title', SiteText::KEYS);
    }

    public function test_hidden_logo_is_not_shown_and_section_vanishes_when_empty(): void
    {
        PartnerLogo::where('name', 'Universitas Tadulako')->update(['is_visible' => false]);
        $strip = $this->strip();
        $this->assertStringNotContainsString('alt="Universitas Tadulako"', $strip);
        $this->assertStringContainsString('alt="HMTS Universitas Tadulako"', $strip);

        PartnerLogo::query()->update(['is_visible' => false]);
        $this->assertSame('', $this->strip());
        $this->get('/')->assertDontSee('Dipercaya para ahli');
    }

    public function test_order_follows_sort_order_and_links_only_when_url_is_set(): void
    {
        PartnerLogo::query()->delete();
        PartnerLogo::create(['name' => 'Kedua', 'logo_path' => '/images/brand/untad.webp', 'sort_order' => 2, 'url' => 'https://contoh.id']);
        PartnerLogo::create(['name' => 'Pertama', 'logo_path' => '/images/brand/hmts.webp', 'sort_order' => 1]);

        $strip = $this->strip();
        $this->assertLessThan(strpos($strip, 'alt="Kedua"'), strpos($strip, 'alt="Pertama"'));
        $this->assertSame(1, substr_count($strip, '<a '));
        $this->assertStringContainsString('href="https://contoh.id" target="_blank" rel="noopener noreferrer"', $strip);
    }

    public function test_nine_or_more_logos_become_a_marquee(): void
    {
        foreach (range(1, 6) as $i) {
            PartnerLogo::create(['name' => "Mitra $i", 'logo_path' => '/images/brand/hmts.webp', 'sort_order' => 10 + $i]);
        }

        $this->assertStringContainsString('trust-marquee', $this->strip());
    }

    public function test_eight_logos_stay_a_static_row(): void
    {
        foreach (range(1, 5) as $i) {
            PartnerLogo::create(['name' => "Mitra $i", 'logo_path' => '/images/brand/hmts.webp', 'sort_order' => 10 + $i]);
        }

        $this->assertStringNotContainsString('trust-marquee', $this->strip());
    }

    public function test_non_admin_cannot_open_the_resource(): void
    {
        $this->get('/admin/logo-mitra')->assertRedirect();
        $this->actingAs(User::factory()->create(['role' => 'talenta']))->get('/admin/logo-mitra')->assertForbidden();
    }

    public function test_admin_creates_a_logo_and_the_upload_is_reencoded_to_webp(): void
    {
        Storage::fake('public');
        $this->actingAs($this->admin());

        Livewire::test(CreatePartnerLogo::class)
            ->fillForm(['name' => 'PT Baru', 'url' => 'https://baru.example', 'sort_order' => 9, 'is_visible' => true, 'logo_path' => $this->png()])
            ->call('create')
            ->assertHasNoFormErrors();

        $logo = PartnerLogo::where('name', 'PT Baru')->firstOrFail();
        $this->assertStringStartsWith('partner-logos/', $logo->logo_path);
        $this->assertStringEndsWith('.webp', $logo->logo_path);
        Storage::disk('public')->assertExists($logo->logo_path);
        $bytes = Storage::disk('public')->get($logo->logo_path);
        $this->assertSame('RIFF', substr($bytes, 0, 4));
        $this->assertSame('WEBP', substr($bytes, 8, 4));
        $this->assertLessThanOrEqual(400, getimagesizefromstring($bytes)[0]);
    }

    public function test_javascript_url_is_rejected(): void
    {
        Storage::fake('public');
        $this->actingAs($this->admin());

        Livewire::test(CreatePartnerLogo::class)
            ->fillForm(['name' => 'Jahat', 'url' => 'javascript:alert(1)', 'logo_path' => $this->png()])
            ->call('create')
            ->assertHasFormErrors(['url']);

        $this->assertFalse(PartnerLogo::where('name', 'Jahat')->exists());
    }

    public function test_list_shows_the_rows_and_the_model_never_links_unsafe_urls(): void
    {
        $this->actingAs($this->admin());
        Livewire::test(ListPartnerLogos::class)->assertCanSeeTableRecords(PartnerLogo::all());
        $this->assertTrue(PartnerLogoResource::canAccess());
        $this->assertNull(new PartnerLogo(['url' => 'javascript:alert(1)'])->safeUrl());
    }
}
