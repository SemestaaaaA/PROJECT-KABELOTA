<?php

namespace Tests\Feature;

use App\Models\JobApplication;
use App\Models\JobPosting;
use App\Models\RecruitmentOffer;
use App\Models\Talent;
use App\Models\User;
use App\Notifications\AdminAlertMail;
use App\Notifications\JobOfferReceived;
use App\Notifications\KabelotaMail;
use App\Notifications\OfferReceived;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Markdown;
use Illuminate\Notifications\Messages\MailMessage;
use Tests\TestCase;

class MailDesignTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function jobOffer(array $attrs = []): JobApplication
    {
        $job = JobPosting::open()->firstOrFail();
        $talent = Talent::factory()->create();

        return JobApplication::create($attrs + [
            'job_posting_id' => $job->id, 'talent_id' => $talent->id, 'status' => 'tawaran_kerja',
            'job_offer_position' => 'Site Engineer Jembatan', 'job_offer_start_date' => '2026-11-02',
            'job_offered_at' => now(), 'job_offer_expires_at' => now()->addDays(7),
        ]);
    }

    /** @return array{0: string, 1: string} HTML and plain-text versions. */
    private function render(KabelotaMail $notification): array
    {
        $message = $notification->toMail(User::factory()->create(['name' => 'Budi Santoso']));
        $markdown = app(Markdown::class);

        return [(string) $message->render(), (string) $markdown->renderText($message->markdown, $message->data())];
    }

    public function test_html_email_uses_the_brand_layout(): void
    {
        [$html] = $this->render(new JobOfferReceived($this->jobOffer()));
        $base = rtrim(config('app.url'), '/');

        // Black header band with an absolute logo URL and the construction stripe.
        $this->assertStringContainsString('src="'.$base.'/images/brand/kabelota-mail-putih.png"', $html);
        $this->assertStringContainsString('src="'.$base.'/images/brand/mail-stripe.png"', $html);
        $this->assertMatchesRegularExpression('/class="brand-logo"[^>]*background-color: #111113/', $html);
        $this->assertFileExists(public_path('images/brand/kabelota-mail-putih.png'));
        $this->assertFileExists(public_path('images/brand/mail-stripe.png'));

        // Yellow button with black text, Barlow with a system fallback.
        $this->assertMatchesRegularExpression('/class="button button-primary"[^>]*background-color: #F5B800[^>]*color: #111113/', $html);
        $this->assertStringContainsString("font-family: 'Barlow', -apple-system", $html);

        // Footer with the admin contact.
        $this->assertStringContainsString('mailto:kabelota.treasure@gmail.com', $html);
        $this->assertStringContainsString('https://wa.me/62895402450029', $html);
        $this->assertStringContainsString('0895-4024-50029', $html);
    }

    public function test_job_offer_email_shows_a_summary_card_in_html_and_text(): void
    {
        $record = $this->jobOffer();
        [$html, $text] = $this->render(new JobOfferReceived($record));

        $this->assertStringContainsString('class="facts"', $html);
        foreach (['Posisi', 'Site Engineer Jembatan', 'Mulai kerja', '2 November 2026', 'Batas jawab', $record->job_offer_expires_at->translatedFormat('j F Y')] as $fact) {
            $this->assertStringContainsString($fact, $html);
        }

        $this->assertStringNotContainsString('<table', $text);
        $this->assertStringContainsString('Posisi: Site Engineer Jembatan', $text);
        $this->assertStringContainsString('Mulai kerja: 2 November 2026', $text);
        $this->assertStringContainsString('kabelota.treasure@gmail.com', $text);
        $this->assertStringContainsString('0895-4024-50029', $text);
        $this->assertStringContainsString('Jawab Tawaran Kerja', $text);
    }

    public function test_user_text_in_the_summary_card_is_escaped(): void
    {
        [$html, $text] = $this->render(new JobOfferReceived($this->jobOffer(['job_offer_position' => '<script>alert(1)</script> & [klik](http://evil.test)'])));

        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringNotContainsString('href="http://evil.test"', $html);
        $this->assertStringContainsString('<script>alert(1)</script> & [klik](http://evil.test)', $text);
    }

    public function test_recruitment_offer_and_admin_alert_render_with_the_layout(): void
    {
        $offer = RecruitmentOffer::create([
            'talent_id' => Talent::factory()->create()->id, 'company_id' => JobPosting::firstOrFail()->company_id, 'company_name' => 'CV Lembah Palu',
            'contact_name' => 'Rina', 'contact_email' => 'rina@contoh.id', 'position' => 'Drafter', 'duration' => '12 bulan',
            'start_date' => '2026-12-01', 'message' => 'Pesan tawaran uji coba yang cukup panjang.',
        ]);
        [$html, $text] = $this->render(new OfferReceived($offer));
        $this->assertStringContainsString('class="facts"', $html);
        $this->assertStringContainsString('Durasi: 12 bulan', $text);
        $this->assertStringContainsString('Perusahaan: CV Lembah Palu', $text);

        [$html] = $this->render(new AdminAlertMail('Pesan kontak: Uji', 'Rina menulis pesan.', 'https://kabelota.test/admin'));
        $this->assertStringContainsString('kabelota-mail-putih.png', $html);
        $this->assertStringContainsString('Buka di admin', $html);
        $this->assertStringNotContainsString('class="facts"', $html);
    }

    public function test_framework_emails_share_the_layout(): void
    {
        $html = (string) (new MailMessage)->line('Uji.')->action('Buka', 'https://kabelota.test')->render();

        $this->assertStringContainsString('kabelota-mail-putih.png', $html);
        $this->assertStringContainsString('kabelota.treasure@gmail.com', $html);
    }
}
