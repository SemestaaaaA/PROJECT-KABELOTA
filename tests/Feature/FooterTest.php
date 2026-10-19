<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FooterTest extends TestCase
{
    use RefreshDatabase;

    public function test_footer_shows_the_three_credit_labels_and_logos(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('Diselenggarakan oleh')->assertSee('Powered by')->assertSee('Sponsored By')
            ->assertSee('/images/brand/ipbatek.png', false)->assertSee('/images/brand/pandoraa.png', false);
    }

    public function test_footer_shows_only_configured_socials(): void
    {
        config(['kabelota.contact.tiktok' => null, 'kabelota.contact.youtube' => '', 'kabelota.contact.linkedin' => null,
            'kabelota.contact.facebook' => 'javascript:alert(1)', 'kabelota.contact.x' => null]);

        $html = $this->get('/')->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, 'data-social='));
        $this->assertStringContainsString('data-social="instagram"', $html);
        $this->assertStringNotContainsString('javascript:alert', $html);

        config(['kabelota.contact.tiktok' => 'https://www.tiktok.com/@kabelota', 'kabelota.contact.x' => 'https://x.com/kabelota']);
        $html = $this->get('/')->getContent();
        $this->assertSame(3, substr_count($html, 'data-social='));
        $this->assertStringContainsString('href="https://www.tiktok.com/@kabelota"', $html);
        $this->assertStringContainsString('aria-label="TikTok, buka di tab baru"', $html);
        $this->assertStringNotContainsString('data-social="facebook"', $html);
    }
}
