<?php

namespace Tests\Feature\Security;

use App\Models\Talent;
use App\Models\User;

/**
 * A scraper's view of the site: talent contact details (email, phone/WhatsApp, account email, private files) must not
 * appear anywhere a guest, another talent or a company without an accepted offer can read, including hidden markup,
 * JSON-LD, the sitemap and search results.
 */
class DataExposureTest extends SecurityTestCase
{
    private const EMAIL = 'kontak.rahasia.uji@bocor.test';

    private const ACCOUNT_EMAIL = 'akun.rahasia.uji@bocor.test';

    private const PHONE = '081299998877';

    /** Ways a phone number leaks once formatted. */
    private const PHONE_FORMS = ['081299998877', '6281299998877', '81299998877', '0812-9999-8877', '0812 9999 8877', '812-9999-8877'];

    public function test_contact_details_never_reach_guests_other_talents_or_companies_without_an_accepted_offer(): void
    {
        $talent = $this->exposedTalent(['is_visible' => true]);
        $viewers = ['tamu' => null, 'talenta lain' => $this->talentUser(), 'perusahaan tanpa tawaran diterima' => $this->rivalCompany()];
        $pages = ['/', '/talenta', '/talenta?q='.urlencode('Rahasia'), '/talenta/'.$talent->getRouteKey(), '/lowongan', '/tender', '/tentang-kami', '/sitemap.xml', '/robots.txt'];

        foreach ($viewers as $label => $viewer) {
            foreach ($pages as $page) {
                $this->app['auth']->forgetGuards();
                $viewer ? $this->actingAs($viewer) : null;
                $response = $this->get($page);
                $this->assertLessThan(500, $response->getStatusCode(), "$label $page");
                $this->assertClean((string) $response->getContent(), "$label membuka $page", $talent);
            }
        }

        // Positive control: the company really reads the profile (name shown), only the contact stays closed.
        $this->app['auth']->forgetGuards();
        $this->actingAs($viewers['perusahaan tanpa tawaran diterima'])->get('/talenta/'.$talent->getRouteKey())->assertOk()->assertSee('Rahasia Bocor Uji');
    }

    public function test_hidden_profiles_stay_out_of_lists_sitemap_and_direct_links(): void
    {
        $talent = $this->exposedTalent(['is_visible' => false, 'name' => 'Talenta Tersembunyi Unik']);

        $this->get('/sitemap.xml')->assertDontSee($talent->getRouteKey(), false);
        $this->get('/talenta?q='.urlencode('Tersembunyi Unik'))->assertDontSee('Talenta Tersembunyi Unik');
        $this->actingAs($this->rivalCompany())->get('/talenta?q='.urlencode('Tersembunyi Unik'))->assertDontSee('Talenta Tersembunyi Unik');
        $this->assertContains($this->get('/talenta/'.$talent->getRouteKey())->getStatusCode(), [302, 403, 404]);
    }

    public function test_models_never_serialize_contact_fields(): void
    {
        $talent = $this->exposedTalent(['is_visible' => true]);
        $json = json_encode($talent->fresh()) ?: '';
        foreach (['email', 'phone', 'cv_path', 'transcript_path'] as $field) {
            $this->assertArrayNotHasKey($field, json_decode($json, true), "Talent::toJson memuat $field");
        }
        $this->assertStringNotContainsString('password', json_encode($talent->user->fresh()) ?: '');
    }

    private function exposedTalent(array $attrs): Talent
    {
        $user = User::factory()->create(['role' => 'talenta', 'email' => self::ACCOUNT_EMAIL]);

        return Talent::factory()->create($attrs + [
            'user_id' => $user->id, 'name' => 'Rahasia Bocor Uji, S.T.', 'email' => self::EMAIL, 'phone' => self::PHONE,
            'cv_path' => 'cv/rahasia-cv-uji.pdf', 'transcript_path' => 'transkrip/rahasia-uji.pdf',
        ]);
    }

    private function assertClean(string $body, string $context, Talent $talent): void
    {
        foreach ([self::EMAIL, self::ACCOUNT_EMAIL, 'rahasia-cv-uji', 'rahasia-uji.pdf', ...self::PHONE_FORMS] as $secret) {
            $this->assertStringNotContainsString($secret, $body, "Bocor \"$secret\" saat $context");
        }
        $this->assertStringNotContainsString('wa.me/62812999', $body, "Link WhatsApp bocor saat $context");
    }
}
