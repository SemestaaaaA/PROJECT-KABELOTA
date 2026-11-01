<?php

namespace Tests\Feature\Security;

use App\Models\Testimonial;
use App\Support\SiteText;

/** Free-text fields hold script payloads; public HTML must print them escaped (or sanitized for the CMS), never raw. */
class StoredXssTest extends SecurityTestCase
{
    private const SCRIPT = '<script>alert("xss")</script>';

    private const IMG = '<img src=x onerror=alert(1)>';

    private const SVG = '"><svg/onload=alert(1)>';

    /** The payload must not appear as markup; the literal text may appear escaped. */
    private function assertNoRawPayload(string $html, string $where): void
    {
        foreach ([self::SCRIPT, self::IMG, self::SVG, '<svg/onload', 'onerror=alert(1)>', '<script>alert('] as $raw) {
            $this->assertStringNotContainsString($raw, $html, "Muatan XSS mentah muncul di {$where}");
        }
    }

    public function test_talent_fields_are_escaped_on_the_list_and_profile_pages(): void
    {
        $owner = $this->talentUser(['name' => 'Budi '.self::IMG, 'headline' => self::SCRIPT, 'bio' => self::SVG, 'city' => self::IMG]);
        $this->actingAs($this->talentUser());

        $this->assertNoRawPayload($this->get('/talenta')->assertOk()->getContent(), '/talenta');
        $page = $this->get(route('talents.show', $owner->talent))->assertOk();
        $this->assertNoRawPayload($page->getContent(), 'profil talenta');
        $page->assertSee('&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;', false);
    }

    public function test_guest_cards_are_escaped_too(): void
    {
        $this->talentUser(['name' => self::IMG, 'headline' => self::SCRIPT]);

        $this->assertNoRawPayload($this->get('/talenta')->assertOk()->getContent(), '/talenta (tamu)');
    }

    public function test_job_and_company_text_is_escaped_including_structured_data(): void
    {
        $company = $this->company();
        $company->update(['name' => 'PT '.self::IMG, 'about' => self::SCRIPT]);
        $job = $this->someJob($company);
        $job->update(['title' => 'Insinyur </script>'.self::SCRIPT, 'description' => self::SVG.' deskripsi lowongan uji keamanan yang cukup panjang.']);
        $this->member();

        foreach (['/lowongan', route('jobs.show', $job), route('companies.show', $company)] as $url) {
            $this->assertNoRawPayload($this->get($url)->assertOk()->getContent(), $url);
        }
        $this->assertSame(1, substr_count($this->get(route('jobs.show', $job))->getContent(), 'application/ld+json'));
        $this->assertStringNotContainsString('</script>Insinyur', $this->get(route('jobs.show', $job))->getContent());
    }

    public function test_tender_text_is_escaped(): void
    {
        $tender = $this->someTender(null, ['title' => self::SCRIPT, 'project_name' => self::IMG, 'description' => self::SVG.' uraian tender uji keamanan yang cukup panjang.']);
        $this->member();

        foreach (['/tender', route('tenders.show', $tender)] as $url) {
            $this->assertNoRawPayload($this->get($url)->assertOk()->getContent(), $url);
        }
    }

    public function test_testimonial_text_is_escaped_for_guests(): void
    {
        Testimonial::create([
            'name' => self::IMG, 'role' => self::SCRIPT, 'kind' => 'alumni', 'rating' => '5.0', 'quote' => self::SVG.' testimoni uji keamanan sangat panjang',
            'status' => 'disetujui', 'is_visible' => true,
        ]);

        $this->assertNoRawPayload($this->get('/testimoni')->assertOk()->getContent(), '/testimoni');
    }

    public function test_submitted_testimonial_and_contact_message_are_stored_as_text(): void
    {
        $user = $this->talentUser();
        $this->actingAs($user)->post('/testimoni/tulis', ['name' => self::IMG, 'role' => self::SCRIPT, 'rating' => '4.5', 'quote' => self::SVG.' isi testimoni uji panjang']);
        $this->post('/kontak', ['topic' => 'Pertanyaan umum', 'message' => self::SCRIPT.' pesan uji keamanan panjang']);

        $this->actingAs($this->admin());
        $html = $this->get('/admin/contact-messages')->assertOk()->getContent();
        $this->assertStringNotContainsString(self::SCRIPT, $html);
    }

    public function test_cms_text_is_sanitized_before_it_reaches_public_pages(): void
    {
        $admin = $this->admin();
        $dirty = '<b onclick="x()">tebal</b><script>alert(1)</script><a href="javascript:alert(1)" onclick="x()">tautan</a><img src=x onerror=alert(1)><iframe src="//evil.test"></iframe><a href="https://ok.test" target="_blank">ok</a>';

        $this->actingAs($admin)->putJson('/cms/about.hero.title', ['html' => $dirty])->assertOk();
        auth()->logout();

        $html = $this->get('/tentang')->assertOk()->getContent();
        foreach (['<script>alert(1)', 'javascript:', 'onclick', 'onerror', '<iframe', 'evil.test'] as $bad) {
            $this->assertStringNotContainsString($bad, $html, $bad);
        }
        $this->assertStringContainsString('tebal', $html);
        $this->assertSame(1, preg_match('/^<b>tebal<\/b>/', SiteText::sanitize($dirty)));
    }

    public function test_cms_sanitizer_handles_tricky_markup(): void
    {
        foreach ([
            '<scr<script>ipt>alert(1)</scr</script>ipt>', '<a href="JaVaScRiPt:alert(1)">x</a>', '<a href="&#106;avascript:alert(1)">x</a>',
            '<a href="data:text/html;base64,PHNjcmlwdD4=">x</a>', '<svg><script>alert(1)</script></svg>', '<style>*{x:expression(alert(1))}</style>',
            '<a href="https://ok.test" onmouseover="alert(1)">x</a>', '<math><mtext></p><script>alert(1)</script>', '<b style="x:y">z</b>',
        ] as $input) {
            $out = SiteText::sanitize($input);
            $this->assertDoesNotMatchRegularExpression('/<script|javascript:|data:text|\bon\w+\s*=|<style|<svg|<math|style\s*=/i', $out, "{$input} => {$out}");
        }
    }
}
